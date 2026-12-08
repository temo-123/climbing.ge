<?php

namespace Tests\Feature\Tours;

use App\Models\Shop\Tour_reservation;
use App\Services\TourGuideService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * Guide page + tour details modal for a plain helper guide (role Guide only, no admin
 * permissions). docs/FUNCTIONS_DOCS/shop/tour_guides.md#guide-role--guide-page
 */
class GuideTourDetailsTest extends TourTestCase
{
    public function test_helper_guide_sees_tour_in_panel_and_opens_details(): void
    {
        $tour = $this->tour();
        $helper = $this->user(['name' => 'Helper']);
        $this->assertNull(TourGuideService::add_guide($tour, $helper->id));
        $this->assertFalse($helper->fresh()->hasPermissionFor('tour', 'show'), 'helper is not an admin');

        Sanctum::actingAs($helper->fresh());

        $panel = $this->getJson('/api/set_tour/get_guide_panel')->assertOk();
        $row = collect($panel->json('tours'))->firstWhere('id', $tour->id);
        $this->assertNotNull($row);
        $this->assertSame(2, $row['guides_count'], 'general + helper');
        $this->assertFalse($row['is_main']);
        $this->assertArrayHasKey('category', $row);
        $this->assertArrayHasKey('my_upcoming', $row);

        $this->getJson('/api/set_tour/get_guide_tour/' . $tour->id)->assertOk()
            ->assertJsonPath('id', $tour->id)
            ->assertJsonStructure(['us', 'ka', 'images', 'schedule', 'summary', 'prices', 'guides', 'currency']);
    }

    public function test_guide_in_charge_only_sees_tour_and_details(): void
    {
        $tour = $this->tour();
        $guide = $this->user(['name' => 'InCharge']);
        $r = Tour_reservation::create(['tour_id' => $tour->id, 'name' => 'Guest', 'email' => 'g@example.test', 'check_in' => now()->addDays(10)->toDateString(), 'persons' => 2]);
        DB::table('tour_reservations')->where('id', $r->id)->update(['guide_id' => $guide->id]);

        Sanctum::actingAs($guide->fresh());

        $tours = collect($this->getJson('/api/set_tour/get_guide_panel')->assertOk()->json('tours'));
        $this->assertTrue((bool) optional($tours->firstWhere('id', $tour->id))['in_charge_only']);
        $this->assertSame(1, optional($tours->firstWhere('id', $tour->id))['my_upcoming']);

        // the modal lists this tour's reservations in my charge
        $mine = $this->getJson('/api/set_tour/get_guide_tour/' . $tour->id)->assertOk()->json('my_reservations');
        $this->assertSame([$r->id], array_column($mine, 'id'));
        $this->assertTrue($mine[0]['upcoming']);
    }

    public function test_guide_cannot_open_a_tour_they_have_nothing_to_do_with(): void
    {
        $tour = $this->tour();
        $stranger = $this->user(['name' => 'Stranger']);
        Sanctum::actingAs($stranger->fresh());
        $this->getJson('/api/set_tour/get_guide_tour/' . $tour->id)->assertStatus(403);
    }

    public function test_tour_creator_without_guide_role_gets_it(): void
    {
        $tour = $this->tour();
        $u = $this->user(['name' => 'Creator']);
        DB::table('user_role')->where('user_id', $u->id)->delete();
        $this->assertFalse($u->fresh()->hasPermissionFor('tour_guide', 'show'));

        TourGuideService::add_guide($tour, $u->id, false);
        $this->assertTrue($u->fresh()->hasPermissionFor('tour_guide', 'show'));
    }

    // ───────────── "My tours reservations" + reservation details ─────────────

    private function reservation($tour, array $attrs = []): Tour_reservation
    {
        $r = Tour_reservation::create(['tour_id' => $tour->id, 'name' => 'Nino', 'email' => 'nino@example.test', 'check_in' => now()->addDays(5)->toDateString(), 'persons' => 2, 'days' => 1]);
        DB::table('tour_reservations')->where('id', $r->id)->update($attrs + ['phone' => '599000000', 'text' => 'See you', 'verificate' => 0]);
        return $r->fresh();
    }

    public function test_guide_sees_all_reservation_details_also_before_confirmation(): void
    {
        $tour = $this->tour();
        $helper = $this->user(['name' => 'Helper']);
        TourGuideService::add_guide($tour, $helper->id);
        $r = $this->reservation($tour, ['guide_id' => $helper->id]);
        Sanctum::actingAs($helper->fresh());

        $res = $this->getJson('/api/set_tour/get_reservation/get_guide_reservation/' . $r->id)->assertOk()
            ->assertJsonPath('id', $r->id)->assertJsonPath('verified', false)->assertJsonPath('tour.id', $tour->id);
        // everything from the start: contacts, message, confirmation state
        $this->assertSame('nino@example.test', $res->json('email'));
        $this->assertSame('599000000', $res->json('phone'));
        $this->assertSame('See you', $res->json('text'));
        $this->assertSame('Nino', $res->json('name'));

        // list: unconfirmed → contacts shown too
        $row = collect($this->getJson('/api/set_tour/get_reservation/get_user_reservations')->assertOk()->json())->firstWhere('id', $r->id);
        $this->assertNotNull($row);
        $this->assertSame('nino@example.test', $row['email']);
        $this->assertSame('599000000', $row['phone']);
        $this->assertSame(0, (int) $row['verificate']);
        $this->assertSame('See you', $row['text']);

        DB::table('tour_reservations')->where('id', $r->id)->update(['verificate' => 1]);
        $this->getJson('/api/set_tour/get_reservation/get_guide_reservation/' . $r->id)->assertOk()
            ->assertJsonPath('email', 'nino@example.test')->assertJsonPath('phone', '599000000')->assertJsonPath('text', 'See you');
    }

    public function test_list_and_details_show_only_my_reservations_not_other_guides_of_the_tour(): void
    {
        $tour = $this->tour();                      // general guide gets the reservations
        $helper = $this->user(['name' => 'Helper']);
        TourGuideService::add_guide($tour, $helper->id);
        $theirs = $this->reservation($tour, ['guide_id' => TourGuideService::main_guide_id($tour->id), 'verificate' => 1]);
        Sanctum::actingAs($helper->fresh());

        $ids = array_column($this->getJson('/api/set_tour/get_reservation/get_user_reservations')->assertOk()->json(), 'id');
        $this->assertNotContains($theirs->id, $ids);
        $this->getJson('/api/set_tour/get_reservation/get_guide_reservation/' . $theirs->id)->assertStatus(403);

        // switched to me → it's mine now
        DB::table('tour_reservations')->where('id', $theirs->id)->update(['guide_id' => $helper->id]);
        $ids = array_column($this->getJson('/api/set_tour/get_reservation/get_user_reservations')->assertOk()->json(), 'id');
        $this->assertContains($theirs->id, $ids);
        $this->getJson('/api/set_tour/get_reservation/get_guide_reservation/' . $theirs->id)->assertOk();
    }

    public function test_reservation_in_my_charge_on_a_tour_i_do_not_guide_is_listed_and_opens(): void
    {
        $tour = $this->tour();
        $guide = $this->user(['name' => 'InCharge']);
        $r = $this->reservation($tour, ['guide_id' => $guide->id, 'verificate' => 1]);
        Sanctum::actingAs($guide->fresh());

        $row = collect($this->getJson('/api/set_tour/get_reservation/get_user_reservations')->assertOk()->json())->firstWhere('id', $r->id);
        $this->assertNotNull($row);
        $this->assertTrue($row['is_mine']);
        $this->getJson('/api/set_tour/get_reservation/get_guide_reservation/' . $r->id)->assertOk()->assertJsonPath('is_mine', true);
    }

    public function test_stranger_cannot_open_a_reservation(): void
    {
        $r = $this->reservation($this->tour());
        Sanctum::actingAs($this->user(['name' => 'Stranger'])->fresh());
        $this->getJson('/api/set_tour/get_reservation/get_guide_reservation/' . $r->id)->assertStatus(403);
        $this->getJson('/api/set_tour/get_reservation/get_guide_reservation/99999999')->assertStatus(404);
    }

    // ───────────── guide dashboard (calendar) ─────────────

    public function test_guide_dashboard_counts_and_calendar_only_my_reservations(): void
    {
        $tour = $this->tour();
        $helper = $this->user(['name' => 'Helper']);
        TourGuideService::add_guide($tour, $helper->id);
        $mine = $this->reservation($tour, ['guide_id' => $helper->id, 'verificate' => 1]);
        $theirs = $this->reservation($tour, ['guide_id' => TourGuideService::main_guide_id($tour->id)]);
        Sanctum::actingAs($helper->fresh());

        $res = $this->getJson('/api/set_tour/get_reservation/get_guide_reservation_stats')->assertOk();
        $ids = array_column($res->json('calendar'), 'id');
        $this->assertContains($mine->id, $ids);
        $this->assertNotContains($theirs->id, $ids);
        $this->assertSame(DB::table('tour_reservations')->where('guide_id', $helper->id)->count(), $res->json('totals.all'));
        $this->assertSame([(string) $tour->id], array_map('strval', array_keys($res->json('tours'))), 'tour names only for my tours');

        // the admin endpoint stays admin-only
        $this->getJson('/api/set_tour/get_reservation/get_reservation_stats')->assertStatus(403);
    }

    public function test_guide_dashboard_needs_the_guide_role(): void
    {
        $user = $this->user(['name' => 'NoRole']);
        DB::table('user_role')->where('user_id', $user->id)->delete();
        Sanctum::actingAs($user->fresh());
        $this->getJson('/api/set_tour/get_reservation/get_guide_reservation_stats')->assertStatus(403);
    }
}
