<?php

namespace Tests\Feature\Tours;

use App\Models\Shop\Tour_reservation;
use App\Services\TourGuideService;
use Illuminate\Support\Facades\DB;

/**
 * Guide page results (cards + tours table columns) and the Today page calendar data.
 * docs/FUNCTIONS_DOCS/shop/tour_guides.md, docs/FUNCTIONS_DOCS/shop/today_page.md
 */
class GuideStatsAndCalendarTest extends TourTestCase
{
    public function test_guide_panel_has_results_per_tour_and_in_total(): void
    {
        // mid-year: "done this year" and "in 6 days" must fall in the same year
        \Carbon\Carbon::setTestNow(now()->startOfYear()->addMonths(5)->setTime(12, 0));
        $guide = $this->user(['name' => 'Stats']);
        $tour = $this->tour([], $guide);
        $this->actingAs($this->admin(), 'sanctum');

        // two confirmed trips this year (one done) and one waiting
        $year = now()->year;
        $make = function (array $over) use ($tour, $guide) {
            $id = $this->postJson('/api/set_tour/manual_reservation/add/' . $tour->id, ['form_data' => array_merge([
                'name' => 'Guest G', 'phone' => '+995 500 00 00 00', 'source' => 'phone', 'days' => 2, 'persons' => 2,
                'check_in' => now()->addDays(5)->format('Y-m-d'), 'guide_id' => $guide->id,
            ], $over)])->assertOk()->json('id');
            return Tour_reservation::find($id);
        };
        $done = $make(['check_in' => now()->startOfYear()->addDays(2)->format('Y-m-d'), 'persons' => 3]);
        $done->completed_at = now(); $done->save();
        $make(['check_in' => now()->addDays(5)->format('Y-m-d')]);
        $make(['check_in' => now()->addDays(6)->format('Y-m-d'), 'confirmed' => false]);
        DB::table('tour_reviews')->insert(['tour_id' => $tour->id, 'reservation_id' => $done->id, 'name' => 'G', 'rating' => 4, 'guide_rating' => 5, 'published' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $p = TourGuideService::guide_panel($guide->fresh());
        $t = collect($p['tours'])->firstWhere('id', $tour->id)['stats'];
        $this->assertSame(3, $t['bookings']);
        $this->assertSame(5, $t['guests'], 'confirmed guests only');
        $this->assertSame(1, $t['done']);
        $this->assertSame(now()->addDays(5)->format('Y-m-d'), $t['next_trip']);
        $this->assertEquals(4.0, $t['rating']);
        // 2 days = 180 €/person: 3 × 180 + 2 × 180 (the waiting one isn't counted)
        $this->assertEquals(900, $t['revenue_year']);

        $s = $p['stats'];
        $this->assertSame(1, $s['done']);
        $this->assertSame(5, $s['guests_year']);
        $this->assertEquals(900, $s['revenue_year']['EUR']);
        $this->assertEquals(5.0, $s['guide_rating']);
        $this->assertSame(1, $s['reviews']);
        $this->assertSame($year, now()->year);
    }

    public function test_today_calendar_has_tours_for_the_guide_only_and_rentals_with_permission(): void
    {
        $guide = $this->user(['name' => 'Today']);
        $tour = $this->tour([], $guide);
        $other = $this->user(['name' => 'Other']);
        TourGuideService::add_guide($tour, $other->id);
        $this->actingAs($this->admin(), 'sanctum');
        $mine = $this->postJson('/api/set_tour/manual_reservation/add/' . $tour->id, ['form_data' => ['name' => 'Mine', 'phone' => '+995 500 00 00 01', 'source' => 'phone', 'days' => 1, 'persons' => 2, 'check_in' => now()->addDays(3)->format('Y-m-d'), 'guide_id' => $guide->id]])->json('id');
        $theirs = $this->postJson('/api/set_tour/manual_reservation/add/' . $tour->id, ['form_data' => ['name' => 'Theirs', 'phone' => '+995 500 00 00 02', 'source' => 'phone', 'days' => 1, 'persons' => 2, 'check_in' => now()->addDays(3)->format('Y-m-d'), 'guide_id' => $other->id]])->json('id');

        // admin: every trip + rentals
        $cal = $this->getJson('/api/shop_tools/today')->assertOk()->json('calendar');
        $ids = collect($cal['tours'])->pluck('id');
        $this->assertTrue($ids->contains($mine) && $ids->contains($theirs));
        $this->assertArrayHasKey('rentals', $cal);
        $row = collect($cal['tours'])->firstWhere('id', $mine);
        $this->assertSame(now()->addDays(3)->format('Y-m-d'), $row['start']);
        $this->assertTrue($row['confirmed']);

        // a guide: only their own trips, no rentals
        $this->actingAs($guide->fresh(), 'sanctum');
        $cal = $this->getJson('/api/shop_tools/today')->assertOk()->json('calendar');
        $ids = collect($cal['tours'])->pluck('id');
        $this->assertTrue($ids->contains($mine));
        $this->assertFalse($ids->contains($theirs));
        $this->assertArrayNotHasKey('rentals', $cal);
    }
}
