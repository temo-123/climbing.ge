<?php

namespace App\Jobs;

use App\Services\MapGeometryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;

/**
 * Re-import a record's Google map geometry after its `map` field changed
 * (HasMapFeatures::saved). Manual features are kept. Never fails the queue:
 * a private My Map / network error is logged.
 */
class ImportGoogleMapJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public $tries = 2;
    public $backoff = 60;

    public function __construct(public string $model_class, public int $model_id) {}

    public function handle(): void
    {
        $model = $this->model_class::find($this->model_id);
        if (!$model) return;

        $result = MapGeometryService::import_record($model);
        if ($result['error']) {
            Log::warning('maps:import-google ' . class_basename($model) . " #{$model->id}: " . $result['error']);
        }
    }
}
