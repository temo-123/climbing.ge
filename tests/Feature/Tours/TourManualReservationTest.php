<?php

namespace Tests\Feature\Tours;

use App\Models\Shop\Tour_reservation;
use App\Notifications\tour\ReservationCreatingGuideNotification;
use App\Notifications\tour\ReservationSacsesfulNotification;
use App\Notifications\tour\ReservationVerifyEmail;
use App\Services\TourGuideService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Manual (custom) reservations: a guest booked by phone / WhatsApp… and staff or the
 * guide adds it in the panel. docs/FUNCTIONS_DOCS/shop/tour_manual_reservations.md
 */
class TourManualReservationTest extends TourTestCase
{
    private function manual(array $over = []): array
    {
        return array_merge([
            'name' => 'Phone Guest', 'phone' => '+995 599 00 00 00', 'source' => 'whatsapp', 'source_note' => 'wrote on WhatsApp',
            'check_in' => now()->addDays(20)->format('Y-m-d'), 'days' => 2, 'persons' => 2,
        ], $over);
    }

    private function add($tour, array $over = [])
    {
        return $this->postJson('/api/set_tour/manual_reservation/add/' . $tour->id, ['form_data' => $this->manual($over)]);
    }

    public function test_staff_add_a_phone_booking_with_only_name_and_phone(): void
    {
        $general = $this->user(['name' => 'Gia']);
        $tour = $this->tour([], $general);
        $admin = $this->admin();
        $this->actingAs($admin, 'sanctum');

        $res = $this->add($tour)->assertOk();
        $r = Tour_reservation::find($res->json('id'));

        $this->assertSame('whatsapp', $r->source);
        $this->assertSame('wrote on WhatsApp', $r->source_note);
        $this->assertSame($admin->id, (int) $r->created_by);
        $this->assertSame(1, (int) $r->verificate);
        $this->assertSame('manual', $r->verify_method);
        $this->assertNull($r->email);
        // tour price rules: 2 days = 180 € per person × 2 persons
        $this->assertEquals(360, $r->price_total);
        $this->assertFalse($r->price_manual);
        $this->assertSame($general->id, (int) $r->guide_id);
        // the guide in charge hears about it, nobody is linked to the admin's account
        $this->assertTrue($this->mailedTo(ReservationCreatingGuideNotification::class, $general->email));
        $this->assertSame(0, DB::table('tour_reservations_users')->where('reservation_id', $r->id)->count());
        // shows in the admin list like a website booking
        $ids = collect($this->getJson('/api/set_tour/get_reservation/get_all_reservations')->assertOk()->json())->pluck('id');
        $this->assertTrue($ids->contains($r->id));
    }

    public function test_agreed_price_guest_mail_and_unconfirmed_booking(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin(), 'sanctum');

        // agreed price + notify the guest → the "confirmed" mail goes to the guest
        $res = $this->add($tour, ['email' => 'Guest.Manual@Example.test', 'price_total' => 500, 'notify_guest' => true])->assertOk();
        $r = Tour_reservation::find($res->json('id'));
        $this->assertEquals(500, $r->price_total);
        $this->assertTrue($r->price_manual);
        // the price card / mails read a full snapshot: agreed price, 250 per person
        $this->assertSame('manual', $r->price_details['price_type']);
        $this->assertEquals(250, $r->price_details['per_person']);
        $lines = \App\Services\TourReservationService::price_lines($r);
        $this->assertStringStartsWith('agreed price for 2 persons', $lines['breakdown']);
        $this->assertStringStartsWith('500', $lines['total']);
        $this->assertStringStartsWith('250', $lines['per_person']);
        $this->assertEquals(500, \App\Services\TourReservationService::amount($r->price_total, $r->gear_price_total));
        $this->assertSame('guest.manual@example.test', $r->email);
        $this->assertTrue($this->mailedTo(ReservationSacsesfulNotification::class, 'guest.manual@example.test'));

        // no guest mail unless asked
        $quiet = $this->add($tour, ['email' => 'quiet@example.test'])->assertOk();
        $this->assertFalse($this->mailedTo(ReservationSacsesfulNotification::class, 'quiet@example.test'));

        // not confirmed yet + notify → the normal confirmation link mail
        $wait = $this->add($tour, ['email' => 'wait@example.test', 'confirmed' => false, 'notify_guest' => true])->assertOk();
        $this->assertSame(0, (int) Tour_reservation::find($wait->json('id'))->verificate);
        $this->assertTrue($this->mailedTo(ReservationVerifyEmail::class, 'wait@example.test'));
    }

    public function test_validation_past_dates_and_capacity_override(): void
    {
        $tour = $this->tour(['daily_capacity' => 3]);
        $this->actingAs($this->admin(), 'sanctum');

        // a name and one way to reach the guest
        $this->add($tour, ['phone' => null])->assertStatus(422)->assertJsonValidationErrors(['form_data.phone', 'form_data.email']);
        $this->add($tour, ['source' => 'pigeon'])->assertStatus(422)->assertJsonValidationErrors(['form_data.source']);

        // a past trip can be recorded
        $this->add($tour, ['check_in' => now()->subDays(30)->format('Y-m-d')])->assertOk();

        // over the daily capacity: refused, unless "add anyway"
        $this->add($tour, ['persons' => 4])->assertStatus(422)->assertJsonValidationErrors(['form_data.check_in']);
        $this->add($tour, ['persons' => 4, 'ignore_capacity' => true])->assertOk();
    }

    public function test_guide_adds_bookings_only_for_own_tours_and_in_own_charge(): void
    {
        $general = $this->user(['name' => 'General']);
        $tour = $this->tour([], $general);
        $helper = $this->user(['name' => 'Helper']);
        TourGuideService::add_guide($tour, $helper->id);
        $other = $this->tour();

        $this->actingAs($helper->fresh(), 'sanctum');
        $form = $this->getJson('/api/set_tour/manual_reservation/form_data')->assertOk()->json();
        $this->assertFalse($form['can_pick_guide']);
        $this->assertEquals([$tour->id], collect($form['tours'])->pluck('id')->all());

        // the guide can't hand it to someone else
        $res = $this->add($tour, ['guide_id' => $general->id])->assertOk();
        $r = Tour_reservation::find($res->json('id'));
        $this->assertSame($helper->id, (int) $r->guide_id);

        // not their tour → refused
        $this->add($other)->assertForbidden();

        // edits their own manual booking
        $this->postJson('/api/set_tour/manual_reservation/edit/' . $r->id, ['form_data' => $this->manual(['persons' => 3, 'name' => 'Fixed Name'])])->assertOk();
        $this->assertSame('Fixed Name', $r->fresh()->name);
        $this->assertSame(3, (int) $r->fresh()->persons);

        // but not a website booking
        $web = Tour_reservation::find($this->book_as_guest($tour));
        $this->actingAs($helper->fresh(), 'sanctum');
        $this->postJson('/api/set_tour/manual_reservation/edit/' . $web->id, ['form_data' => $this->manual()])->assertForbidden();

        // an ordinary user (no Guide role) can't use it at all
        $plain = $this->user();
        DB::table('user_role')->where('user_id', $plain->id)->delete();
        $this->actingAs($plain->fresh(), 'sanctum');
        $this->getJson('/api/set_tour/manual_reservation/form_data')->assertForbidden();
        $this->add($tour)->assertForbidden();
    }

    public function test_unpriced_booking_is_flagged_on_the_money_card_and_fixed_by_an_agreed_price(): void
    {
        $tour = $this->tour();
        $this->actingAs($this->admin(), 'sanctum');
        $before = \App\Services\TourReservationService::dashboard_stats()['money']['EUR']['upcoming'] ?? 0;

        // 5 days: the tour has prices only for 1–2 days → "on request", confirmed, no price
        $id = $this->add($tour, ['days' => 5])->assertOk()->json('id');
        $this->assertNull(Tour_reservation::find($id)->price_total);
        $stats = \App\Services\TourReservationService::dashboard_stats();
        $this->assertContains($id, $stats['unpriced']['ids']);
        $this->assertEquals($before, $stats['money']['EUR']['upcoming'] ?? 0);

        // Edit details → agreed price: counted, no longer flagged
        $this->postJson('/api/set_tour/manual_reservation/edit/' . $id, ['form_data' => $this->manual(['days' => 5, 'price_total' => 900])])->assertOk();
        $stats = \App\Services\TourReservationService::dashboard_stats();
        $this->assertNotContains($id, $stats['unpriced']['ids']);
        $this->assertEquals($before + 900, $stats['money']['EUR']['upcoming']);
    }

    private function book_as_guest($tour): int
    {
        $email = 'web-' . uniqid() . '@example.test';
        $this->app['auth']->forgetGuards();
        $this->book($tour, ['email' => $email])->assertOk();
        return (int) Tour_reservation::where('email', $email)->value('id');
    }
}
