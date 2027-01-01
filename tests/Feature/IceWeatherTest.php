<?php

namespace Tests\Feature;

use App\Models\Guide\Article;
use App\Models\Guide\Article_weather_day;
use App\Services\IceWeatherService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Weather history + forecast on the ice pages (docs/FUNCTIONS_DOCS/guide/ice_weather.md). Open-Meteo is faked. */
class IceWeatherTest extends TestCase
{
    use DatabaseTransactions;

    private Article $area;
    /** daily mean by date; other days are −4 */
    private array $means = [];
    private array $asked = [];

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
            $start = Carbon::now(IceWeatherService::TZ)->subDays((int) $r['past_days']);
            for ($i = 0; $i < $r['past_days'] + $r['forecast_days']; $i++) {
                $date = $start->copy()->addDays($i)->toDateString();
                $mean = $this->means[$date] ?? -4;
                foreach (['time' => $date, 'temperature_2m_min' => $mean - 3, 'temperature_2m_max' => $mean + 3, 'temperature_2m_mean' => $mean,
                    'snowfall_sum' => 1, 'rain_sum' => 0, 'showers_sum' => 0.5] as $k => $v) $daily[$k][] = $v;
            }
            return Http::response(['daily' => $daily]);
        }]);
    }

    private function page(): array
    {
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
        $this->assertEquals(['date' => '2027-01-20', 't_min' => -7, 't_max' => -1, 't_mean' => -4, 'snow_cm' => 1, 'rain_mm' => 0.5], $w['days'][90]);
        $this->assertSame('growing', $w['trend']['now']);
        $this->assertSame([], $w['notes']);

        // the next run reads the last days only and adds no double rows
        $this->artisan('app:ice-weather')->assertSuccessful();
        $this->assertEquals(3, $this->asked[1]['past_days']);
        $this->assertSame(99, Article_weather_day::where('article_id', $this->area->id)->count());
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
