<?php

namespace Tests\Feature\Payments;

use App\Models\Guide\Donation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Donations through TBC (the default gateway), TBC faked at the HTTP layer. */
class TbcDonationPaymentTest extends TestCase
{
    use DatabaseTransactions;

    private string $tbc_status = 'Created';
    private array $created = [];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.tbc_pay.base_url'               => 'https://tbc.test/v1/tpay',
            'services.tbc_pay.donation.client_id'     => 'id',
            'services.tbc_pay.donation.client_secret' => 'secret',
            'services.tbc_pay.donation.api_key'       => 'key',
        ]);
        Cache::forget('tbc_pay_token_donation');

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_ends_with($url, '/access-token')) return Http::response(['access_token' => 'tok']);
            if (str_ends_with($url, '/payments') && $request->method() === 'POST') {
                $this->created[] = $request->data();
                return Http::response(['payId' => 'PAY-' . uniqid(), 'status' => 'Created', 'links' => [['method' => 'REDIRECT', 'uri' => 'https://tbc.test/pay']]]);
            }
            if (str_contains($url, '/payments/')) return Http::response(['status' => $this->tbc_status]);
            return Http::response([], 404);
        });
    }

    public function test_tbc_donation_flow(): void
    {
        $res = $this->postJson('/api/set_donation/process', ['amount' => 15])->assertOk()
            ->assertJsonPath('checkout_url', 'https://tbc.test/pay');
        $d = Donation::find($res->json('donation_id'));

        $this->assertSame('tbc', $d->payment_gateway);
        $this->assertSame('donation_' . $d->id, $this->created[0]['merchantPaymentId']);
        $this->assertEquals(15, $this->created[0]['amount']['total']);

        $this->tbc_status = 'Succeeded';
        $this->postJson('/api/set_donation/callback', ['PaymentId' => $d->tbc_pay_id])->assertOk();
        $this->assertSame(Donation::STATUS_PAID, $d->fresh()->status);
    }

    public function test_payment_page_follows_the_donor_language(): void
    {
        $this->postJson('/api/set_donation/process', ['amount' => 5, 'lang' => 'ka'])->assertOk();
        $this->postJson('/api/set_donation/process', ['amount' => 5, 'lang' => 'en'])->assertOk();
        $this->postJson('/api/set_donation/process', ['amount' => 5])->assertOk();   // no lang → app locale (en)

        $this->assertSame(['KA', 'EN', 'EN'], array_column($this->created, 'language'));
    }

    public function test_tbc_expired_donation_via_status_poll(): void
    {
        $d = Donation::find($this->postJson('/api/set_donation/process', ['amount' => 15])->json('donation_id'));

        $this->tbc_status = 'Expired';
        $this->getJson('/api/set_donation/status/' . $d->id)->assertJsonPath('donation.status', 'expired');
    }

    public function test_status_endpoint_reports_tbc(): void
    {
        $this->getJson('/api/payment/status')
            ->assertJsonPath('donation_card_enabled', true)
            ->assertJsonPath('donation_gateway', 'tbc')
            ->assertJsonPath('donation_gateway_label', 'TBC');
    }

    public function test_money_sent_back_marks_the_donation_refunded(): void
    {
        $d = Donation::find($this->postJson('/api/set_donation/process', ['amount' => 15])->json('donation_id'));
        foreach (['Succeeded' => 'paid', 'PartialReturned' => 'paid', 'Returned' => 'refunded', 'Succeeded ' => 'refunded'] as $tbc => $status) {
            $this->tbc_status = trim($tbc);
            $this->postJson('/api/set_donation/callback', ['PaymentId' => $d->tbc_pay_id])->assertOk();
            $this->assertSame($status, $d->fresh()->status, $tbc);
        }
    }
}
