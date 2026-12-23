<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TBC Bank is now the only payment provider (Flitt and Keepz were removed), so the
 * site-data legal texts (locale_sites: privacy_policy, terms_of_use, …) stop naming
 * Flitt. Only the provider wording is replaced, so admin edits elsewhere are kept.
 * Safe to re-run.
 */
return new class extends Migration
{
    private const REPLACE = [
        // English
        'payment providers (TBC Bank, Flitt)' => 'payment provider (TBC Bank)',
        // Georgian
        'საგადახდო პროვაიდერები (თიბისი ბანკი, Flitt)' => 'საგადახდო პროვაიდერი (თიბისი ბანკი)',
        'საგადახდო პროვაიდერებს (თიბისი ბანკი, Flitt)' => 'საგადახდო პროვაიდერს (თიბისი ბანკი)',
        // anything worded differently
        'TBC Bank, Flitt'     => 'TBC Bank',
        'თიბისი ბანკი, Flitt' => 'თიბისი ბანკი',
    ];

    public function up(): void
    {
        $rows = DB::table('locale_sites')
            ->where('us_data', 'like', '%Flitt%')
            ->orWhere('ka_data', 'like', '%Flitt%')
            ->get(['id', 'us_data', 'ka_data']);

        foreach ($rows as $row) {
            DB::table('locale_sites')->where('id', $row->id)->update([
                'us_data'    => strtr((string) $row->us_data, self::REPLACE),
                'ka_data'    => strtr((string) $row->ka_data, self::REPLACE),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // No-op: Flitt is no longer a payment provider.
    }
};
