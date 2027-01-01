<?php

namespace Tests\Feature;

use App\Models\Guide\Article;
use App\Models\Guide\Mount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Tours\TourTestCase;

/** Public lists load their rows in batches: more rows must not mean more queries. */
class ListQueriesTest extends TourTestCase
{
    private function queries(string $path): array
    {
        $n = 0;
        $counting = true;
        DB::listen(function () use (&$n, &$counting) { if ($counting) $n++; });
        $json = $this->getJson('/api/' . $path)->assertOk()->json();
        $counting = false;
        return [$n, $json];
    }

    private function article(string $category, string $pivot, array $parents, bool $ka = true): Article
    {
        $tag = 'list-test-' . Str::random(8);
        $now = ['created_at' => now(), 'updated_at' => now()];
        $text = fn ($locale) => DB::table('locale_articles')->insertGetId(['locale' => $locale, 'title' => "$locale $tag"] + $now);
        $article = new Article();
        $article->forceFill(['category' => $category, 'url_title' => $tag, 'published' => 1, 'us_article_id' => $text('us'), 'ka_article_id' => $text('ka')])->saveQuietly();
        foreach ($parents as $id) DB::table("article_$pivot")->insert(['article_id' => $article->id, $pivot . '_id' => $id] + $now);
        return $article;
    }

    /** ids of the articles in each group of a grouped list; the last group has no $parent */
    private function ids_by_group(array $json, string $parent, string $list, callable $id): array
    {
        $groups = [];
        foreach ($json as $group) $groups[$parent === 'mount' ? ($group['mount']['global_data']['id'] ?? 'other') : ($group['region']['id'] ?? 'other')] = array_map($id, $group[$list]);
        return $groups;
    }

    public function test_tour_lists_use_the_same_queries_for_any_number_of_tours(): void
    {
        $paths = ['get_tour/get_all_tours', 'get_tour/get_tours/us', 'get_tour/get_tours_for_index/us'];
        $this->tour();
        $before = array_map(fn ($p) => $this->queries($p)[0], $paths);

        $seasonal = $this->tour(['all_year' => 0]);
        DB::table('tour_seasons')->insert(['tour_id' => $seasonal->id, 'from_month' => 12, 'from_day' => 1, 'to_month' => 3, 'to_day' => 15]);
        $range = $this->tour(['duration_mode' => 'range', 'duration_min' => 3, 'duration_max' => 5]);

        foreach ($paths as $i => $path) {
            [$n, $json] = $this->queries($path);
            $this->assertSame($before[$i], $n, $path);

            $schedules = collect($json)->keyBy('global_data.id')->map(fn ($t) => $t['schedule']);
            $this->assertSame(['all_year' => false, 'seasons' => [['from_month' => 12, 'from_day' => 1, 'to_month' => 3, 'to_day' => 15]], 'durations' => [1, 2], 'durations_set' => true], $schedules[$seasonal->id], $path);
            $this->assertSame([3, 4, 5], $schedules[$range->id]['durations'], $path);
            $this->assertTrue($schedules[$range->id]['all_year'], $path);
        }
    }

    public function test_admin_season_and_duration_tab_opens(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin(), 'sanctum')->getJson('/api/set_tour/get_tour_schedule/' . $tour->id)
            ->assertOk()->assertJsonPath('price_durations', [1, 2])->assertJsonPath('all_year', true);
    }

    public function test_mountain_routes_list(): void
    {
        $mounts = Mount::listed()->whereHas('us_mount')->orderBy('id')->limit(2)->pluck('id')->all();
        if (count($mounts) < 2) $this->markTestSkipped('needs two public mountains');
        $path = 'get_mount_route/get_mount_routes_by_maunt/us';
        // one route everywhere first, so the lists below only grow
        foreach ([$mounts, []] as $parents) $this->article('mount_route', 'mount', $parents);
        [$before] = $this->queries($path);

        $both = $this->article('mount_route', 'mount', array_reverse($mounts));
        $alone = $this->article('mount_route', 'mount', []);
        [$n, $json] = $this->queries($path);

        $this->assertSame($before, $n);
        $groups = $this->ids_by_group($json, 'mount', 'mount_route', fn ($r) => $r['global_data']['id']);
        $this->assertContains($both->id, $groups[$mounts[0]]);
        $this->assertContains($both->id, $groups[$mounts[1]]);
        $this->assertNotContains($both->id, $groups['other']);
        $this->assertContains($alone->id, $groups['other']);

        // the card names the mountain that was assigned first
        $name = DB::table('mounts')->join('locale_mounts', 'locale_mounts.id', '=', 'mounts.us_mount_id')->where('mounts.id', $mounts[1])->value('title');
        $row = collect($json)->flatMap(fn ($g) => $g['mount_route'])->firstWhere('global_data.id', $both->id);
        $this->assertSame($name, $row['mount_masive']);
    }

    public function test_outdoor_areas_list(): void
    {
        $regions = DB::table('regions')->orderBy('id')->limit(2)->pluck('id')->all();
        if (count($regions) < 2) $this->markTestSkipped('needs two regions');
        $path = 'get_outdoor/get_spots_by_regions/us';
        foreach ([$regions, []] as $parents) $this->article('outdoor', 'region', $parents);
        [$before] = $this->queries($path);

        $both = $this->article('outdoor', 'region', array_reverse($regions));
        $alone = $this->article('outdoor', 'region', []);
        foreach ([1, 1, 0] as $i => $published) DB::table('sectors')->insert(['article_id' => $both->id, 'name' => "S$i", 'published' => $published, 'num' => $i]);
        [$n, $json] = $this->queries($path);

        $this->assertSame($before, $n);
        $groups = $this->ids_by_group($json, 'region', 'spots', fn ($s) => $s['area']['global_data']['id']);
        $this->assertCount(1, array_keys($groups[$regions[0]], $both->id));
        $this->assertCount(1, array_keys($groups[$regions[1]], $both->id));
        $this->assertNotContains($both->id, $groups['other']);
        $this->assertContains($alone->id, $groups['other']);

        $spot = collect($json)->flatMap(fn ($g) => $g['spots'])->firstWhere('area.global_data.id', $both->id);
        $this->assertSame(2, $spot['route_quantyty']['sectors']);   // hidden sector not counted
        $this->assertSame(array_reverse($regions), array_column($spot['area']['global_data']['outdoor_region'], 'id'));   // first assigned first
    }
}
