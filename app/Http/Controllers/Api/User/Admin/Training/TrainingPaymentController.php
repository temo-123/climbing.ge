<?php

namespace App\Http\Controllers\Api\User\Admin\Training;

use App\Http\Controllers\Controller;
use App\Models\Training\TrainingCategoryGroup;
use App\Models\Training\UserTrainingPayment;
use App\Models\User;
use App\Services\PermissionService;
use App\Services\Training\TrainingPaymentService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Admin CMS → Training → Payments: training subscriptions (all providers), manual
 * grant (coaches, giveaways, support) and refund / cancel. Permission subject
 * `training_payment`. docs/FUNCTIONS_DOCS/training/paid_categories.md#admin
 */
class TrainingPaymentController extends Controller
{
    public const LIST_LIMIT = 2000;

    function get_all_payments()
    {
        $auth = PermissionService::authorize('training_payment', 'show');
        if ($auth) return $auth;

        $groups = TrainingCategoryGroup::pluck('us_name', 'id');

        return UserTrainingPayment::with('user:id,name,surname,email')->orderByDesc('created_at')->orderByDesc('id')
            ->limit(self::LIST_LIMIT)->get()
            ->map(fn(UserTrainingPayment $p) => [
                'id' => $p->id,
                'user_id' => $p->user_id,
                // payments of a deleted account stay (accounting) with user_id NULL
                'user_label' => $p->user ? trim($p->user->name . ' ' . $p->user->surname) . ' · ' . $p->user->email : ($p->user_id ? '#' . $p->user_id : \App\Services\AccountDeletionService::DELETED_NAME),
                'group_name' => $groups[$p->category_group_id] ?? ('#' . $p->category_group_id),
                'category_group_id' => $p->category_group_id,
                'period' => $p->period,
                'amount_label' => number_format((float) $p->amount, 2) . ' ' . $p->currency,
                'status' => $p->status,
                'provider' => $p->provider,
                'is_active' => $p->status === 'paid' && (!$p->starts_at || $p->starts_at->lte(now())) && (!$p->expires_at || $p->expires_at->gt(now())),
                'auto_renew' => (bool) $p->auto_renew,
                'starts_at' => $p->starts_at?->format('Y-m-d H:i'),
                'expires_at' => $p->expires_at?->format('Y-m-d H:i') ?? ($p->status === 'paid' ? '∞' : null),
                'created_at' => $p->created_at?->format('Y-m-d H:i'),
                'note' => $p->meta['note'] ?? null,
            ])->values();
    }

    /**
     * POST set_training_payment/grant {user (id or e-mail), category_group_id, period, expires_at?, note?}
     * provider `manual`, amount 0. Stacks after the user's current access like a bought period;
     * expires_at (a date) overrides the computed end.
     */
    function grant(Request $request)
    {
        $auth = PermissionService::authorize('training_payment', 'add');
        if ($auth) return $auth;

        $data = $request->validate([
            'user' => 'required|string|max:255',
            'category_group_id' => 'required|integer|exists:training_category_groups,id',
            'period' => 'required|in:' . implode(',', TrainingCategoryGroup::PERIODS),
            'expires_at' => 'nullable|date|after:now',
            'note' => 'nullable|string|max:500',
        ]);

        $user = ctype_digit($data['user']) ? User::find((int) $data['user']) : User::where('email', trim($data['user']))->first();
        if (!$user) {
            return response()->json(['message' => 'The given data was invalid.', 'errors' => ['user' => ['No user with this id / e-mail.']]], 422);
        }

        $payment = UserTrainingPayment::create([
            'user_id' => $user->id, 'category_group_id' => $data['category_group_id'], 'period' => $data['period'],
            'amount' => 0, 'currency' => 'GEL', 'status' => 'pending',
            'provider' => 'manual', 'provider_payment_id' => 'manual-' . Str::uuid(),
            'meta' => ['granted_by' => auth()->id(), 'note' => $data['note'] ?? null],
        ]);
        TrainingPaymentService::activate($payment);

        if (!empty($data['expires_at']) && $data['period'] !== 'lifetime') {
            $payment->refresh()->update(['expires_at' => Carbon::parse($data['expires_at'])->endOfDay()]);
        }

        return response()->json($payment->fresh(), 201);
    }

    /** POST set_training_payment/set_status/{id} {status: refunded|canceled} — access ends now. */
    function set_status(Request $request, $id)
    {
        $auth = PermissionService::authorize('training_payment', 'edit');
        if ($auth) return $auth;

        $data = $request->validate(['status' => 'required|in:refunded,canceled']);
        $payment = UserTrainingPayment::find((int) $id);
        if (!$payment) return response()->json(['error' => 'Not found'], 404);

        $payment->update([
            'status' => $data['status'],
            'canceled_at' => now(),
            'auto_renew' => false,
            'meta' => ($payment->meta ?? []) + ['status_changed_by' => auth()->id()],
        ]);

        return $payment->fresh();
    }
}
