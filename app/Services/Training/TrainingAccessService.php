<?php

namespace App\Services\Training;

use Illuminate\Support\Facades\DB;

/**
 * Which paid categories a workout / training plan belongs to. Several at once (Pro AND
 * Gold): holding any one opens it (TrainingEntitlementService::canOpen); none = free.
 * The only writer of the link tables and of the old category_group_id mirror column
 * (= lowest-tier linked category, for older app builds).
 * docs/FUNCTIONS_DOCS/training/paid_categories.md#several-categories
 */
class TrainingAccessService
{
    const KINDS = [
        'training' => ['table' => 'trainings',      'links' => 'training_category_group_training',      'fk' => 'training_id'],
        'plan'     => ['table' => 'training_plans', 'links' => 'training_category_group_training_plan', 'fk' => 'training_plan_id'],
    ];

    /** Validation rules for the add / edit forms (workout + plan). */
    public static function form_rules(): array
    {
        return [
            // a list, or empty / null (= free; FormData can't send an empty list)
            'category_group_ids' => ['nullable', function ($attr, $value, $fail) {
                if (!is_array($value) && $value !== null && $value !== '') $fail('Must be a list of category ids.');
            }],
            'category_group_ids.*' => 'integer|distinct|exists:training_category_groups,id',
        ];
    }

    /**
     * Categories a form asked for: category_group_ids (list, empty = free), else the old
     * single category_group_id; null = the form didn't send either (keep as is).
     */
    public static function requested(\Illuminate\Http\Request $request): ?array
    {
        if ($request->exists('category_group_ids')) {
            $v = $request->input('category_group_ids');
            return is_array($v) ? array_map('intval', $v) : [];
        }
        if ($request->exists('category_group_id')) {
            $v = $request->input('category_group_id');
            return $v === null || $v === '' ? [] : [(int) $v];
        }
        return null;
    }

    /** @return array<int, int[]> item id => linked category ids (sorted), every id present */
    public static function groups_for(string $kind, array $ids): array
    {
        $k = self::KINDS[$kind];
        $out = array_fill_keys(array_map('intval', $ids), []);
        DB::table($k['links'])->whereIn($k['fk'], array_keys($out))->orderBy('category_group_id')
            ->get([$k['fk'] . ' as item', 'category_group_id'])
            ->each(function ($r) use (&$out) { $out[(int) $r->item][] = (int) $r->category_group_id; });
        return $out;
    }

    /**
     * Change the categories of many items in one go.
     *   set    → exactly $group_ids (empty = free)
     *   add    → also in $group_ids
     *   remove → no longer in $group_ids
     */
    public static function apply(string $kind, array $ids, string $mode, array $group_ids): void
    {
        $k = self::KINDS[$kind];
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $group_ids = array_values(array_unique(array_map('intval', $group_ids)));
        if (!$ids) return;

        DB::transaction(function () use ($k, $kind, $ids, $mode, $group_ids) {
            $links = DB::table($k['links']);
            if ($mode === 'set') {
                (clone $links)->whereIn($k['fk'], $ids)->delete();
            }
            if ($mode === 'remove') {
                if ($group_ids) (clone $links)->whereIn($k['fk'], $ids)->whereIn('category_group_id', $group_ids)->delete();
            } elseif ($group_ids) {
                $now = now();
                $rows = [];
                foreach ($ids as $id) foreach ($group_ids as $g) {
                    $rows[] = [$k['fk'] => $id, 'category_group_id' => $g, 'created_at' => $now, 'updated_at' => $now];
                }
                foreach (array_chunk($rows, 500) as $chunk) (clone $links)->insertOrIgnore($chunk);
            }
            self::sync_mirror($kind, $ids);
        });
    }

    /** category_group_id = lowest-tier linked category (then lowest id), NULL when free. */
    public static function sync_mirror(string $kind, array $ids): void
    {
        $k = self::KINDS[$kind];
        $first = DB::table($k['links'] . ' as l')->join('training_category_groups as g', 'g.id', '=', 'l.category_group_id')
            ->whereIn('l.' . $k['fk'], $ids)->orderBy('g.tier')->orderBy('g.id')
            ->get(['l.' . $k['fk'] . ' as item', 'g.id'])
            ->groupBy('item')->map(fn ($rows) => (int) $rows->first()->id);

        foreach ($ids as $id) {
            DB::table($k['table'])->where('id', $id)->update(['category_group_id' => $first[$id] ?? null, 'updated_at' => now()]);
        }
    }

    /** @return array<int, int> category id => number of linked items */
    public static function counts(string $kind, bool $published_only = false): array
    {
        $k = self::KINDS[$kind];
        return DB::table($k['links'] . ' as l')
            ->when($published_only, fn ($q) => $q->join($k['table'] . ' as t', 't.id', '=', 'l.' . $k['fk'])->where('t.is_published', 1))
            ->groupBy('l.category_group_id')->selectRaw('l.category_group_id, COUNT(*) c')
            ->pluck('c', 'category_group_id')->map(fn ($c) => (int) $c)->all();
    }
}
