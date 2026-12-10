<?php

namespace Tests\Feature\Tours;

use App\Models\Shop\Tour_gear;
use App\Models\Shop\Tour_reservation;
use App\Notifications\tour\AdminNewReservationNotification;
use App\Notifications\tour\ReservationCreatingGuideNotification;
use App\Notifications\tour\ReservationGuideAssignedNotification;
use App\Notifications\tour\ReservationSacsesfulNotification;
use App\Notifications\tour\ReservationVerifyEmail;
use App\Services\TourGearService;
use App\Services\TourGuideService;
use App\Services\TourReservationService;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

/**
 * Gear list (shared catalogue), trip details in the reservation form (experience,
 * gear, transfer), the guide's read-only details, and every reservation mail rendered
 * for real (template errors would otherwise only show in the queue worker).
 * docs/FUNCTIONS_DOCS/shop/tour_gear.md
 */
class TourGearAndTripDetailsTest extends TourTestCase
{
    private function gear(string $name, bool $rentable = true): Tour_gear
    {
        return TourGearService::save_item(['us_name' => $name . ' ' . uniqid(), 'ka_name' => 'KA ' . $name, 'rentable' => $rentable]);
    }

    public function test_transfer_is_required_and_experience_defaults_to_first_time(): void
    {
        $tour = $this->tour();

        $this->book($tour, ['transfer' => ''])->assertStatus(422)->assertJsonValidationErrors('form_data.transfer');
        $this->book($tour, ['transfer' => 'helicopter'])->assertStatus(422)->assertJsonValidationErrors('form_data.transfer');
        $this->book($tour, ['climbing_experience' => 'guru'])->assertStatus(422)->assertJsonValidationErrors('form_data.climbing_experience');

        $this->book($tour, ['email' => 'first@example.test', 'transfer' => 'self'])->assertOk();
        $r = Tour_reservation::where('email', 'first@example.test')->firstOrFail();
        $this->assertSame('first_time', $r->climbing_experience, 'nothing chosen = first time');
        $this->assertSame('self', $r->transfer);
        $this->assertSame('own', $r->gear_choice);
        $this->assertNull($r->gear_rent);

        // gear is required: a tour without a list needs own / rent
        $this->book($tour, ['gear_choice' => ''])->assertStatus(422)->assertJsonValidationErrors('form_data.gear_choice');
        $this->book($tour, ['gear_choice' => 'partial'])->assertStatus(422)->assertJsonValidationErrors('form_data.gear_choice');

        $this->book($tour, ['email' => 'pro@example.test', 'climbing_experience' => 'experienced'])->assertOk();
        $this->assertSame('experienced', Tour_reservation::where('email', 'pro@example.test')->value('climbing_experience'));
    }

    public function test_every_gear_item_must_be_answered_and_the_missing_ones_are_kept(): void
    {
        $tour = $this->tour();
        $axe = $this->gear('Ice axe');
        $boots = $this->gear('Boots');
        $gloves = $this->gear('Gloves', false); // not for rent
        $other = $this->gear('Not on this tour');
        TourGearService::save_tour_gear($tour, [['id' => $axe->id, 'required' => true], ['id' => $boots->id, 'required' => true], ['id' => $gloves->id, 'required' => false]]);

        // every item needs "have" / "need" — also the recommended one
        $this->book($tour, ['gear' => []])->assertStatus(422)->assertJsonValidationErrors('form_data.gear');
        $this->book($tour, ['gear' => [$axe->id => 'have', $boots->id => 'have']])->assertStatus(422)->assertJsonValidationErrors('form_data.gear');
        $this->book($tour, ['gear' => [$axe->id => 'have', $boots->id => 'have', $gloves->id => 'maybe']])->assertStatus(422);
        // gear_choice alone doesn't replace the answers when the tour has a list
        $this->book($tour, ['gear_choice' => 'own'])->assertStatus(422)->assertJsonValidationErrors('form_data.gear');

        $this->book($tour, ['email' => 'part@example.test', 'gear' => [$axe->id => 'need', $boots->id => 'have', $gloves->id => 'need', $other->id => 'need']])->assertOk();
        $part = Tour_reservation::where('email', 'part@example.test')->firstOrFail();
        $this->assertSame('partial', $part->gear_choice);
        $this->assertSame([$axe->id, $gloves->id], array_column($part->gear_rent, 'id'), 'only items of this tour');
        $this->assertFalse($part->gear_rent[1]['rentable'], 'missing and not for rent');
        $this->assertSame('Needs some gear: ' . $axe->us_name . ', ' . $gloves->us_name . ' (not for rent)', TourReservationService::trip_lines($part)[1]['value']);

        $all = [$axe->id => 'need', $boots->id => 'need', $gloves->id => 'need'];
        $this->book($tour, ['email' => 'all@example.test', 'gear' => $all])->assertOk();
        $this->assertSame('rent', Tour_reservation::where('email', 'all@example.test')->value('gear_choice'));

        $this->book($tour, ['email' => 'own@example.test', 'gear' => array_map(fn () => 'have', $all)])->assertOk();
        $own = Tour_reservation::where('email', 'own@example.test')->firstOrFail();
        $this->assertSame('own', $own->gear_choice);
        $this->assertNull($own->gear_rent);

        // deleting the item later keeps the name on the reservation
        $name = $axe->us_name;
        $axe->delete();
        $this->assertSame($name, $part->fresh()->gear_rent[0]['us_name']);
        $this->assertCount(2, TourGearService::tour_gear($tour), 'link removed with the item (CASCADE)');
    }

    public function test_gear_rent_price_is_calculated_and_kept_with_the_reservation(): void
    {
        $tour = $this->tour();
        $axe = TourGearService::save_item(['us_name' => 'Ice axe ' . uniqid(), 'rentable' => true, 'rent_price' => 10]);
        $boots = TourGearService::save_item(['us_name' => 'Boots ' . uniqid(), 'rentable' => true, 'rent_price' => 7.5]);
        $helmet = TourGearService::save_item(['us_name' => 'Helmet ' . uniqid(), 'rentable' => true]); // free
        $gloves = TourGearService::save_item(['us_name' => 'Gloves ' . uniqid(), 'rentable' => false, 'rent_price' => 99]); // not for rent → no price
        TourGearService::save_tour_gear($tour, collect([$axe, $boots, $helmet, $gloves])->map(fn ($g) => ['id' => $g->id, 'required' => true])->all());
        $this->assertSame(10.0, TourGearService::tour_gear($tour)[0]['rent_price'], 'the form gets the price');

        // (10 + 7.5) × 3 persons × 2 days = 105; the helmet is free, the gloves aren't rented
        $all = [$axe->id => 'need', $boots->id => 'need', $helmet->id => 'need', $gloves->id => 'need'];
        $this->book($tour, ['email' => 'price@example.test', 'gear' => $all])->assertOk()->assertJsonPath('price.gear_total', 105);
        $r = Tour_reservation::where('email', 'price@example.test')->firstOrFail();
        $this->assertSame(105.0, $r->gear_price_total);
        $this->assertSame(540.0, $r->price_total, 'the tour price stays apart from the gear rent');
        $this->assertNull($r->gear_rent[3]['price'], 'not for rent → no price');
        $this->assertStringStartsWith('645', TourReservationService::price_lines($r)['with_gear']);

        // the mails' price card: total with gear big, then the tour and the gear rent lines
        Notification::assertSentOnDemand(ReservationVerifyEmail::class, function ($n, $channels, $notifiable) {
            if (strtolower($notifiable->routes['mail'] ?? '') !== 'price@example.test') return false;
            $html = (string) $n->toMail($notifiable)->render();
            $this->assertStringContainsString('Price with gear rent', $html);
            $this->assertMatchesRegularExpression('/645[^<]*<\/strong>/', $html, 'big number = tour + gear');
            $this->assertMatchesRegularExpression('/Tour 540/', $html);
            $this->assertMatchesRegularExpression('/Gear rent 105/', $html);
            $this->assertStringContainsString('/day', $html);
            $this->assertStringNotContainsString('&lt;span', $html, 'HTML not escaped by the markdown renderer');
            return true;
        });

        // the fee and the revenue stats count tour + gear: 15 % of 645 with a helper guide
        $this->assertSame(645.0, TourReservationService::amount($r->price_total, $r->gear_price_total));
        $this->assertNull(TourReservationService::amount(null, 105), 'price on request → final price unknown');
        $helper = $this->user(['name' => 'Helper']);
        TourGuideService::add_guide($tour, $helper->id);
        $r->guide_id = $helper->id;
        TourGuideService::apply_commission($r);
        $this->assertSame(round(645 * TourGuideService::COMMISSION_PERCENT / 100, 2), $r->commission_amount);

        // a later price change doesn't touch the reservation
        TourGearService::save_item(['us_name' => $axe->us_name, 'rentable' => true, 'rent_price' => 50], $axe);
        $this->assertSame(105.0, $r->fresh()->gear_price_total);

        // has everything / needs only free gear → no rent
        $this->book($tour, ['email' => 'free@example.test', 'gear' => [$axe->id => 'have', $boots->id => 'have', $helmet->id => 'need', $gloves->id => 'have']])->assertOk();
        $this->assertNull(Tour_reservation::where('email', 'free@example.test')->value('gear_price_total'));

        // the rent price needs tour › edit and must be a number ≥ 0
        Sanctum::actingAs($this->admin());
        $this->postJson("/api/set_tour/edit_gear/{$axe->id}", ['us_name' => $axe->us_name, 'rent_price' => -1])->assertStatus(422);
        $this->postJson("/api/set_tour/edit_gear/{$axe->id}", ['us_name' => $axe->us_name, 'rent_price' => 12.5])->assertOk()->assertJsonPath('item.rent_price', 12.5);
    }

    public function test_gear_to_prepare_alert_counts_until_marked_prepared(): void
    {
        $tour = $this->tour();
        $axe = $this->gear('Ice axe');
        TourGearService::save_tour_gear($tour, [['id' => $axe->id, 'required' => true]]);
        $this->book($tour, ['email' => 'needs@example.test', 'gear' => [$axe->id => 'need']])->assertOk();
        $this->book($tour, ['email' => 'hasall@example.test', 'gear' => [$axe->id => 'have']])->assertOk();
        $needs = Tour_reservation::where('email', 'needs@example.test')->firstOrFail();
        $hasall = Tour_reservation::where('email', 'hasall@example.test')->firstOrFail();
        $in = fn ($r) => TourGearService::to_prepare_query()->where('id', $r->id)->exists();

        // not confirmed yet → not in the alert; confirmed → in it
        $this->assertFalse($in($needs));
        TourReservationService::verify($needs, 'admin');
        TourReservationService::verify($hasall, 'admin');
        $this->assertTrue($in($needs));
        $this->assertFalse($in($hasall), 'has all the gear');

        // admin home Tours card: the same number
        Sanctum::actingAs($this->admin());
        $this->getJson('/api/get_dashboard/get_admin_overview')->assertOk()
            ->assertJsonPath('blocks.tours.tour_gear_to_prepare', TourGearService::to_prepare_query()->count());

        // "Mark gear prepared" → out of the alert; undo → back in
        $this->postJson("/api/set_tour/set_reservation/set_status/{$needs->id}", ['gear_ready' => true])->assertOk();
        $this->assertNotNull($needs->fresh()->gear_ready_at);
        $this->assertFalse($in($needs));
        $this->postJson("/api/set_tour/set_reservation/set_status/{$needs->id}", ['gear_ready' => false])->assertOk();
        $this->assertTrue($in($needs));
        // a guest with all the gear has nothing to prepare
        $this->postJson("/api/set_tour/set_reservation/set_status/{$hasall->id}", ['gear_ready' => true])->assertStatus(422);
        // completed trips leave the alert
        TourGuideService::set_status($needs->fresh(), true, null);
        $this->assertFalse($in($needs));

        // a guide can't mark it
        Sanctum::actingAs($this->user());
        $this->postJson("/api/set_tour/set_reservation/set_status/{$needs->id}", ['gear_ready' => true])->assertForbidden();
    }

    public function test_gear_catalogue_is_shared_between_tours_and_needs_permissions(): void
    {
        $tour_a = $this->tour();
        $tour_b = $this->tour();

        $guide = $this->user();
        Sanctum::actingAs($guide);
        $this->getJson("/api/set_tour/get_tour_gear/{$tour_a->id}")->assertForbidden();
        $this->postJson('/api/set_tour/add_gear', ['us_name' => 'Helmet'])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson('/api/set_tour/add_gear', ['us_name' => 'x'])->assertStatus(422);
        $id = $this->postJson('/api/set_tour/add_gear', ['us_name' => 'Helmet', 'ka_name' => 'ჩაფხუტი', 'tour_id' => $tour_a->id, 'required' => false])
            ->assertOk()->assertJsonPath('gear.0.us_name', 'Helmet')->assertJsonPath('gear.0.required', false)->json('item.id');

        // the same item picked for another tour
        $this->postJson("/api/set_tour/save_tour_gear/{$tour_b->id}", ['items' => [['id' => $id, 'required' => true], ['id' => 99999999]]])
            ->assertOk()->assertJsonCount(1, 'gear')->assertJsonPath('gear.0.id', $id);
        $catalog = collect($this->getJson("/api/set_tour/get_tour_gear/{$tour_a->id}")->assertOk()->json('catalog'));
        $this->assertSame(2, $catalog->firstWhere('id', $id)['tours_count']);

        // rename once → every tour
        $this->postJson("/api/set_tour/edit_gear/{$id}", ['us_name' => 'Climbing helmet', 'rentable' => false])->assertOk();
        $this->assertSame('Climbing helmet', TourGearService::tour_gear($tour_b)[0]['us_name']);
        $this->assertFalse(TourGearService::tour_gear($tour_b)[0]['rentable']);

        // the public form gets the list with the prices
        $this->getJson("/api/get_tour/get_tour_prices/{$tour_b->id}")->assertOk()->assertJsonPath('gear.0.us_name', 'Climbing helmet');

        $this->deleteJson("/api/set_tour/del_gear/{$id}")->assertOk();
        $this->assertSame([], TourGearService::tour_gear($tour_a));
        $this->assertSame([], TourGearService::tour_gear($tour_b));
    }

    public function test_guide_details_show_all_data_and_confirmation_status(): void
    {
        $general = $this->user(['name' => 'General']);
        $tour = $this->tour([], $general);
        $axe = $this->gear('Ice axe');
        TourGearService::save_tour_gear($tour, [['id' => $axe->id, 'required' => true]]);
        $this->book($tour, ['email' => 'trip@example.test', 'gear' => [$axe->id => 'need'], 'climbing_experience' => 'some']);
        $r = Tour_reservation::where('email', 'trip@example.test')->firstOrFail();

        Sanctum::actingAs($general);
        $this->getJson("/api/set_tour/get_reservation/get_guide_reservation/{$r->id}")->assertOk()
            ->assertJsonPath('climbing_experience', 'some')
            ->assertJsonPath('gear_choice', 'rent')
            ->assertJsonPath('gear_rent.0.id', $axe->id)
            ->assertJsonPath('transfer', 'tbilisi')
            ->assertJsonPath('persons', 3)
            ->assertJsonPath('days', 2)
            ->assertJsonPath('verificate', 0)
            ->assertJsonPath('tour_gear.0.id', $axe->id)
            ->assertJsonPath('tour_id', $tour->id)
            ->assertJsonPath('email', 'trip@example.test')
            ->assertJsonPath('phone', '+995 555 12 34 56')
            ->assertJsonPath('text', 'We are three beginners.')
            ->assertJsonPath('city', 'Tbilisi');

        // Guide page / tour modal rows carry the trip answers too
        $row = collect(TourGuideService::guide_reservations($general->id, $tour->id))->firstWhere('id', $r->id);
        $this->assertSame('rent', $row['gear_choice']);
        $this->assertSame($axe->id, $row['gear_rent'][0]['id']);
        $this->assertSame('tbilisi', $row['transfer']);
        $this->assertSame('some', $row['climbing_experience']);
        $this->assertSame('We are three beginners.', $row['text']);
        $this->assertSame('trip@example.test', $row['email']);
        $this->assertSame(0, $row['verificate']);
        $this->assertNotNull($row['verify_sent_at'], 'the confirm mail was sent');

        TourReservationService::verify($r, 'admin');
        $this->getJson("/api/set_tour/get_reservation/get_guide_reservation/{$r->id}")->assertOk()
            ->assertJsonPath('verificate', 1)
            ->assertJsonPath('email', 'trip@example.test');

        // another guide can't open it
        Sanctum::actingAs($this->user());
        $this->getJson("/api/set_tour/get_reservation/get_guide_reservation/{$r->id}")->assertForbidden();

        // admin details carry the same trip fields
        Sanctum::actingAs($this->admin());
        $this->getJson("/api/set_tour/get_reservation/get_reservation/{$r->id}")->assertOk()
            ->assertJsonPath('transfer', 'tbilisi')->assertJsonPath('tour_gear.0.id', $axe->id);
    }

    /**
     * Every reservation mail renders (queued mails fail silently in the worker otherwise),
     * the confirm button carries a working link, and the trip rows are in the card.
     */
    public function test_every_reservation_mail_renders_with_a_working_confirm_link_and_trip_details(): void
    {
        $general = $this->user(['name' => 'General']);
        $tour = $this->tour([], $general);
        $helper = $this->user(['name' => 'Helper']);
        TourGuideService::add_guide($tour, $helper->id);
        $axe = $this->gear('Ice axe');
        TourGearService::save_tour_gear($tour, [['id' => $axe->id, 'required' => true]]);

        $boots = $this->gear('Boots');
        TourGearService::save_tour_gear($tour, [['id' => $axe->id, 'required' => true], ['id' => $boots->id, 'required' => true]]);
        $this->book($tour, ['email' => 'mail@example.test', 'gear' => [$axe->id => 'need', $boots->id => 'have']])->assertOk();
        $r = Tour_reservation::where('email', 'mail@example.test')->firstOrFail();

        $html = [];
        $grab = function (string $class, ?string $to = null) use (&$html) {
            Notification::assertSentOnDemand($class, function ($n, $channels, $notifiable) use ($class, $to, &$html) {
                if ($to && strtolower($notifiable->routes['mail'] ?? '') !== strtolower($to)) return false;
                $this->assertContains('mail', $channels);
                $mail = $n->toMail($notifiable);
                $this->assertNotEmpty($mail->subject, $class . ' has a subject');
                $html[$class] = (string) $mail->render();
                return true;
            });
        };

        // 1. "please confirm" mail to the guest: button → shop confirm page with a valid token
        $grab(ReservationVerifyEmail::class, 'mail@example.test');
        $url = TourReservationService::confirm_url($r);
        $this->assertStringContainsString(config('app.shop_url') . '/confirm_reservation/' . $r->id . '/', $url);
        $this->assertStringContainsString(e($url), $html[ReservationVerifyEmail::class]);
        $token = substr($url, strrpos($url, '/') + 1);
        $this->assertTrue(TourReservationService::token_valid($r, $token));
        $this->assertStringContainsString('Transfer from Tbilisi', $html[ReservationVerifyEmail::class]);
        $this->assertStringContainsString('Needs some gear: ' . $axe->us_name, $html[ReservationVerifyEmail::class]);
        $this->assertStringContainsString('First time', $html[ReservationVerifyEmail::class]);
        $this->assertStringNotContainsString('+995 555 12 34 56', $html[ReservationVerifyEmail::class], 'no phone in the guest confirm mail');

        // 2. office notice
        $grab(AdminNewReservationNotification::class, $this->siteEmail());
        $this->assertStringContainsString('Transfer from Tbilisi', $html[AdminNewReservationNotification::class]);

        // 3. the guest presses the link → confirmed mails
        $this->postJson("/api/set_user_reservation/verify_reservation/{$r->id}", ['token' => $token])->assertOk()->assertJsonPath('status', 'verified')
            ->assertJsonPath('reservation.transfer', 'tbilisi')->assertJsonPath('reservation.gear_choice', 'partial');
        $grab(ReservationSacsesfulNotification::class, 'mail@example.test');
        $grab(ReservationCreatingGuideNotification::class, $general->email);
        foreach ([ReservationSacsesfulNotification::class, ReservationCreatingGuideNotification::class] as $c) {
            $this->assertStringContainsString('Transfer from Tbilisi', $html[$c], $c);
            $this->assertStringContainsString($axe->us_name, $html[$c], $c);
        }

        // 4. switched to another guide
        TourGuideService::assign($r->fresh(), $helper->id, $this->admin());
        $grab(ReservationGuideAssignedNotification::class, $helper->email);
        $this->assertStringContainsString('Transfer from Tbilisi', $html[ReservationGuideAssignedNotification::class]);

        // 4b. assigned before the guest confirmed: the guide still gets the guest's contacts
        $md = TourReservationService::mail_data($r->fresh()->forceFill(['verificate' => 0]));
        $unconfirmed = (string) (new ReservationGuideAssignedNotification($md, null, null, null, '#'))->toMail(null)->render();
        $this->assertStringContainsString('mailto:mail@example.test', $unconfirmed);
        $this->assertStringContainsString('hasn\'t confirmed', $unconfirmed);
        $this->assertStringContainsString('📞 Call', $unconfirmed);

        // 5. resend while not confirmed: a second, identical link; nothing once confirmed
        $answers = [$axe->id => 'have', $boots->id => 'have'];
        $this->book($tour, ['email' => 'again@example.test', 'gear' => $answers])->assertOk();
        $again = Tour_reservation::where('email', 'again@example.test')->firstOrFail();
        TourReservationService::resend_verify_mail($again);
        $this->assertSame(2, (int) $again->fresh()->verify_sent_count);
        Notification::assertSentOnDemandTimes(ReservationVerifyEmail::class, 3); // mail@ + again@ ×2
        TourReservationService::resend_verify_mail($r->fresh());
        Notification::assertSentOnDemandTimes(ReservationVerifyEmail::class, 3);

        // two confirm clicks racing on stale copies: only one sends the mails
        $this->book($tour, ['email' => 'race@example.test', 'gear' => $answers])->assertOk();
        $tab1 = Tour_reservation::where('email', 'race@example.test')->firstOrFail();
        $tab2 = Tour_reservation::find($tab1->id);
        $this->assertTrue(TourReservationService::verify($tab1));
        $this->assertFalse(TourReservationService::verify($tab2), 'the second (stale) copy loses');
        Notification::assertSentOnDemandTimes(ReservationSacsesfulNotification::class, 2); // mail@ + race@ once
        $this->assertSame(1, (int) $tab2->verificate);

        // an old reservation (no trip answers) still renders
        $old = Tour_reservation::where('email', 'again@example.test')->firstOrFail();
        $old->forceFill(['climbing_experience' => null, 'gear_choice' => null, 'gear_rent' => null, 'transfer' => null])->save();
        $this->assertSame([], TourReservationService::trip_lines($old));
    }
}
