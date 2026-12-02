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
        $tid = DB::table('trainings')->where('category_group_id', $id)->value('id');
        \App\Services\Training\TrainingAccessService::apply('training', [$tid], 'set', []);
        $this->deleteJson("/api/set_training_category/del_category_group/{$id}")->assertOk();
    }

    public function test_category_with_payments_cannot_be_deleted(): void
    {
        $g = $this->group('pro', 1);
        $this->grant($this->trainingUser(), $g);
        Sanctum::actingAs($this->admin());
        $this->deleteJson("/api/set_training_category/del_category_group/{$g}")->assertStatus(422)->assertJsonPath('error', 'payments_exist');
    }

    public function test_all_trainings_tab_moves_trainings_between_free_and_paid(): void
    {
        $pro = $this->group('pro', 1);
        $a = DB::table('trainings')->where('slug', $this->training('strength'))->value('id');
        $b = DB::table('trainings')->where('slug', $this->training('campus', ['category_group_id' => $pro]))->value('id');
        Sanctum::actingAs($this->admin());

        $rows = collect($this->getJson('/api/set_training_category/get_trainings_access')->assertOk()->json())->keyBy('id');
        $this->assertNull($rows[$a]['category_group_id']);
        $this->assertSame($pro, $rows[$b]['category_group_id']);

        $this->postJson('/api/set_training_category/set_trainings_access', ['ids' => [$a], 'category_group_id' => $pro])->assertOk()->assertJsonPath('count', 1);
        $this->postJson('/api/set_training_category/set_trainings_access', ['ids' => [$b], 'category_group_id' => null])->assertOk();
        $this->assertSame($pro, DB::table('trainings')->where('id', $a)->value('category_group_id'));
        $this->assertNull(DB::table('trainings')->where('id', $b)->value('category_group_id'));

        $this->postJson('/api/set_training_category/set_trainings_access', ['ids' => [$a], 'category_group_id' => 999999])->assertStatus(422);

        Sanctum::actingAs($this->trainingUser());
        $this->postJson('/api/set_training_category/set_trainings_access', ['ids' => [$a], 'category_group_id' => null])->assertStatus(403);
        $this->assertSame($pro, DB::table('trainings')->where('id', $a)->value('category_group_id'));
    }

    public function test_all_plans_tab_and_plan_form_set_the_paid_category(): void
    {
        $pro = $this->group('pro', 1);
        Sanctum::actingAs($this->admin());

        $id = $this->postJson('/api/set_training_plan/create_plan', ['name' => 'Paid ' . uniqid(), 'level' => 'beginner', 'days_per_week' => 2, 'category_group_id' => $pro])
            ->assertSuccessful()->json('id');
        $this->assertSame($pro, DB::table('training_plans')->where('id', $id)->value('category_group_id'));

        $rows = collect($this->getJson('/api/set_training_category/get_plans_access')->assertOk()->json())->keyBy('id');
        $this->assertSame($pro, $rows[$id]['category_group_id']);
        $list = collect($this->getJson('/api/set_training_category/get_all_category_groups')->json())->keyBy('id');
        $this->assertSame(1, $list[$pro]['plans_count']);

        // in use by a plan → category can't be deleted
        $this->deleteJson("/api/set_training_category/del_category_group/{$pro}")->assertStatus(422)->assertJsonPath('error', 'plans_in_use');

        $this->postJson('/api/set_training_category/set_plans_access', ['ids' => [$id], 'category_group_id' => null])->assertOk()->assertJsonPath('count', 1);
        $this->assertNull(DB::table('training_plans')->where('id', $id)->value('category_group_id'));

        // editing without the field keeps it; with null makes it free
        $this->postJson('/api/set_training_category/set_plans_access', ['ids' => [$id], 'category_group_id' => $pro])->assertOk();
        $this->postJson("/api/set_training_plan/update_plan/{$id}", ['name' => 'Renamed', 'level' => 'beginner', 'days_per_week' => 2])->assertOk();
        $this->assertSame($pro, DB::table('training_plans')->where('id', $id)->value('category_group_id'));

        Sanctum::actingAs($this->trainingUser());
        $this->postJson('/api/set_training_category/set_plans_access', ['ids' => [$id], 'category_group_id' => null])->assertStatus(403);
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

    // A workout / plan in several paid categories (Pro AND Gold): either one opens it.
    public function test_workout_and_plan_in_several_paid_categories(): void
    {
        $pro  = $this->group('pro', 1, ['includes_lower_tiers' => 0]);
        $gold = $this->group('gold', 2, ['includes_lower_tiers' => 0]);
        $slug = $this->training('fingerboard', [], [['hang', 10]]);
        $tid  = DB::table('trainings')->where('slug', $slug)->value('id');
        $plan = $this->paidPlan([]);

        Sanctum::actingAs($this->admin());
        $url = '/api/set_training_category/set_trainings_access';
        $this->postJson($url, ['ids' => [$tid], 'mode' => 'add', 'category_group_ids' => [$gold]])->assertOk();
        $this->postJson($url, ['ids' => [$tid], 'mode' => 'add', 'category_group_ids' => [$pro]])->assertOk()
            ->assertJsonPath('groups.' . $tid, [$pro, $gold]);
        // the old column mirrors the lowest tier for older app builds
        $this->assertSame($pro, DB::table('trainings')->where('id', $tid)->value('category_group_id'));
        $this->postJson('/api/set_training_category/set_plans_access', ['ids' => [$plan], 'mode' => 'set', 'category_group_ids' => [$pro, $gold]])->assertOk();

        $rows = collect($this->getJson('/api/set_training_category/get_trainings_access')->json())->keyBy('id');
        $this->assertSame([$pro, $gold], $rows[$tid]['category_group_ids']);
        $groups = collect($this->getJson('/api/set_training_category/get_all_category_groups')->json())->keyBy('id');
        $this->assertSame(1, $groups[$pro]['trainings_count']);
        $this->assertSame(1, $groups[$gold]['trainings_count']);
        $this->assertSame(1, $groups[$gold]['plans_count']);
        // a category that is still linked can't be deleted
        $this->deleteJson('/api/set_training_category/del_category_group/' . $gold)->assertStatus(422);
        // remove needs a category; unknown ids are refused
        $this->postJson($url, ['ids' => [$tid], 'mode' => 'remove', 'category_group_ids' => []])->assertStatus(422);
        $this->postJson($url, ['ids' => [$tid], 'mode' => 'add', 'category_group_ids' => [999999]])->assertStatus(422);

        // app: Gold only, Pro only → open; neither → locked, both ids listed
        $planSlug = DB::table('training_plans')->where('id', $plan)->value('slug');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/get_training/get_training_data/' . $slug)->assertStatus(403)->assertJsonPath('categoryGroupIds', [$pro, $gold]);
        foreach ([$gold, $pro] as $g) {
            $u = $this->trainingUser();
            $this->grant($u, $g);
            Sanctum::actingAs($u);
            $this->getJson('/api/get_training/get_training_data/' . $slug)->assertOk()
                ->assertJsonPath('isLocked', false)->assertJsonPath('categoryGroupIds', [$pro, $gold])->assertJsonPath('categoryGroupId', $pro);
            $this->getJson('/api/get_training_plan/get_plan_data/' . $planSlug)->assertJsonPath('isLocked', false);
        }

        // remove keeps the other one; set [] makes it free and frees the mirror
        Sanctum::actingAs($this->admin());
        $this->postJson($url, ['ids' => [$tid], 'mode' => 'remove', 'category_group_ids' => [$pro]])->assertJsonPath('groups.' . $tid, [$gold]);
        $this->assertSame($gold, DB::table('trainings')->where('id', $tid)->value('category_group_id'));
        $this->postJson($url, ['ids' => [$tid], 'mode' => 'set', 'category_group_ids' => []])->assertJsonPath('groups.' . $tid, []);
        $this->assertNull(DB::table('trainings')->where('id', $tid)->value('category_group_id'));

        // plan form: the edit page gets every linked category; saving without the key keeps them,
        // category_group_ids: [] makes it free
        $this->assertCount(2, $this->getJson('/api/set_training_plan/get_plan_data/' . $plan)->assertOk()->json('category_groups'));
        $body = ['name' => 'Paid plan', 'level' => 'beginner', 'days_per_week' => 1];
        $this->postJson('/api/set_training_plan/update_plan/' . $plan, $body)->assertOk();
        $this->assertSame(2, DB::table('training_category_group_training_plan')->where('training_plan_id', $plan)->count());
        $this->postJson('/api/set_training_plan/update_plan/' . $plan, $body + ['category_group_ids' => [$gold]])->assertOk();
        $this->assertSame($gold, DB::table('training_plans')->where('id', $plan)->value('category_group_id'));
        $this->postJson('/api/set_training_plan/update_plan/' . $plan, $body + ['category_group_ids' => []])->assertOk();
        $this->assertSame(0, DB::table('training_category_group_training_plan')->where('training_plan_id', $plan)->count());
    }

    public function test_planner_opens_a_training_in_any_of_its_categories(): void
    {
        $t = ['category_group_id' => 1, 'category_group_ids' => [1, 2]];
        $this->assertTrue(\App\Services\Training\NextSessionPlanner::opens($t, [2]));
        $this->assertFalse(\App\Services\Training\NextSessionPlanner::opens($t, [3]));
        $this->assertTrue(\App\Services\Training\NextSessionPlanner::opens(['category_group_id' => null, 'category_group_ids' => []], []));
        $this->assertTrue(\App\Services\Training\NextSessionPlanner::opens(['category_group_id' => 4], [4]), 'old rows with only the single id');
    }
}
