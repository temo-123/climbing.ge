<?php

namespace App\Console\Commands;

use App\Services\MapGeometryService;
use Illuminate\Console\Command;

/**
 * Google embeds (`map` column) → latitude/longitude + map_features for
 * articles, regions, mounts, events and the site's general map. Re-running replaces only imported
 * (non-manual) features. docs/FUNCTIONS_DOCS/guide/map_geometry.md
 */
class ImportGoogleMaps extends Command
{
    protected $signature = 'maps:import-google
                            {--model= : article, region, mount, event or site (default: all)}
                            {--id= : one record id (needs --model)}
                            {--force : also overwrite latitude/longitude}
                            {--dry-run : print what would change, save nothing}';

    protected $description = 'Import map geometry from the Google My Maps / pin embeds';

    public function handle(): int
    {
        $models = MapGeometryService::MODELS;
        if ($m = $this->option('model')) {
            if (!isset($models[$m])) { $this->error('--model must be one of: ' . implode(', ', array_keys($models))); return self::FAILURE; }
            $models = [$m => $models[$m]];
        } elseif ($this->option('id')) {
            $this->error('--id needs --model'); return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $totals = ['records' => 0, 'features' => 0, 'linked' => 0, 'failed' => 0, 'unresolved' => 0, 'unchanged' => 0];
        // records that still have no main pin after the import: [label, reason]
        $missing = [];

        foreach ($models as $name => $class) {
            $query = $class::whereNotNull('map')->where('map', '!=', '');
            if ($this->option('id')) $query->whereKey((int) $this->option('id'));

            foreach ($query->orderBy('id')->get() as $record) {
                $r = MapGeometryService::import_record($record, (bool) $this->option('force'), $dry);
                $label = $this->label($name, $record);
                if (!$r['error'] && $r['latitude'] === null) $missing[] = [$label, $this->reason($record->map, $r['kind'], $name)];

                if ($r['error']) {
                    $totals['failed']++;
                    $this->error("{$label}: {$r['error']}");
                    continue;
                }
                if (!$r['features'] && !$r['pin_changed'] && !$r['replaced']) { $totals['unchanged']++; continue; }

                $totals['records']++;
                $linked = count(array_filter($r['features'], fn ($f) => $f['link_article_id']));
                $totals['features'] += count($r['features']);
                $totals['linked'] += $linked;
                $totals['unresolved'] += count($r['unresolved'] ?? []);

                $pin = $r['latitude'] !== null ? "pin {$r['latitude']}, {$r['longitude']}" . ($r['pin_changed'] ? ' (set)' : '') : 'no pin';
                $this->info(sprintf('%s [%s]: %d features, %d linked, %s', $label, $r['kind'], count($r['features']), $linked, $pin));
                foreach ($r['warnings'] as $w) $this->warn("  ! {$w}");

                if ($dry || $this->output->isVerbose()) {
                    foreach ($r['features'] as $f) {
                        $this->line(sprintf('  - %-5s %-9s %-40s %s%s',
                            $f['kind'], $f['type'], mb_strimwidth((string) $f['title'], 0, 40, '…'),
                            implode(' ', array_map(fn ($c) => $c[0] . ',' . $c[1], array_slice($f['coords'], 0, 2))) . (count($f['coords']) > 2 ? ' …(' . count($f['coords']) . ')' : ''),
                            $f['link_article_id'] ? "  → article {$f['link_article_id']}" : ''));
                    }
                }
            }
        }

        // published records with no map at all (the import can't do anything for them)
        if (!$this->option('id')) {
            foreach ($this->without_map(array_keys($models)) as $row) $missing[] = $row;
        }

        // the home "Climbing map of Georgia" needs a My Map, not a single pin
        if (isset($models['site'])) {
            $site = \App\Models\Site::first();
            $kind = optional(\App\Services\MapEmbedService::parse(optional($site)->map))['kind'] ?? null;
            if ($site && $kind !== 'my_maps') {
                $this->newLine();
                $this->warn('! The home map (admin → Site info → "map", sites.map) is ' . ($kind === 'place' ? 'a single Google pin' : 'not a Google My Map')
                    . ', so the home OpenStreetMap gets no pins from it. Paste the My Maps embed there and run --model=site.');
            }
        }

        if ($missing) {
            $this->newLine();
            $this->warn(count($missing) . ' published records still have no coordinates (set them in the admin map editor):');
            foreach ($missing as [$label, $reason]) $this->line("  - {$label}: {$reason}");
        }

        $this->newLine();
        $this->info("{$totals['records']} records changed, {$totals['unchanged']} already up to date, {$totals['features']} features ({$totals['linked']} linked to articles), {$totals['failed']} failed"
            . ($totals['unresolved'] ? ", {$totals['unresolved']} pin links match no article (see ! above)" : '') . ($dry ? ' — dry run, nothing saved' : ''));

        return self::SUCCESS;
    }

    private function label(string $name, $record): string
    {
        $title = $record->url_title ?? $record->us_name ?? $record->name ?? null;
        return "{$name} #{$record->id}" . ($title ? " {$title}" : '');
    }

    /** why a record with a map got no pin */
    private function reason(?string $map, ?string $kind, string $name): string
    {
        $short = mb_strimwidth(trim(strip_tags((string) $map)), 0, 40, '…');
        return match ($kind) {
            'text'    => "map is only a place name (\"{$short}\"), not a Google embed",
            'my_maps' => 'the My Map has no points',
            'place'   => 'the Google pin link has no coordinates',
            default   => "map is not a Google embed (\"{$short}\")",
        };
    }

    /** published records of these models with no map and no pin */
    private function without_map(array $names): array
    {
        $empty = fn ($q) => $q->whereNull('map')->orWhere('map', '');
        $out = [];

        if (in_array('article', $names, true)) {
            $articles = \App\Models\Guide\Article::where('published', 1)
                ->whereIn('category', ['outdoor', 'ice', 'indoor', 'mount_route'])
                ->whereNull('latitude')->where($empty)
                ->with('mount_masiv:mounts.id,mounts.latitude')
                ->orderBy('category')->orderBy('id')->get();
            foreach ($articles as $a) {
                // a mount route without its own pin uses its massif's on the maps
                if ($a->category === 'mount_route' && optional($a->mount_masiv->first())->latitude !== null) continue;
                $out[] = [$this->label('article', $a) . " ({$a->category})", 'no map'];
            }
        }
        if (in_array('event', $names, true)) {
            foreach (\App\Models\Guide\Event::where('published', 1)->whereNull('latitude')->where($empty)->orderBy('id')->get() as $e) {
                $out[] = [$this->label('event', $e), 'no map'];
            }
        }
        if (in_array('mount', $names, true)) {
            foreach (\App\Models\Guide\Mount::viewable()->whereNull('latitude')->where($empty)->orderBy('id')->get() as $m) {
                $out[] = [$this->label('mount', $m), 'no map'];
            }
        }
        if (in_array('region', $names, true)) {
            foreach (\App\Models\Guide\Region::whereNull('latitude')->where($empty)->orderBy('id')->get() as $r) {
                $out[] = [$this->label('region', $r), 'no map'];
            }
        }
        return $out;
    }
}
