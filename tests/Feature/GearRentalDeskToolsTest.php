<?php

namespace Tests\Feature;

use App\Models\Shop\Rental\Rental;
use App\Models\User;
use App\Notifications\rental\RentalReceiptNotification;
use App\Notifications\rental\RentalReminderNotification;
use App\Services\GearRentalService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Gear rental desk tools (docs/FUNCTIONS_DOCS/shop/gear_rental.md): date-based
 * availability, partial return / lost / late fee, receipt + reminder mails, ID photo
 * clean-up, gear life + checks, stats, rent again, the user's own rentals.
 */
class GearRentalDeskToolsTest extends TestCase
{
    use DatabaseTransactions;

    private const H = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function user(array $attrs = []): User
    {
        $id = DB::table('users')->insertGetId(array_merge([
            'name' => 'Rent', 'surname' => 'T' . Str::random(4),
            'email' => 'rent-desk-' . Str::random(10) . '@example.test',
            'password' => bcrypt('secret'), 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ], $attrs));
        return User::find($id);
    }

    private function admin(): User
    {
        $u = $this->user();
        DB::table('user_role')->insert(['user_id' => $u->id, 'role_id' => DB::table('roles')->where('slug', 'admin')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($u);
        return $u;
    }

    private function warehouse(): int
    {
        return $this->postJson('api/set_gear_rental/add_warehouse', ['name' => 'WH ' . Str::random(5)], self::H)->assertCreated()->json('id');
    }

    private function gear(int $wh, int $qty = 1, array $extra = []): array
    {
        return $this->postJson('api/set_gear_rental/add_gear', array_merge([
            'us_name' => 'Axe ' . Str::random(4), 'ka_name' => 'ცული', 'deposit' => 50,
            'prices' => [['days' => 1, 'price' => 20], ['days' => 2, 'price' => 35]],
            'stock' => [['warehouse_id' => $wh, 'quantity' => $qty]],
        ], $extra), self::H)->assertCreated()->json();
    }

    private function rent(int $wh, array $items, array $data = [])
    {
        return $this->post('api/set_gear_rental/add_rental', ['data' => json_encode(array_merge([
            'rental_warehouse_id' => $wh, 'name' => 'Nino', 'surname' => 'Beridze', 'phone' => '555123456',
            'start_at' => now()->format('Y-m-d H:i:s'), 'days' => 2, 'items' => $items,
        ], $data))], self::H);
    }

    public function test_availability_is_date_based(): void
    {
        $this->admin();
        $wh = $this->warehouse();
        $g = $this->gear($wh, 1);

        // next week: holds the only piece then, not today
        $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 1]], ['start_at' => now()->addDays(7)->format('Y-m-d H:i:s'), 'days' => 2])->assertCreated();
        $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 1]], ['days' => 2])->assertCreated();   // today + 2 days: free
        // overlapping next week's rental → refused
        $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 1]], ['start_at' => now()->addDays(8)->format('Y-m-d H:i:s'), 'days' => 1])
            ->assertStatus(422)->assertJsonValidationErrors('items.0.quantity');

        $row = collect($this->getJson('api/set_gear_rental/gear', self::H)->json())->firstWhere('id', $g['id']);
        $this->assertSame(1, $row['rented'], 'out now');
        $this->assertSame(1, $row['booked_ahead'], 'next week');
        $this->assertCount(1, $row['upcoming']);

        // two rentals that don't overlap each other share one piece in a long window
        $peak = GearRentalService::rented_map($wh, null, now(), now()->addDays(30));
        $this->assertSame(1, $peak[$g['id']]);
    }

    public function test_partial_return_lost_piece_and_late_fee(): void
    {
        $this->admin();
        $wh = $this->warehouse();
        $g = $this->gear($wh, 3);
        $id = $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 3]], ['start_at' => now()->subDays(4)->format('Y-m-d H:i:s'), 'days' => 2, 'deposit' => 150])
            ->assertCreated()->json('id');

        $r = $this->getJson('api/set_gear_rental/rental/' . $id, self::H)->assertOk()->json();
        $this->assertSame(2, $r['late_days']);
        // 3 pieces × (price_for 4 days = 35 + 2×20 = 75 − 35) = 120
        $this->assertEquals(120, $r['late_fee_suggested']);
        $item = $r['items'][0]['id'];

        // 1 back now → still active
        $this->postJson('api/set_gear_rental/return_rental/' . $id, ['items' => [['id' => $item, 'returned' => 1]]], self::H)
            ->assertOk()->assertJsonPath('status', 'active')->assertJsonPath('pieces_out', 2)->assertJsonPath('is_partly_back', true);
        $this->assertSame(2, GearRentalService::out_now_map($wh)[$g['id']]);

        // 1 back + 1 lost, late fee + damage from the deposit → returned, stock 3 → 2
        $this->postJson('api/set_gear_rental/return_rental/' . $id, [
            'items' => [['id' => $item, 'returned' => 1, 'lost' => 1, 'damage_note' => 'Lost on the route']],
            'late_fee' => 120, 'damage_charge' => 80, 'deposit_kept' => 150, 'paid' => true,
        ], self::H)->assertOk()->assertJsonPath('status', 'returned');

        $rental = Rental::find($id);
        $this->assertEquals(120, $rental->late_fee);
        $this->assertEquals(105 + 120 + 80, $rental->grand_total, '3 × 35 rental + late fee + damage');
        $this->assertEquals(150, $rental->deposit_kept);
        $this->assertNotNull($rental->paid_at);
        $this->assertSame(2, (int) DB::table('rental_warehouse_gear')->where('rental_warehouse_id', $wh)->where('rental_gear_id', $g['id'])->value('quantity'));
        $this->assertSame('Lost on the route', $rental->items()->first()->damage_note);

        // a closed rental can't be returned again; the plain full return still works
        $this->postJson('api/set_gear_rental/return_rental/' . $id, [], self::H)->assertStatus(422);
        $id2 = $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 1]])->assertCreated()->json('id');
        $this->postJson('api/set_gear_rental/return_rental/' . $id2, [], self::H)->assertOk()->assertJsonPath('status', 'returned');
    }

    public function test_editing_keeps_returned_pieces(): void
    {
        $this->admin();
        $wh = $this->warehouse();
        $g = $this->gear($wh, 3);
        $id = $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 3]])->assertCreated()->json('id');
        $item = Rental::find($id)->items()->first()->id;
        $this->postJson('api/set_gear_rental/return_rental/' . $id, ['items' => [['id' => $item, 'returned' => 2]]], self::H)->assertOk();

        $edit = fn ($q) => $this->post('api/set_gear_rental/edit_rental/' . $id, ['data' => json_encode([
            'rental_warehouse_id' => $wh, 'name' => 'Nino', 'surname' => 'Beridze', 'phone' => '555',
            'start_at' => now()->format('Y-m-d H:i:s'), 'days' => 3, 'items' => [['gear_id' => $g['id'], 'quantity' => $q]],
        ])], self::H);
        $edit(1)->assertStatus(422)->assertJsonValidationErrors('items.0.quantity');
        $edit(3)->assertOk();
        $this->assertSame(2, Rental::find($id)->items()->first()->returned_quantity);
    }

    public function test_receipt_and_reminder_mails_and_id_card_clean_up(): void
    {
        $this->admin();
        $wh = $this->warehouse();
        $g = $this->gear($wh, 5);
        $id = $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 1]], ['email' => 'renter@example.test', 'lang' => 'ka', 'days' => 3])->assertCreated()->json('id');

        // receipt renders in Georgian with the terms
        $html = (string) (new RentalReceiptNotification($id, 'ka'))->toMail(null)->render();
        $this->assertStringContainsString('ქირაობა', $html);
        $this->assertStringContainsString('ცული', $html, 'Georgian gear name');
        $this->assertStringContainsString('დეპოზიტ', $html);
        $en = (string) (new RentalReceiptNotification($id, 'us'))->toMail(null)->render();
        $this->assertStringContainsString('Bring the gear back to the shop by the due date.', $en);

        Notification::fake();
        $this->postJson('api/set_gear_rental/send_receipt/' . $id, [], self::H)->assertOk();
        Notification::assertSentOnDemand(RentalReceiptNotification::class);

        // due within 24 h → one reminder; overdue → one overdue mail
        Rental::whereKey($id)->update(['due_at' => now()->addHours(10), 'start_at' => now()->subDays(2)]);
        $over = $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 1]], ['email' => 'late@example.test', 'start_at' => now()->subDays(5)->format('Y-m-d H:i:s'), 'days' => 2])->json('id');
        $this->artisan('app:gear-rental-tasks')->assertSuccessful();
        $this->artisan('app:gear-rental-tasks')->assertSuccessful();
        Notification::assertSentOnDemandTimes(RentalReminderNotification::class, 2);
        $this->assertNotNull(Rental::find($id)->reminder_sent_at);
        $this->assertNotNull(Rental::find($over)->overdue_mail_sent_at);
        $late = (string) (new RentalReminderNotification($over, 'overdue'))->toMail(null)->render();
        $this->assertStringContainsString('ქირის ვადა გავიდა', $late);

        // ID photo of a rental closed > keep days ago is deleted
        Storage::disk('local')->put('rental_id_cards/x.jpg', 'img');
        Rental::whereKey($over)->update(['status' => 'returned', 'returned_at' => now()->subDays(40), 'id_card_image' => 'rental_id_cards/x.jpg']);
        $this->artisan('app:gear-rental-tasks')->assertSuccessful();
        Storage::disk('local')->assertMissing('rental_id_cards/x.jpg');
        $this->assertNotNull(Rental::find($over)->id_card_deleted_at);
    }

    public function test_gear_life_inspections_and_stats(): void
    {
        $this->admin();
        $wh = $this->warehouse();
        $g = $this->gear($wh, 4, ['purchased_at' => now()->subYears(5)->subDays(1)->toDateString(), 'lifespan_years' => 5, 'inspect_every_days' => 30]);
        $row = collect($this->getJson('api/set_gear_rental/gear', self::H)->json())->firstWhere('id', $g['id']);
        $this->assertTrue($row['retire_due']);
        $this->assertTrue($row['inspection_due']);
        $this->assertGreaterThanOrEqual(1, $this->getJson('api/set_gear_rental/summary', self::H)->json('gear_attention'));

        $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 3]])->assertCreated();
        // only 1 on the shelf → can't retire 2
        $this->postJson('api/set_gear_rental/add_inspection/' . $g['id'], ['result' => 'retired', 'pieces' => 2, 'rental_warehouse_id' => $wh], self::H)
            ->assertStatus(422)->assertJsonValidationErrors('pieces');
        $this->postJson('api/set_gear_rental/add_inspection/' . $g['id'], ['result' => 'retired', 'pieces' => 1, 'rental_warehouse_id' => $wh, 'note' => 'Worn sling'], self::H)->assertCreated();
        $this->assertSame(3, (int) DB::table('rental_warehouse_gear')->where('rental_gear_id', $g['id'])->value('quantity'));
        $row = collect($this->getJson('api/set_gear_rental/gear', self::H)->json())->firstWhere('id', $g['id']);
        $this->assertFalse($row['inspection_due'], 'just checked');
        $this->assertCount(1, $this->getJson('api/set_gear_rental/inspections/' . $g['id'], self::H)->json());

        $stats = collect($this->getJson('api/set_gear_rental/gear_stats?days=30', self::H)->assertOk()->json('gear'))->firstWhere('gear_id', $g['id']);
        $this->assertSame(1, $stats['rentals']);
        $this->assertEquals(105, $stats['revenue'], '3 × 35');
    }

    public function test_rent_again_search_and_my_rentals(): void
    {
        $this->admin();
        $wh = $this->warehouse();
        $g = $this->gear($wh, 5);
        $customer = $this->user();
        $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 2]], ['id_number' => '01001012345', 'email' => $customer->email, 'notes' => 'internal'])->assertCreated();
        $this->rent($wh, [['gear_id' => $g['id'], 'quantity' => 1]], ['id_number' => '01001012345'])->assertCreated();

        $found = $this->getJson('api/set_gear_rental/search_renters?q=0100101', self::H)->assertOk()->json();
        $this->assertCount(1, $found, 'one person');
        $this->assertSame(2, $found[0]['rentals']);
        $this->assertNotEmpty($found[0]['last_items']);

        // the customer sees only their own rental, without staff data
        Sanctum::actingAs($customer);
        $mine = $this->getJson('api/get_gear_rental/my_rentals', self::H)->assertOk()->json('rentals');
        $this->assertCount(1, $mine);
        $this->assertArrayNotHasKey('id_number', $mine[0]);
        $this->assertArrayNotHasKey('notes', $mine[0]);
        $this->assertSame(2, $mine[0]['items'][0]['quantity']);
        // and no admin rental endpoints
        $this->getJson('api/set_gear_rental/search_renters?q=0100', self::H)->assertForbidden();
    }
}
