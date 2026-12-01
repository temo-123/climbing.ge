<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Campus board trainings are hang → hang → hang → recover → hang …
 * (see docs/TRAINING.md, "Generate steps from formula"): the hangs are untimed
 * (0 s, the climber taps Done), there is no rest between hangs, and only the
 * recover between sets is timed. This brings the existing campus trainings in line:
 * - deletes their `rest` steps (`recover` and `prepare` steps stay)
 * - sets the duration of their effort steps (`hang` / `work`) to 0
 * - renumbers the steps that are left (images kept)
 * - sets hang_time and rest_time to 0 (recover_time is kept)
 * It is idempotent, so running it again changes nothing.
 *
 * down() can't bring back the deleted steps or the old durations.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('trainings')->where('type', 'campus')->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($ids) {
            DB::table('training_steps')
                ->whereIn('training_id', $ids)
                ->where('phase', 'rest')
                ->delete();

            DB::table('training_steps')
                ->whereIn('training_id', $ids)
                ->whereIn('phase', ['hang', 'work'])
                ->update(['duration_seconds' => 0]);

            foreach ($ids as $id) {
                $stepIds = DB::table('training_steps')
                    ->where('training_id', $id)
                    ->orderBy('step_order')
                    ->orderBy('id')
                    ->pluck('id');

                foreach ($stepIds as $i => $stepId) {
                    DB::table('training_steps')->where('id', $stepId)->update(['step_order' => $i + 1]);
                }
            }

            // updated_at changes so the app sees the trainings as changed
            DB::table('trainings')
                ->whereIn('id', $ids)
                ->update(['hang_time' => 0, 'rest_time' => 0, 'updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // deleted rest steps and old hang durations can't be restored
    }
};
