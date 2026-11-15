<?php

namespace Tests\Feature\Payments;

use App\Models\Guide\Donation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Donations with PAYMENT_GATEWAY=keepz, against the fake Keepz server (FakesKeepz). */
class KeepzDonationPaymentTest extends TestCase
{
    use DatabaseTransactions;
    use FakesKeepz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeKeepz();
    }

    private function donate(float $amount = 25): Donation
    {
        $res = $this->postJson('/api/set_donation/process', [
            'amount' => $amount, 'name' => 'Nino', 'email' => 'donor-' . Str::random(8) . '@example.test', 'comment' => 'test',
        ]);
        $res->assertOk()->assertJsonPath('success', true);
        $donation = Donation::find($res->json('donation_id'));
        $this->assertSame('https://checkout.keepz.test/' . $donation->tbc_pay_id, $res->json('checkout_url'));
        return $donation;
    }

    private function keepz_callback(Donation $d, string $status)
    {
        $this->keepzStatuses[$d->tbc_pay_id] = $status;
        return $this->postJson('/api/set_donation/callback', $this->keepzCallbackBody($d->tbc_pay_id, $status));
    }

    public function test_guest_donation_creates_a_keepz_order(): void
    {
        $d = $this->donate(25);

        $this->assertSame('keepz', $d->payment_gateway);
        $this->assertTrue(Str::isUuid($d->tbc_pay_id));
        $this->assertSame(Donation::STATUS_PENDING, $d->status);

        $payload = $this->keepzRequestsTo('/api/integrator/order')[0]['payload'];
        $this->assertEquals(25, $payload['amount']);
        $this->assertSame('33333333-3333-4333-8333-333333333333', $payload['receiverId'], 'donation receiver, not the shop one');
        $this->assertStringEndsWith('/donation-success?donation_id=' . $d->id, $payload['successRedirectUri']);
        $this->assertStringEndsWith('/api/set_donation/callback', $payload['callbackUri']);
    }

    public function test_successful_callback_marks_paid(): void
    {
        $d = $this->donate();
        $this->keepz_callback($d, 'SUCCESS')->assertOk();
        $this->assertSame(Donation::STATUS_PAID, $d->fresh()->status);

        $this->getJson('/api/set_donation/status/' . $d->id)
            ->assertJsonPath('donation.is_paid', true)
            ->assertJsonPath('donation.status', 'paid');
    }

    public function test_status_poll_alone_completes_the_donation(): void
    {
        $d = $this->donate();
        $this->getJson('/api/set_donation/status/' . $d->id)->assertJsonPath('donation.status', 'pending');

        $this->keepzStatuses[$d->tbc_pay_id] = 'SUCCESS';
        $this->getJson('/api/set_donation/status/' . $d->id)->assertJsonPath('donation.is_paid', true);
    }

    public function test_failed_and_expired_donations(): void
    {
        $a = $this->donate();
        $this->keepz_callback($a, 'FAILED')->assertOk();
        $this->assertSame(Donation::STATUS_DECLINED, $a->fresh()->status);

        $b = $this->donate();
        $this->keepzStatuses[$b->tbc_pay_id] = 'EXPIRED';
        $this->getJson('/api/set_donation/status/' . $b->id)->assertJsonPath('donation.status', 'expired');
    }

    public function test_paid_donation_is_never_downgraded(): void
    {
        $d = $this->donate();
        $this->keepz_callback($d, 'SUCCESS');
        $this->keepz_callback($d, 'REFUNDED_BY_OPERATOR')->assertOk();
        $this->assertSame(Donation::STATUS_PAID, $d->fresh()->status);
        $this->assertSame('REFUNDED_BY_OPERATOR', $d->fresh()->tbc_pay_status, 'raw status still recorded');
    }

    public function test_forged_callback_does_not_mark_paid(): void
    {
        $d = $this->donate();
        // Keepz still says INITIAL; the body lies
        $this->postJson('/api/set_donation/callback', $this->keepzCallbackBody($d->tbc_pay_id, 'SUCCESS'))->assertOk();
        $this->assertSame(Donation::STATUS_PENDING, $d->fresh()->status);
    }

    public function test_keepz_error_marks_donation_failed(): void
    {
        $this->keepzCreateError = ['message' => 'Receiver not found', 'statusCode' => 6010, 'exceptionGroup' => 5];
        $res = $this->postJson('/api/set_donation/process', ['amount' => 10])->assertStatus(502);
        $this->assertSame(Donation::STATUS_FAILED, Donation::find($res->json('donation_id'))->status);
    }

    public function test_donation_can_use_keepz_while_shop_stays_on_tbc(): void
    {
        config(['services.payment.gateway' => 'tbc', 'services.payment.donation_gateway' => 'keepz']);

        $this->getJson('/api/payment/status')
            ->assertJsonPath('donation_gateway', 'keepz')
            ->assertJsonPath('donation_card_enabled', true)
            ->assertJsonPath('shop_gateway', 'tbc');

        $this->assertSame('keepz', $this->donate()->payment_gateway);
    }
}
