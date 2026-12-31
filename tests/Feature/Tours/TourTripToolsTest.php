<?php

namespace Tests\Feature\Tours;

use App\Models\Shop\Tour_reservation;
use App\Notifications\tour\TourGuestRequestNotification;
use App\Notifications\tour\TourRequestAnswerNotification;
use App\Notifications\tour\TourReservationExpiredNotification;
use App\Notifications\tour\TourReviewRequestNotification;
use App\Notifications\tour\TourTripReminderNotification;
use App\Services\TourGuideService;
use App\Services\TourGuestMailService;
use App\Services\TourTripService;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * Guest & guide trip tools: capacity, safety fields, states, guest page + requests,
 * scheduled mails, reviews, trip sheet, days off + guide pick, fee statement.
 * docs/FUNCTIONS_DOCS/shop/tour_trip_tools.md
 */
class TourTripToolsTest extends TourTestCase
{
    private function res($tour, array $attrs = []): Tour_reservation
    {
        $r = Tour_reservation::create(['tour_id' => $tour->id, 'name' => 'Nino Beridze', 'email' => 'nino-' . uniqid() . '@example.test', 'check_in' => now()->addDays(10)->toDateString(), 'persons' => 2, 'days' => 1]);
        DB::table('tour_reservations')->where('id', $r->id)->update($attrs + ['verificate' => 1, 'guide_id' => TourGuideService::main_guide_id($tour->id)]);
        return $r->fresh();
    }

    public function test_booking_saves_safety_fields_and_language(): void
    {
        $tour = $this->tour();
        $this->book($tour, ['emergency_name' => 'Mom', 'emergency_phone' => '599 11 22 33', 'health_notes' => 'Vegetarian', 'lang' => 'ka'])->assertSuccessful();
        $r = Tour_reservation::where('tour_id', $tour->id)->latest('id')->first();
        $this->assertSame('Mom', $r->emergency_name);
        $this->assertSame('Vegetarian', $r->health_notes);
        $this->assertSame('ka', $r->lang);
    }

    public function test_capacity_is_checked_again_when_the_reservation_is_saved(): void
    {
        $tour = $this->tour(['daily_capacity' => 4, 'max_persons' => 10]);
        $data = ['check_in' => now()->addDays(20)->format('Y-m-d'), 'days' => 1, 'persons' => 3, 'name' => 'A', 'email' => 'a@example.test'];
        \App\Services\TourReservationService::create($data, $tour->id);

        // both guests passed the form check before either row existed
        try {
            \App\Services\TourReservationService::create(['name' => 'B', 'email' => 'b@example.test'] + $data, $tour->id);
            $this->fail('overbooked');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('form_data.check_in', $e->errors());
        }
        $this->assertSame(1, \App\Models\Shop\Tour_reservation::where('tour_id', $tour->id)->count());
    }

    public function test_daily_capacity_blocks_overbooking_and_ignores_closed_reservations(): void
    {
        $tour = $this->tour(['daily_capacity' => 5, 'max_persons' => 10]);
        $day = now()->addDays(10)->toDateString();
        $first = $this->res($tour, ['check_in' => $day, 'persons' => 4, 'days' => 1]);

        $this->book($tour, ['check_in' => $day, 'days' => 1, 'persons' => 2])->assertStatus(422)->assertJsonValidationErrors('form_data.check_in');
        // a 2-day trip starting the day before overlaps the full day too
        $this->book($tour, ['check_in' => now()->addDays(9)->toDateString(), 'days' => 2, 'persons' => 2])->assertStatus(422);
        $this->book($tour, ['check_in' => $day, 'days' => 1, 'persons' => 1])->assertSuccessful();

        // cancelled reservations free their places
        TourTripService::set_state($first, 'cancelled', 'Ill');
        $this->book($tour, ['check_in' => $day, 'days' => 1, 'persons' => 3])->assertSuccessful();

        $info = TourTripService::capacity_info($tour->fresh());
        $this->assertSame(5, $info['daily']);
        $this->assertSame(4, ((array) $info['booked'])[$day]);
    }

    public function test_states_rules_and_counts(): void
    {
        $tour = $this->tour();
        $r = $this->res($tour);
        $this->assertNotNull(TourTripService::set_state($r, 'no_show'), 'no-show only after the start');
        $this->assertNull(TourTripService::set_state($r, 'cancelled', 'Weather'));
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertNotNull(TourGuideService::set_status($r->fresh(), true, null), 'cannot complete a cancelled one');

        // gone from the dashboard, counted in the state stats
        $stats = \App\Services\TourReservationService::dashboard_stats();
        $this->assertNotContains($r->id, array_column($stats['calendar'], 'id'));
        $this->assertGreaterThanOrEqual(1, $stats['states']['cancelled']);

        $this->assertNull(TourTripService::set_state($r->fresh(), null));
        $this->assertNull($r->fresh()->status);
    }

    public function test_guide_in_charge_can_cancel_but_a_stranger_cannot(): void
    {
        $tour = $this->tour();
        $r = $this->res($tour);
        Sanctum::actingAs($this->user(['name' => 'Stranger']));
        $this->postJson('/api/set_tour/trip/set_state/' . $r->id, ['state' => 'cancelled'])->assertStatus(403);

        Sanctum::actingAs(\App\Models\User::find($r->guide_id));
        $this->postJson('/api/set_tour/trip/set_state/' . $r->id, ['state' => 'cancelled', 'reason' => 'Storm'])->assertOk()->assertJsonPath('status', 'cancelled');
        // "expired" is the system's
        $this->postJson('/api/set_tour/trip/set_state/' . $r->id, ['state' => 'expired'])->assertStatus(422);
    }

    public function test_guest_page_needs_the_token_and_requests_reach_staff_and_answer_reaches_guest(): void
    {
        $tour = $this->tour();
        $r = $this->res($tour);
        $token = TourTripService::token($r, 'manage');

        $this->getJson('/api/tour_guest/manage/' . $r->id . '?token=wrong')->assertStatus(404);
        $this->getJson('/api/tour_guest/manage/' . $r->id . '?token=' . TourTripService::token($r, 'review'))->assertStatus(404);
        $this->getJson('/api/tour_guest/manage/' . $r->id . '?token=' . $token)->assertOk()->assertJsonPath('can_request', true)->assertJsonPath('verified', true);

        $this->postJson('/api/tour_guest/request/' . $r->id, ['token' => $token, 'type' => 'cancel'])->assertStatus(422);   // message required
        $this->postJson('/api/tour_guest/request/' . $r->id, ['token' => $token, 'type' => 'cancel', 'message' => 'We are sick'])->assertStatus(201);
        $guide = TourGuideService::contact($r->guide_id);
        $this->assertTrue($this->mailedTo(TourGuestRequestNotification::class, $guide['email']));

        $req = DB::table('tour_reservation_requests')->where('reservation_id', $r->id)->first();
        Sanctum::actingAs($this->admin());
        $this->postJson('/api/set_tour/trip/handle_request/' . $req->id, ['state' => 'done', 'answer' => 'Get well soon'])->assertOk();
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertSame('guest', $r->fresh()->status_by);
        $this->assertTrue($this->mailedTo(TourRequestAnswerNotification::class, $r->email));
        // answered twice → refused
        $this->postJson('/api/set_tour/trip/handle_request/' . $req->id, ['state' => 'declined'])->assertStatus(422);
    }

    public function test_tour_tasks_expire_remind_and_ask_for_review_once(): void
    {
        $tour = $this->tour(['meeting_point' => 'Kazbegi square', 'meeting_time' => '08:30']);
        $old = $this->res($tour, ['verificate' => 0]);
        DB::table('tour_reservations')->where('id', $old->id)->update(['created_at' => now()->subDays(6)]);
        $very_old = $this->res($tour, ['verificate' => 0]);
        DB::table('tour_reservations')->where('id', $very_old->id)->update(['created_at' => now()->subDays(60)]);
        $fresh_unconfirmed = $this->res($tour, ['verificate' => 0]);
        DB::table('tour_reservations')->where('id', $fresh_unconfirmed->id)->update(['created_at' => now()->subHours(30)]);
        $soon = $this->res($tour, ['check_in' => now()->addDays(2)->toDateString()]);
        $done = $this->res($tour, ['check_in' => now()->subDays(3)->toDateString(), 'days' => 1]);

        $this->artisan('app:tour-tasks')->assertSuccessful();

        $this->assertSame('expired', $old->fresh()->status);
        $this->assertTrue($this->mailedTo(TourReservationExpiredNotification::class, $old->email));
        $this->assertSame('expired', $very_old->fresh()->status);
        $this->assertFalse($this->mailedTo(TourReservationExpiredNotification::class, $very_old->email), 'old ones expire silently');
        $this->assertNotNull($fresh_unconfirmed->fresh()->confirm_reminder_sent_at);
        $this->assertNotNull($soon->fresh()->trip_reminder_sent_at);
        $this->assertTrue($this->mailedTo(TourTripReminderNotification::class, $soon->email));
        $this->assertNotNull($done->fresh()->review_requested_at);
        $this->assertTrue($this->mailedTo(TourReviewRequestNotification::class, $done->email));

        $at = $soon->fresh()->trip_reminder_sent_at;
        $this->artisan('app:tour-tasks')->assertSuccessful();
        $this->assertEquals($at, $soon->fresh()->trip_reminder_sent_at, 'sent once');

        $ics = TourGuestMailService::ics($soon->fresh());
        $this->assertStringContainsString('BEGIN:VEVENT', $ics);
        $this->assertStringContainsString('Kazbegi square', $ics);
    }

    public function test_review_flow_and_public_list(): void
    {
        $tour = $this->tour();
        $future = $this->res($tour);
        $this->postJson('/api/tour_guest/review/' . $future->id, ['token' => TourTripService::token($future, 'review'), 'rating' => 5])->assertStatus(422);

        $r = $this->res($tour, ['check_in' => now()->subDays(2)->toDateString()]);
        $token = TourTripService::token($r, 'review');
        $this->getJson('/api/tour_guest/review/' . $r->id . '?token=' . $token)->assertOk()->assertJsonPath('can_review', true);
        $this->postJson('/api/tour_guest/review/' . $r->id, ['token' => $token, 'rating' => 4, 'guide_rating' => 5, 'text' => 'Great', 'name' => 'Nino Beridze'])->assertOk();
        $this->postJson('/api/tour_guest/review/' . $r->id, ['token' => $token, 'rating' => 5, 'text' => 'Even better'])->assertOk();
        $this->assertSame(1, DB::table('tour_reviews')->where('reservation_id', $r->id)->count(), 'one per reservation');

        $pub = $this->getJson('/api/tour_guest/tour_reviews/' . $tour->id)->assertOk();
        $this->assertSame(1, $pub->json('count'));
        $this->assertEquals(5, $pub->json('average'));
        $this->assertSame('Nino B.', $pub->json('reviews.0.name'));
        $this->assertArrayNotHasKey('email', $pub->json('reviews.0'));
        $this->assertSame(['count' => 1, 'average' => 5.0], TourTripService::rating_summary($tour->id));
    }

    public function test_trip_sheet_guide_sees_only_own_reservations(): void
    {
        $tour = $this->tour(['meeting_point' => 'Station']);
        $helper = $this->user(['name' => 'Helper']);
        TourGuideService::add_guide($tour, $helper->id);
        $day = now()->addDays(4)->toDateString();
        $mine = $this->res($tour, ['check_in' => $day, 'guide_id' => $helper->id, 'health_notes' => 'Asthma', 'transfer' => 'tbilisi', 'persons' => 3]);
        $other = $this->res($tour, ['check_in' => now()->addDays(3)->toDateString(), 'days' => 2]);   // day 2 on $day

        Sanctum::actingAs($helper->fresh());
        $sheet = $this->getJson('/api/set_tour/trip/trip_sheet?date=' . $day)->assertOk()->json();
        $ids = collect($sheet['groups'])->flatMap(fn ($g) => array_column($g['reservations'], 'id'))->all();
        $this->assertSame([$mine->id], $ids);
        $this->assertSame('Asthma', $sheet['groups'][0]['reservations'][0]['health_notes']);
        $this->assertSame(3, $sheet['groups'][0]['transfer_seats']);

        Sanctum::actingAs($this->admin());
        $all = $this->getJson('/api/set_tour/trip/trip_sheet?date=' . $day)->assertOk()->json();
        $ids = collect($all['groups'])->flatMap(fn ($g) => array_column($g['reservations'], 'id'))->all();
        $this->assertContains($other->id, $ids);
        $row = collect($all['groups'])->flatMap(fn ($g) => $g['reservations'])->firstWhere('id', $other->id);
        $this->assertSame(2, $row['day_n']);
    }

    public function test_general_guide_off_passes_new_booking_to_a_free_guide_with_fee(): void
    {
        $general = $this->user(['name' => 'General']);
        $tour = $this->tour([], $general);
        $helper = $this->user(['name' => 'Helper']);
        TourGuideService::add_guide($tour, $helper->id);

        Sanctum::actingAs($general);
        $day = now()->addDays(10)->toDateString();
        $this->postJson('/api/set_tour/trip/days_off', ['date_from' => $day, 'date_to' => $day, 'note' => 'Wedding'])->assertStatus(201);
        $this->postJson('/api/set_tour/trip/days_off', ['date_from' => now()->subDay()->toDateString(), 'date_to' => $day])->assertStatus(422);

        $this->book($tour, ['check_in' => $day, 'days' => 1, 'persons' => 2])->assertSuccessful();
        $r = Tour_reservation::where('tour_id', $tour->id)->latest('id')->first();
        $this->assertSame($helper->id, (int) $r->guide_id);
        $this->assertEquals(15, $r->commission_percent);

        $this->book($tour, ['check_in' => now()->addDays(12)->toDateString(), 'days' => 1, 'persons' => 2])->assertSuccessful();
        $this->assertSame($general->id, (int) Tour_reservation::where('tour_id', $tour->id)->latest('id')->value('guide_id'));

        // someone else's days off: only with tour_reservation edit
        Sanctum::actingAs($helper->fresh());
        $this->getJson('/api/set_tour/trip/days_off?user_id=' . $general->id)->assertStatus(403);
    }

    public function test_fee_statement_month_totals_and_access(): void
    {
        $tour = $this->tour();
        $helper = $this->user(['name' => 'Helper']);
        TourGuideService::add_guide($tour, $helper->id);
        $base = ['guide_id' => $helper->id, 'commission_percent' => 15, 'price_currency' => 'EUR', 'completed_at' => now()->startOfMonth()->addDay()];
        $this->res($tour, $base + ['commission_amount' => 30, 'price_total' => 200]);
        $this->res($tour, $base + ['commission_amount' => 15, 'price_total' => 100, 'commission_paid_at' => now()]);
        $this->res($tour, ['guide_id' => $helper->id, 'commission_percent' => 15, 'commission_amount' => 9, 'price_currency' => 'EUR', 'completed_at' => now()->subMonths(2)]);

        Sanctum::actingAs($helper->fresh());
        $s = $this->getJson('/api/set_tour/trip/fee_statement?month=' . now()->format('Y-m'))->assertOk()->json();
        $this->assertCount(2, $s['lines']);
        $this->assertEquals(45, $s['total']['EUR']);
        $this->assertEquals(30, $s['unpaid']['EUR']);
        $this->assertEquals(39, $s['unpaid_all']['EUR']);
        $this->getJson('/api/set_tour/trip/fee_statement?guide_id=' . TourGuideService::main_guide_id($tour->id))->assertStatus(403);
    }

    public function test_expired_reservation_confirmed_late_comes_back_when_free(): void
    {
        $tour = $this->tour();
        $r = $this->res($tour, ['verificate' => 0]);
        TourTripService::set_state($r, 'expired', null, 'system');
        $token = \App\Services\TourReservationService::token($r->fresh());
        $this->postJson('/api/set_user_reservation/verify_reservation/' . $r->id, ['token' => $token])->assertOk()->assertJsonPath('status', 'verified');
        $this->assertNull($r->fresh()->status);

        $c = $this->res($tour, ['verificate' => 0]);
        TourTripService::set_state($c, 'cancelled');
        $this->postJson('/api/set_user_reservation/verify_reservation/' . $c->id, ['token' => \App\Services\TourReservationService::token($c->fresh())])->assertStatus(409);
    }
}
