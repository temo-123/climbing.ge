<?php

namespace App\Http\Controllers\Api\User\Admin\Shop;

use App\Http\Controllers\Controller;
use App\Models\Shop\Product;
use App\Models\Shop\Product_brand;
use App\Models\Shop\Product_category;
use App\Models\Shop\Product_subcategory;
use App\Models\Shop\SaleCampaign;
use App\Models\Shop\SaleCampaignGroup;
use App\Services\PermissionService;
use App\Services\SaleCampaignService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Admin: big sales (Products & categories → Big sales tab).
 * Docs: docs/FUNCTIONS_DOCS/shop/sale_campaigns.md
 */
class SaleCampaignController extends Controller
{
    public function list()
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'show')) return $auth;

        $stats = DB::table('order_products as op')
            ->join('orders as o', 'o.id', '=', 'op.order_id')
            ->whereNotNull('op.sale_campaign_id')
            ->whereNotIn('o.status', array_merge(\App\Services\OrderStatisticsService::CANCELLED_STATUSES, ['failed']))
            ->groupBy('op.sale_campaign_id')
            ->select('op.sale_campaign_id', DB::raw('count(distinct op.order_id) as orders'), DB::raw('sum(op.quantity) as items'), DB::raw('sum(op.total_price) as revenue'))
            ->get()->keyBy('sale_campaign_id');

        return SaleCampaign::with('groups')->orderByDesc('start_at')->get()->map(function (SaleCampaign $c) use ($stats) {
            $s = $stats->get($c->id);
            return $c->toArray() + [
                'status'       => $c->status(),
                'max_discount' => SaleCampaignService::max_discount($c),
                'groups_count' => $c->groups->count(),
                'period'       => $c->start_at->format('d.m.Y H:i') . ' → ' . $c->end_at->format('d.m.Y H:i'),
                'orders'       => (int) ($s->orders ?? 0),
                'items_sold'   => (int) ($s->items ?? 0),
                'revenue'      => round((float) ($s->revenue ?? 0), 2),
            ];
        });
    }

    public function get($id)
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'show')) return $auth;
        $c = SaleCampaign::with('groups')->findOrFail($id);
        return $c->toArray() + ['status' => $c->status()];
    }

    /** everything the group editor needs to pick targets, in one request */
    public function picker_data()
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'show')) return $auth;

        $products = Product::with([
                'us_product:id,title',
                'product_options:id,product_id,name,price,currency,discount',
                'combinations:id,product_id,name,price,currency,discount',
            ])
            ->withoutDonations()
            ->orderByDesc('id')
            ->get(['id', 'url_title', 'published', 'subcategory_id', 'brand_id', 'sale_type'])
            ->map(fn ($p) => [
                'id'             => $p->id,
                'title'          => optional($p->us_product)->title ?: $p->url_title,
                'published'      => (int) $p->published,
                'subcategory_id' => $p->subcategory_id,
                'brand_id'       => $p->brand_id,
                'sale_type'      => $p->sale_type,
                'variants'       => $p->product_options->map(fn ($o) => [
                    'id' => (string) $o->id, 'name' => $o->name, 'price' => (float) $o->price,
                    'currency' => $o->currency ?: '₾', 'discount' => (float) $o->discount,
                ])->concat($p->combinations->map(fn ($c) => [
                    'id' => 'c' . $c->id, 'name' => $c->name, 'price' => (float) $c->price,
                    'currency' => $c->currency ?: '₾', 'discount' => (float) $c->discount, 'is_combination' => true,
                ]))->values(),
            ]);

        return [
            'categories'    => Product_category::orderBy('id')->get(['id', 'us_name', 'ka_name']),
            'subcategories' => Product_subcategory::orderBy('id')->get(['id', 'category_id', 'us_name', 'ka_name']),
            'brands'        => Product_brand::with('us_brand:id,title')->get()->map(fn ($b) => ['id' => $b->id, 'title' => optional($b->us_brand)->title ?: ('#' . $b->id)]),
            'products'      => $products,
            'audience'      => SaleCampaignService::audience_query()->count(),
            'announce_days' => SaleCampaignService::ANNOUNCE_DAYS_BEFORE,
        ];
    }

    /** what the (unsaved) groups would do: affected variants with old / new price */
    public function preview(Request $request)
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'show')) return $auth;
        return SaleCampaignService::preview((array) $request->input('groups', []));
    }

    public function store(Request $request)
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'add')) return $auth;
        if ($err = $this->validate_data($request)) return $err;

        $c = DB::transaction(function () use ($request) {
            $c = new SaleCampaign($this->campaign_fields($request));
            $c->user_id = auth('sanctum')->id();
            $c->save();
            $this->save_groups($c, $request->input('groups', []));
            return $c;
        });
        SaleCampaignService::flush();
        return response()->json(['success' => true, 'id' => $c->id]);
    }

    public function update(Request $request, $id)
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'edit')) return $auth;
        if ($err = $this->validate_data($request)) return $err;

        $c = SaleCampaign::findOrFail($id);
        DB::transaction(function () use ($request, $c) {
            $old_start = $c->start_at;
            $c->fill($this->campaign_fields($request));
            // moved to a new date before the announcement went out → it is announced for the new date
            if ($c->announced_at && $old_start && !$old_start->equalTo($c->start_at) && $c->start_at->isFuture() && $old_start->isFuture()) {
                $c->announced_at = null;
                DB::table('content_notification_logs')->where('notifiable_type', SaleCampaign::class)
                    ->where('notifiable_id', $c->id)->where('notification_key', 'sale_announce')->delete();
            }
            $c->save();
            $c->groups()->delete();
            $this->save_groups($c, $request->input('groups', []));
        });
        SaleCampaignService::flush();
        return response()->json(['success' => true]);
    }

    public function toggle($id)
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'edit')) return $auth;
        $c = SaleCampaign::findOrFail($id);
        $c->published = !$c->published;
        $c->save();
        SaleCampaignService::flush();
        return response()->json(['success' => true, 'published' => $c->published]);
    }

    public function delete($id)
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'del')) return $auth;
        // order lines keep their snapshotted price; sale_campaign_id becomes NULL (FK)
        SaleCampaign::where('id', $id)->delete();
        SaleCampaignService::flush();
        return response()->json(['success' => true]);
    }

    public function bulk_delete(Request $request)
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'del')) return $auth;
        $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer']);
        $count = SaleCampaign::whereIn('id', $request->ids)->delete();
        SaleCampaignService::flush();
        return response()->json(['success' => true, 'count' => $count]);
    }

    /** the "sale is coming" mail to me, not logged */
    public function send_test($id)
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'edit')) return $auth;
        $c = SaleCampaign::with('groups')->findOrFail($id);
        $me = auth('sanctum')->user();
        if (!$me->email) return response()->json(['message' => 'No e-mail on your account'], 422);
        SaleCampaignService::send_mail($c, $me);
        return response()->json(['success' => true, 'email' => $me->email]);
    }

    /** announce now (dry=1 → only count); each person gets it once per sale */
    public function announce(Request $request, $id)
    {
        if ($auth = PermissionService::authorize('sale_campaign', 'edit')) return $auth;
        $c = SaleCampaign::with('groups')->findOrFail($id);
        if (!$c->published) return response()->json(['message' => 'Publish the sale first'], 422);
        if ($c->end_at->isPast()) return response()->json(['message' => 'This sale has ended'], 422);
        $dry = $request->boolean('dry');
        $count = SaleCampaignService::announce($c, $dry);
        return response()->json(['success' => true, 'dry' => $dry, 'count' => $count]);
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function campaign_fields(Request $request): array
    {
        $d = $request->only(['us_title', 'ka_title', 'us_description', 'ka_description', 'color', 'start_at', 'end_at']);
        // the form sends ISO strings (UTC "Z"); store app-timezone wall time
        foreach (['start_at', 'end_at'] as $f) {
            $d[$f] = \Carbon\Carbon::parse($d[$f])->timezone(config('app.timezone'));
        }
        $d['color'] = !empty($d['color']) && preg_match('/^#[0-9a-fA-F]{6}$/', $d['color']) ? $d['color'] : null;
        $d['published'] = $request->boolean('published');
        $d['show_banner'] = $request->boolean('show_banner', true);
        $d['notify_subscribers'] = $request->boolean('notify_subscribers');
        return $d;
    }

    private function save_groups(SaleCampaign $c, array $groups): void
    {
        foreach (array_values($groups) as $i => $g) {
            $type = $g['target_type'];
            $ids = $type === 'all' ? null : array_values(array_unique(array_map(
                fn ($v) => $type === 'options' ? (string) $v : (int) $v,
                (array) ($g['target_ids'] ?? [])
            )));
            SaleCampaignGroup::create([
                'sale_campaign_id' => $c->id,
                'name'        => isset($g['name']) && trim($g['name']) !== '' ? trim($g['name']) : null,
                'discount'    => (int) $g['discount'],
                'target_type' => $type,
                'target_ids'  => $ids,
                'sort'        => $i,
            ]);
        }
    }

    private function validate_data(Request $request)
    {
        $v = Validator::make($request->all(), [
            'us_title'             => 'required|string|max:255',
            'ka_title'             => 'nullable|string|max:255',
            'us_description'       => 'nullable|string|max:1000',
            'ka_description'       => 'nullable|string|max:1000',
            'color'                => 'nullable|string|max:16',
            'start_at'             => 'required|date',
            'end_at'               => 'required|date|after:start_at',
            'groups'               => 'required|array|min:1|max:50',
            'groups.*.name'        => 'nullable|string|max:120',
            'groups.*.discount'    => 'required|integer|min:0|max:100',
            'groups.*.target_type' => 'required|in:' . implode(',', SaleCampaignService::TARGETS),
            'groups.*.target_ids'  => 'nullable|array',
        ]);
        $v->after(function ($v) use ($request) {
            $groups = (array) $request->input('groups', []);
            foreach ($groups as $i => $g) {
                if (($g['target_type'] ?? '') !== 'all' && empty($g['target_ids'])) {
                    $v->errors()->add("groups.$i.target_ids", 'Choose what this group covers.');
                }
            }
            if ($groups && !collect($groups)->contains(fn ($g) => (int) ($g['discount'] ?? 0) > 0)) {
                $v->errors()->add('groups', 'At least one group needs a discount above 0%.');
            }
        });
        if ($v->fails()) return response()->json(['message' => $v->errors()->first(), 'errors' => $v->errors()], 422);
        return null;
    }
}
