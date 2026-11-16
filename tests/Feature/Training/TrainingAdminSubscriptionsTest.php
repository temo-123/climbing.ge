<?php

namespace Tests\Feature\Training;

use App\Models\Training\UserTrainingPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Admin CMS: price categories CRUD + payments list / manual grant / refund (contract "Admin CMS"). */
class TrainingAdminSubscriptionsTest extends TestCase
{
    use DatabaseTransactions;
    use TrainingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeAt();
        $this->isolateTrainingLibrary();
    }

    private function admin(): User
    {
        $u = $this->trainingUser(['name' => 'Admin']);
        DB::table('user_role')->insert(['user_id' => $u->id, 'role_id' => DB::table('roles')->where('slug', 'admin')->value('id'), 'created_at' => now(), 'updated_at' => now()]);
        return $u->fresh();
    }

    private function body(array $over = []): array
    {
        return $over + [
            'slug' => 'gold-' . uniqid(), 'us_name' => 'Gold', 'ka_name' => 'ოქრო', 'tier' => 3, 'includes_lower_tiers' => true,
            'us_features' => ['All', '', ' Campus '], 'ka_features' => [], 'currency' => 'gel',
            'price_month' => 12.5, 'price_quarter' => null, 'price_year' => '', 'price_lifetime' => 300,
            'store_product_ids' => ['month' => 'gold_monthly', 'year' => '', 'bogus' => 'x'],
            'trial_days' => 5, 'sort_order' => 3, 'is_published' => true, 'color' => '#D99A12', 'icon' => 'crown',
        ];
    }

    public function test_category_crud(): void
    {
        Sanctum::actingAs($this->admin());

        $id = $this->postJson('/api/set_training_category/create_category_group', $this->body())->assertStatus(201)->json('id');
        $g = DB::table('training_category_groups')->find($id);
        $this->assertSame(['All', 'Campus'], json_decode($g->us_features, true), 'blank lines dropped, trimmed');
        $this->assertSame(['month' => 'gold_monthly'], json_decode($g->store_product_ids, true), 'only known periods, empty dropped');
        $this->assertNull($g->price_year);
        $this->assertSame('GEL', $g->currency);

        $this->postJson('/api/set_training_category/create_category_group', $this->body(['slug' => $g->slug]))->assertStatus(422)->assertJsonValidationErrors('slug');
        $this->postJson('/api/set_training_category/create_category_group', $this->body(['color' => 'red', 'price_month' => -1]))->assertStatus(422)->assertJsonValidationErrors(['color', 'price_month']);

        $this->postJson("/api/set_training_category/update_category_group/{$id}", $this->body(['slug' => $g->slug, 'us_name' => 'Gold+', 'is_published' => false]))->assertOk()
            ->assertJsonPath('us_name', 'Gold+')->assertJsonPath('is_published', false);

        $list = collect($this->getJson('/api/set_training_category/get_all_category_groups')->assertOk()->json())->keyBy('id');
        $this->assertSame(0, $list[$id]['trainings_count']);

        // in use → refused (deleting must never free paid trainings)
        $this->training('strength', ['category_group_id' => $id]);
        $this->deleteJson("/api/set_training_category/del_category_group/{$id}")->assertStatus(422)->assertJsonPath('error', 'trainings_in_use');
        DB::table('trainings')->where('category_group_id', $id)->update(['category_group_id' => null]);
        $this->deleteJson("/api/set_training_category/del_category_group/{$id}")->assertOk();
    }

    public function test_category_with_payments_cannot_be_deleted(): void
    {
        $g = $this->group('pro', 1);
        $this->grant($this->trainingUser(), $g);
        Sanctum::actingAs($this->admin());
        $this->deleteJson("/api/set_training_category/del_category_group/{$g}")->assertStatus(422)->assertJsonPath('error', 'payments_exist');
    }

    public function test_non_admin_is_refused(): void
    {
        Sanctum::actingAs($this->trainingUser());
        $this->getJson('/api/set_training_category/get_all_category_groups')->assertStatus(403);
        $this->getJson('/api/set_training_payment/get_all_payments')->assertStatus(403);
        $this->postJson('/api/set_training_payment/grant', [])->assertStatus(403);
    }

    public function test_manual_grant_by_email_stacks_and_refund_ends_access(): void
    {
        $pro = $this->group('pro', 1);
        $u = $this->trainingUser();
        $this->grant($u, $pro, ['expires_at' => now()->addDays(10)]);
        Sanctum::actingAs($this->admin());

        $this->postJson('/api/set_training_payment/grant', ['user' => 'nobody@example.test', 'category_group_id' => $pro, 'period' => 'month'])
            ->assertStatus(422)->assertJsonValidationErrors('user');

        $id = $this->postJson('/api/set_training_payment/grant', ['user' => $u->email, 'category_group_id' => $pro, 'period' => 'month', 'note' => 'coach'])
            ->assertStatus(201)->json('id');
        $p = UserTrainingPayment::find($id);
        $this->assertSame(['manual', 'paid', 0.0], [$p->provider, $p->status, $p->amount]);
        $this->assertSame(now()->addDays(10)->toDateTimeString(), $p->starts_at->toDateTimeString(), 'starts after the current access');
        $this->assertSame(now()->addDays(10)->addMonthNoOverflow()->toDateTimeString(), $p->expires_at->toDateTimeString());

        // by user id with a custom end date
        $id2 = $this->postJson('/api/set_training_payment/grant', ['user' => (string) $u->id, 'category_group_id' => $pro, 'period' => 'year', 'expires_at' => now()->addMonths(20)->toDateString()])
            ->assertStatus(201)->json('id');
        $this->assertSame(now()->addMonths(20)->endOfDay()->toDateTimeString(), UserTrainingPayment::find($id2)->expires_at->toDateTimeString());

        $rows = collect($this->getJson('/api/set_training_payment/get_all_payments')->assertOk()->json())->keyBy('id');
        $this->assertSame('coach', $rows[$id]['note']);
        $this->assertStringContainsString($u->email, $rows[$id]['user_label']);

        // refund everything → no access left
        foreach (UserTrainingPayment::where('user_id', $u->id)->pluck('id') as $pid) {
            $this->postJson("/api/set_training_payment/set_status/{$pid}", ['status' => 'refunded'])->assertOk()->assertJsonPath('status', 'refunded');
        }
        $this->postJson("/api/set_training_payment/set_status/{$id}", ['status' => 'paid'])->assertStatus(422);
        Sanctum::actingAs($u);
        $this->getJson('/api/user_training/entitlements')->assertJsonPath('accessibleCategoryGroups', []);
    }
}
