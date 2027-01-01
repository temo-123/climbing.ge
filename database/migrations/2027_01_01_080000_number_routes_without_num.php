<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Routes and multi-pitches saved without a number ("N") get the next free ones of their
 * sector, in the order they were added. Existing numbers stay, so running it again changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['routes', 'mtps'] as $table) {
            $last = DB::table($table)->groupBy('sector_id')->selectRaw('sector_id, MAX(num) as num')->pluck('num', 'sector_id')->all();

            foreach (DB::table($table)->whereNull('num')->orderBy('id')->get(['id', 'sector_id']) as $row) {
                $last[$row->sector_id] = (int) $last[$row->sector_id] + 1;
                DB::table($table)->where('id', $row->id)->update(['num' => $last[$row->sector_id]]);
            }
        }
    }

    public function down(): void
    {
        // the empty numbers are not worth restoring
    }
};
