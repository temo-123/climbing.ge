<?php

namespace Tests\Feature\Orders;

use App\Models\Shop\Order;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/**
 * Shop dashboard → "All paid" (GET get_order/get_paid_dashboard/{period}, PaidRevenueService).
 * "Now" is frozen far in the future so the dev database's real rows fall outside the windows.
 */
class PaidDashboardTest extends OrderTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2031-03-20 15:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function seed_window(): void
    {
        // shop: one manual order 1 × 40 (confirmed on creation) today
        $res = $this->manual($this->admin(), [$this->manual_line($this->product(40, 10), 1)]);
        $res->assertCreated();
        DB::table('orders')->where('id', $res->json('order_id'))->update(['created_at' => '2031-03-19 10:00:00']);

        // tours: confirmed 500 EUR (commission 75) + one waiting
        DB::table('tour_reservations')->insert([
            ['name' => 'A', 'price_total' => 500, 'price_currency' => 'EUR', 'verificate' => 1, 'commission_amount' => 75, 'created_at' => '2031-03-18 09:00:00', 'updated_at' => now()],
            ['name' => 'B', 'price_total' => 300, 'price_currency' => 'EUR', 'verificate' => 0, 'commission_amount' => null, 'created_at' => '2031-03-18 09:00:00', 'updated_at' => now()],
        ]);
        // donations: paid 20, pending 5, failed 7 (ignored)
        foreach ([['paid', 20], ['pending', 5], ['failed', 7]] as [$st, $amt]) {
            DB::table('donations')->insert(['name' => 'D', 'amount' => $amt, 'currency' => 'GEL', 'status' => $st, 'created_at' => '2031-03-17 12:00:00', 'updated_at' => now()]);
        }
        // training: paid 9.99, trial 0 (not money), refunded 9.99 (not counted)
        $g = DB::table('training_category_groups')->insertGetId(['slug' => 'paid-dash-' . uniqid(), 'us_name' => 'Pro', 'tier' => 1, 'currency' => 'GEL', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['paid', 9.99, 'tbc'], ['paid', 0, 'trial'], ['refunded', 9.99, 'tbc']] as [$st, $amt, $prov]) {
            DB::table('user_training_payments')->insert(['category_group_id' => $g, 'period' => $prov === 'trial' ? 'trial' : 'month', 'amount' => $amt, 'currency' => 'GEL',
                'status' => $st, 'provider' => $prov, 'starts_at' => '2031-03-16 00:00:00', 'expires_at' => '2031-04-16 00:00:00', 'paid_at' => '2031-03-16 08:00:00',
                'created_at' => '2031-03-16 08:00:00', 'updated_at' => now()]);
        }
        // rentals: paid 84, active unpaid 30 (pending), cancelled 50 (ignored)
        foreach ([['active', 84, '2031-03-15 10:00:00'], ['active', 30, null], ['cancelled', 50, '2031-03-15 10:00:00']] as [$st, $total, $paid]) {
            DB::table('rentals')->insert(['name' => 'R', 'surname' => 'T', 'phone' => '555000000', 'due_at' => '2031-03-16 10:00:00', 'start_at' => '2031-03-15 10:00:00', 'days' => 1, 'status' => $st, 'subtotal' => $total, 'total' => $total,
                'paid_at' => $paid, 'created_at' => '2031-03-15 10:00:00', 'updated_at' => now()]);
        }
        // previous window (the 7 days before): one paid donation 10
        DB::table('donations')->insert(['name' => 'P', 'amount' => 10, 'currency' => 'GEL', 'status' => 'paid', 'created_at' => '2031-03-10 12:00:00', 'updated_at' => now()]);
    }

    public function test_every_paid_source_is_counted_by_its_own_rule(): void
    {
        $this->seed_window();
        Sanctum::actingAs($this->admin());

        $res = $this->getJson('/api/get_order/get_paid_dashboard/7days')->assertOk();
        $by = collect($res->json('sources'))->keyBy('source');

        $this->assertSame(['shop', 'tours', 'donations', 'training', 'rentals'], $by->keys()->all());
        $this->assertSame([1, 40], [$by['shop']['count'], $by['shop']['money']['GEL']]);
        $this->assertSame([1, 1, 500], [$by['tours']['count'], $by['tours']['pending'], $by['tours']['money']['EUR']]);
        $this->assertEquals(75, $by['tours']['extra']['commission']['EUR']);
        $this->assertSame([1, 1, 20], [$by['donations']['count'], $by['donations']['pending'], $by['donations']['money']['GEL']]);
        $this->assertSame(1, $by['training']['count'], 'trial and refunded rows are not paid money');
        $this->assertEquals(9.99, $by['training']['money']['GEL']);
        $this->assertSame([1, 1, 84], [$by['rentals']['count'], $by['rentals']['pending'], $by['rentals']['money']['GEL']]);

        // money per currency, never mixed
        $this->assertEquals(['GEL' => 153.99, 'EUR' => 500], $res->json('totals'));
        $this->assertSame(5, $res->json('count'));
        $this->assertSame(['count' => 1, 'money' => ['GEL' => 10]], $by['donations']['previous']);

        // buckets hold paid items per source, zero-filled
        $buckets = collect($res->json('buckets'))->keyBy('key');
        $this->assertCount(7, $buckets);
        $this->assertSame(1, $buckets['2031-03-18']['tours']);
        $this->assertSame(0, $buckets['2031-03-20']['shop']);
    }

    public function test_a_viewer_only_sees_sources_they_may_see(): void
    {
        $this->seed_window();
        $staff = $this->user();
        $perm = DB::table('permissions')->where('subject', 'donation')->where('action', 'show')->value('id');
        $this->assertNotNull($perm);
        DB::table('user_permissions')->insert(['user_id' => $staff->id, 'permission_id' => $perm, 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($staff->fresh());

        $res = $this->getJson('/api/get_order/get_paid_dashboard/7days')->assertOk();
        $this->assertSame(['donations'], collect($res->json('sources'))->pluck('source')->all());

        Sanctum::actingAs($this->user());
        $this->getJson('/api/get_order/get_paid_dashboard/7days')->assertStatus(403);
        Sanctum::actingAs($this->admin());
        $this->getJson('/api/get_order/get_paid_dashboard/bogus')->assertStatus(400);
    }

    public function test_all_data_overview_counts_current_state_per_area(): void
    {
        Sanctum::actingAs($this->admin());
        $before = $this->getJson('/api/get_order/get_shop_overview')->assertOk()->json();
        $this->assertSame(['orders', 'tours', 'rentals', 'workouts'], array_keys($before));

        // overdue unpaid rental with 3 pieces, an upcoming confirmed trip for 4, a waiting one
        $rid = DB::table('rentals')->insertGetId(['name' => 'R', 'surname' => 'T', 'phone' => '1', 'start_at' => '2031-03-10 10:00:00', 'days' => 2,
            'due_at' => '2031-03-12 10:00:00', 'status' => 'active', 'subtotal' => 30, 'total' => 30, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('rental_items')->insert(['rental_id' => $rid, 'gear_name' => 'Rope', 'quantity' => 3, 'unit_price' => 10, 'line_total' => 30, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('tour_reservations')->insert([
            ['name' => 'A', 'check_in' => '2031-04-01', 'days' => 2, 'persons' => 4, 'verificate' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'B', 'check_in' => '2031-04-01', 'days' => 1, 'persons' => 1, 'verificate' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
        // a free and a paid workout
        $g = DB::table('training_category_groups')->insertGetId(['slug' => 'ov-' . uniqid(), 'us_name' => 'Pro', 'tier' => 1, 'currency' => 'GEL', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('trainings')->insert(['slug' => 'ov-' . uniqid(), 'name' => 'Paid', 'type' => 'strength', 'difficulty' => 'easy', 'category_group_id' => $g, 'created_at' => now(), 'updated_at' => now()]);

        $after = $this->getJson('/api/get_order/get_shop_overview')->assertOk()->json();
        $this->assertSame(1, $after['rentals']['out'] - $before['rentals']['out']);
        $this->assertSame(1, $after['rentals']['overdue'] - $before['rentals']['overdue']);
        $this->assertSame(1, $after['rentals']['unpaid'] - $before['rentals']['unpaid']);
        $this->assertSame(3, $after['rentals']['pieces'] - $before['rentals']['pieces']);
        $this->assertSame(1, $after['tours']['upcoming'] - $before['tours']['upcoming']);
        $this->assertSame(4, $after['tours']['persons_upcoming'] - $before['tours']['persons_upcoming']);
        $this->assertSame(1, $after['tours']['waiting'] - $before['tours']['waiting']);
        $this->assertSame(1, $after['workouts']['workouts_paid'] - $before['workouts']['workouts_paid']);

        // only the areas the viewer may see
        $staff = $this->user();
        DB::table('user_permissions')->insert(['user_id' => $staff->id, 'permission_id' => DB::table('permissions')->where('subject', 'gear_rental')->where('action', 'show')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($staff->fresh());
        $this->assertSame(['rentals'], array_keys($this->getJson('/api/get_order/get_shop_overview')->assertOk()->json()));
        Sanctum::actingAs($this->user());
        $this->getJson('/api/get_order/get_shop_overview')->assertStatus(403);
    }

    public function test_admin_home_cards_include_tours_and_workout_payments(): void
    {
        Sanctum::actingAs($this->admin());
        $before = $this->getJson('/api/get_dashboard/get_admin_overview')->assertOk()->json('blocks');
        $this->assertArrayHasKey('training', $before);
        foreach (['tour_to_complete', 'tour_fees_unpaid'] as $k) $this->assertArrayHasKey($k, $before['tours']);

        $g = DB::table('training_category_groups')->insertGetId(['slug' => 'home-' . uniqid(), 'us_name' => 'Pro', 'tier' => 1, 'currency' => 'GEL', 'created_at' => now(), 'updated_at' => now()]);
        $row = fn (array $a) => DB::table('user_training_payments')->insert($a + ['category_group_id' => $g, 'period' => 'month', 'currency' => 'GEL', 'provider' => 'tbc',
            'auto_renew' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $row(['amount' => 12.5, 'status' => 'paid', 'paid_at' => now()->subDay(), 'starts_at' => now()->subDay(), 'expires_at' => now()->addDays(3)]);   // paid this week, ends soon
        $row(['amount' => 0, 'status' => 'paid', 'period' => 'trial', 'provider' => 'trial', 'paid_at' => now(), 'starts_at' => now(), 'expires_at' => now()->addDays(7)]); // trial: not money
        $row(['amount' => 9.99, 'status' => 'pending']);
        // a confirmed trip that ended and was never marked completed
        DB::table('tour_reservations')->insert(['name' => 'Z', 'check_in' => '2031-03-01', 'days' => 2, 'persons' => 2, 'verificate' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $after = $this->getJson('/api/get_dashboard/get_admin_overview')->assertOk()->json();
        $d = fn ($k) => $after['blocks']['training'][$k] - $before['training'][$k];
        $this->assertSame(1, $d('training_paid_week'));
        $this->assertEqualsWithDelta(12.5, $d('training_revenue_week'), 0.001);
        $this->assertSame(1, $d('training_ending_soon'));
        $this->assertSame(1, $d('training_pending'));
        $this->assertSame(1, $after['blocks']['tours']['tour_to_complete'] - $before['tours']['tour_to_complete']);
        $this->assertCount(30, $after['series']['training_payments']);

        // gear rentals card: same numbers as the Gear rental page
        $summary = \App\Services\GearRentalService::summary();
        $this->assertSame($summary['overdue'], $after['blocks']['rentals']['rental_overdue']);
        $this->assertSame($summary['active'], $after['blocks']['rentals']['rental_out']);
        $this->assertSame($summary['pieces_out'], $after['blocks']['rentals']['rental_pieces_out']);
        $this->assertCount(30, $after['series']['rentals']);

        Sanctum::actingAs($this->user());
        $plain = $this->getJson('/api/get_dashboard/get_admin_overview')->json('blocks');
        $this->assertArrayNotHasKey('training', $plain);
        $this->assertArrayNotHasKey('rentals', $plain);
    }

    public function test_admin_overview_returns_only_the_requested_cards(): void
    {
        Sanctum::actingAs($this->admin());
        $r = $this->getJson('/api/get_dashboard/get_admin_overview?blocks=rentals')->assertOk()->json();
        $this->assertSame(['rentals'], array_keys($r['blocks']));
        $this->assertArrayHasKey('rental_pieces_total', $r['blocks']['rentals']);
        $this->assertSame(['rentals'], array_keys($r['series']));
        $two = $this->getJson('/api/get_dashboard/get_admin_overview?blocks=shop,training')->json('blocks');
        $this->assertEqualsCanonicalizing(['shop', 'training'], array_keys($two));
    }
}
