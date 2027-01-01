<?php

namespace Tests\Feature;

use App\Models\Guide\Article;
use App\Models\Guide\Article_weather_day;
use App\Services\IceWeatherService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Weather history + forecast on the ice pages (docs/FUNCTIONS_DOCS/guide/ice_weather.md). Open-Meteo is faked. */
class IceWeatherTest extends TestCase
{
    use DatabaseTransactions;

    private Article $area;
    /** daily mean by date; other days are −4 */
    private array $means = [];
    /** mean of every day of a year */
    private array $years = [];
    private array $asked = [];

    protected function tearDown(): void
    {
        Cache::forget(IceWeatherService::RETRY_KEY);
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-20 10:00:00');
        config(['services.open_meteo.key' => null]);
        // only our own area, so the numbers below are exact
        DB::table('articles')->where('category', 'ice')->update(['published' => 0]);
        $text = fn () => DB::table('locale_articles')->insertGetId(['locale' => 'us', 'title' => 'Ice test', 'created_at' => now(), 'updated_at' => now()]);
        $this->area = (new Article())->forceFill(['category' => 'ice', 'url_title' => 'ice-weather-test', 'published' => 1,
            'us_article_id' => $text(), 'ka_article_id' => $text(), 'latitude' => 42.5, 'longitude' => 44.5]);
        $this->area->saveQuietly();
    }

    private function fake_weather(): void
    {
        Http::fake(['*open-meteo.com/*' => function (Request $r) {
            $this->asked[] = $r->data();
            $daily = [];
            $old = isset($r['start_date']);
            $this->assertSame($old, str_contains($r->url(), 'historical-forecast-api'));
            $start = $old ? Carbon::parse($r['start_date']) : Carbon::now(IceWeatherService::TZ)->subDays((int) $r['past_days']);
            $n = $old ? (int) $start->diffInDays(Carbon::parse($r['end_date'])) + 1 : $r['past_days'] + $r['forecast_days'];
            for ($i = 0; $i < $n; $i++) {
                $date = $start->copy()->addDays($i)->toDateString();
                $mean = $this->means[$date] ?? $this->years[substr($date, 0, 4)] ?? -4;
                foreach (['time' => $date, 'temperature_2m_min' => $mean - 3, 'temperature_2m_max' => $mean + 3, 'temperature_2m_mean' => $mean,
                    'snowfall_sum' => 1, 'rain_sum' => 0, 'showers_sum' => 0.5] as $k => $v) $daily[$k][] = $v;
            }
            return Http::response(['daily' => $daily]);
        }]);
    }

    /** $auto = the visit may start an update itself */
    private function page(bool $auto = false): array
    {
        $auto ? Cache::forget(IceWeatherService::RETRY_KEY) : Cache::put(IceWeatherService::RETRY_KEY, 1, 60);
        return $this->getJson('/api/get_ice_weather/' . $this->area->id)->assertOk()->json();
    }

    private function means(string $from, int $days, float $mean): void
    {
        for ($i = 0; $i < $days; $i++) $this->means[Carbon::parse($from)->addDays($i)->toDateString()] = $mean;
    }

    public function test_history_and_forecast_are_saved_and_shown(): void
    {
        $this->fake_weather();
        $this->assertSame(['available' => false], $this->page());

        $this->artisan('app:ice-weather')->assertSuccessful();
        $this->assertEquals(92, $this->asked[0]['past_days']);

        $w = $this->page();
        $this->assertSame('2027-01-20', $w['today']);
        $this->assertCount(90 + 7, $w['days']);
        $this->assertSame('2027-01-26', end($w['days'])['date']);
        $this->assertEquals(['date' => '2027-01-20', 't_min' => -7, 't_max' => -1, 't_mean' => -4, 'snow_cm' => 1, 'rain_mm' => 0.5, 'last_year' => -4, 'average' => -4], $w['days'][90]);
        $this->assertSame('growing', $w['trend']['now']);
        $this->assertSame([], $w['notes']);
        $asked = count($this->asked);   // this year + the earlier years

        // the next run reads the last days only and adds no double rows
        $this->artisan('app:ice-weather')->assertSuccessful();
        $this->assertCount($asked + 1, $this->asked);
        $this->assertEquals(3, end($this->asked)['past_days']);
        $days = (int) Carbon::parse('2022-01-01')->diffInDays(Carbon::parse('2027-01-26')) + 1;
        $this->assertSame($days, Article_weather_day::where('article_id', $this->area->id)->count());
    }

    public function test_a_missed_update_never_turns_a_forecast_into_history(): void
    {
        $this->fake_weather();
        IceWeatherService::sync();
        Carbon::setTestNow('2027-01-25 10:00:00');   // five days without cron

        $dates = array_column($this->page()['days'], 'date');
        $this->assertContains('2027-01-19', $dates);
        foreach (['2027-01-20', '2027-01-22', '2027-01-24'] as $d) $this->assertNotContains($d, $dates);
        $this->assertNull($this->page()['trend']);

        $this->means('2027-01-20', 5, -9);
        IceWeatherService::sync();
        $this->assertEquals(5, end($this->asked)['past_days']);
        $days = array_column($this->page()['days'], 't_mean', 'date');
        $this->assertEquals(-9, $days['2027-01-22']);
    }

    public function test_a_long_stop_and_a_moved_pin_are_read_again(): void
    {
        $this->fake_weather();
        IceWeatherService::sync();
        Carbon::setTestNow('2027-02-19 10:00:00');
        IceWeatherService::sync();
        $this->assertEquals(30, end($this->asked)['past_days']);

        $this->area->forceFill(['latitude' => 42.6])->saveQuietly();
        IceWeatherService::sync();
        $this->assertEquals(92, end($this->asked)['past_days']);
        IceWeatherService::sync();
        $this->assertEquals(3, end($this->asked)['past_days']);
    }

    public function test_last_year_and_the_average_of_earlier_years(): void
    {
        $this->years = ['2022' => -8, '2023' => -6, '2024' => 2, '2025' => -2, '2026' => 1, '2027' => -5];
        $this->fake_weather();
        $this->artisan('app:ice-weather')->assertSuccessful();

        // 6 … 19 January: all days inside one calendar year
        $s = $this->page()['statistics'][14];
        $this->assertEquals([14, 0, -5], [$s['now']['frost'], $s['now']['thaw'], $s['now']['t_mean']]);
        $this->assertEquals([0, 14, 1], [$s['last_year']['frost'], $s['last_year']['thaw'], $s['last_year']['t_mean']]);
        $this->assertEquals([2022, 2026], $s['years']);
        // (−8 −6 +2 −2 +1) / 5; frost in 3 of 5 years
        $this->assertEquals([-2.6, 8.4, 5.6, 14], [$s['average']['t_mean'], $s['average']['frost'], $s['average']['thaw'], $s['average']['snow']]);

        // 90 days reach into 2021, which isn't read: one year fewer, not a wrong one
        $this->assertEquals([2023, 2026], $this->page()['statistics'][90]['years']);

        $day = collect($this->page()['days'])->firstWhere('date', '2027-01-15');
        $this->assertEquals([1, -2.6], [$day['last_year'], $day['average']]);
    }

    public function test_a_chosen_period(): void
    {
        $this->years = ['2022' => -8, '2023' => -6, '2024' => 2, '2025' => -2, '2026' => 1, '2027' => -5];
        $this->fake_weather();
        $this->artisan('app:ice-weather')->assertSuccessful();
        $ask = fn ($from, $to) => $this->getJson("/api/get_ice_weather/{$this->area->id}?from=$from&to=$to");

        // a past winter: compared with the year before it and with all other years, later ones too
        $w = $ask('2024-01-10', '2024-01-19')->assertOk()->json();
        $this->assertCount(10, $w['days']);
        $s = $w['statistics'];
        $this->assertEquals([10, 2, -6], [$s['now']['days'], $s['now']['t_mean'], $s['last_year']['t_mean']]);
        $this->assertEquals([-4, [2022, 2027]], [$s['average']['t_mean'], $s['years']]);   // (−8 −6 −2 +1 −5) / 5
        $this->assertEquals([-6, -4], [$w['days'][4]['last_year'], $w['days'][4]['average']]);

        // over New Year, and into the forecast: totals count finished days only
        $this->assertSame(11, $ask('2025-12-28', '2026-01-07')->json('statistics.now.days'));
        $w = $ask('2027-01-15', '2027-01-26')->json();
        $this->assertSame([12, 5], [count($w['days']), $w['statistics']['now']['days']]);

        // wrong periods
        foreach ([['2021-12-01', '2022-01-10'], ['2027-01-10', '2027-01-10'], ['2027-01-10', '2027-01-05'], ['2027-01-10', '2027-01-27'],
            ['2027-01-20', '2027-01-22'], ['2025-01-01', '2026-06-01'], ['x', '2027-01-05'], ['2027-01-05', '']] as [$from, $to]) {
            $ask($from, $to)->assertStatus(422);
        }
        $this->assertSame('2022-01-01', $this->page()['first_day']);
    }

    public function test_without_earlier_years_there_is_no_comparison(): void
    {
        $this->fake_weather();
        IceWeatherService::sync();
        $s = $this->page()['statistics'][30];
        $this->assertSame(30, $s['now']['days']);
        $this->assertNull($s['last_year']);
        $this->assertNull($s['average']);
    }

    public function test_29_february_does_not_break_the_comparison(): void
    {
        Carbon::setTestNow('2028-02-29 10:00:00');
        $this->fake_weather();
        $this->artisan('app:ice-weather')->assertSuccessful();
        $this->assertSame(14, $this->page()['statistics'][14]['last_year']['days']);
        Carbon::setTestNow('2028-03-10 10:00:00');   // the 29th is inside the period
        IceWeatherService::sync();
        $this->assertSame(13, $this->page()['statistics'][14]['last_year']['days']);
    }

    public function test_a_visit_fills_missing_and_old_weather(): void
    {
        Queue::fake();   // the earlier years
        $this->fake_weather();
        $this->assertCount(97, $this->page(true)['days']);   // no command was run
        $this->assertCount(1, $this->asked);
        $this->page(true);
        $this->assertCount(1, $this->asked);                 // fresh: no call
        Queue::assertPushed(\Illuminate\Foundation\Console\QueuedCommand::class);

        Carbon::setTestNow('2027-01-21 10:00:00');
        $this->page(true);                                   // old: updated after the answer
        $this->assertCount(2, $this->asked);
        $this->assertSame('2027-01-27', end($this->page()['days'])['date']);
    }

    public function test_a_failing_service_is_not_called_on_every_visit(): void
    {
        Queue::fake();
        Http::fake(['*' => Http::response('down', 503)]);
        $this->assertSame(['available' => false], $this->page(true));
        $this->getJson('/api/get_ice_weather/' . $this->area->id)->assertOk();
        Http::assertSentCount(1);
    }

    public function test_trend_and_notes(): void
    {
        // long frost, a warm week, then a sudden hard frost today and a thaw in the forecast
        $this->means('2027-01-14', 6, 4);
        $this->means['2027-01-20'] = -6;
        $this->means['2027-01-23'] = 2;
        $this->fake_weather();
        IceWeatherService::sync();

        $w = $this->page();
        $this->assertSame('melting', $w['trend']['now']);
        $this->assertSame('growing', $w['trend']['next']);
        $this->assertEquals([
            ['key' => 'thaw', 'n' => 6],
            ['key' => 'brittle', 'n' => 10],
            ['key' => 'thaw_coming', 'date' => '2027-01-23'],
        ], $w['notes']);
    }

    public function test_warm_weather_means_too_little_frost(): void
    {
        $this->means('2026-10-01', 130, 5);
        $this->fake_weather();
        IceWeatherService::sync();
        $this->assertSame(['now' => 'little', 'next' => 'little', 'frost' => 0], $this->page()['trend']);
    }

    public function test_api_failure_keeps_the_history(): void
    {
        $this->fake_weather();
        IceWeatherService::sync();
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['*' => Http::response('down', 503)]);
        $this->artisan('app:ice-weather')->assertFailed();
        $this->assertCount(97, $this->page()['days']);
    }

    public function test_hidden_and_other_articles_give_nothing(): void
    {
        $this->fake_weather();
        IceWeatherService::sync();
        DB::table('articles')->where('id', $this->area->id)->update(['published' => 0]);
        $this->assertSame(['available' => false], $this->page());
        DB::table('articles')->where('id', $this->area->id)->update(['published' => 1, 'category' => 'outdoor']);
        $this->assertSame(['available' => false], $this->page());
        $this->getJson('/api/get_ice_weather/99999999')->assertOk()->assertExactJson(['available' => false]);
    }

    public function test_paid_key_uses_the_customer_address(): void
    {
        config(['services.open_meteo.key' => 'k-123']);
        $this->fake_weather();
        IceWeatherService::sync();
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://customer-api.open-meteo.com/') && $r['apikey'] === 'k-123');
    }
}
