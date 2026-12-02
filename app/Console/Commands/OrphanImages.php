<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Finds uploaded images in public/images/ that no database row uses any more —
 * mostly left behind by deletes before DeletionService existed
 * (docs/BACKEND/DATA_DELETION.md).
 *
 * Only folders whose owner table is known are checked; site artwork (site_img,
 * svg, map_pins ...) and editor_img (images inside rich-text, matched nowhere
 * reliably) are never touched. A file counts as used when any row names it or
 * its other format (x.jpg ↔ x.webp), so a legacy origin_img/ original stays with
 * its .webp.
 *
 * Default: list only. --move: move the files to storage/app/orphan_images/<time>/
 * (same sub-paths) instead of deleting — check them, then delete that folder.
 */
class OrphanImages extends Command
{
    protected $signature = 'storage:orphan-images {--move : Move the unused files to storage/app/orphan_images/ (nothing is deleted)}';
    protected $description = 'List (or quarantine) uploaded images that no database row uses';

    // folder under public/ => [[table, column, is_url], ...]
    private function owners(): array
    {
        $map = [
            'images/article_gallery_img/'          => [['article_images', 'image']],
            'images/sector_img/'                   => [['sector_images', 'image']],
            'images/sector_local_img/'             => [['sector_local_images', 'image']],
            'images/spot_rocks_img/'               => [['spot_rocks_images', 'image']],
            'images/mount_route_description_img/'  => [['mount_route_images', 'image']],
            'images/route_ascents_img/'            => [['route_ascents', 'photo']],
            'images/mtp_ascents_img/'              => [['mtp_ascents', 'photo']],
            'images/summit_ascents_img/'           => [['summit_ascents', 'photo']],
            'images/summit_img/'                   => [['summits', 'image']],
            'images/live_cameras_img/'             => [['live_camera_photos', 'image']],
            'images/product_img/'                  => [['product_images', 'image']],
            'images/product_option_img/'           => [['option_images', 'image'], ['combinate_product_option_images', 'image']],
            'images/tour_img/'                     => [['tour_images', 'image']],
            'images/service_img/'                  => [['service_images', 'image']],
            'images/suport_local_bisnes_img/'      => [['suport_local_bisnes_images', 'image']],
            'images/event_img/'                    => [['events', 'image']],
            'images/blog_img/'                     => [['posts', 'image']],
            'images/user_profil_img/'              => [['users', 'image']],
            'images/head_slider_img/guide/'        => [['header_images', 'image']],
            'images/head_slider_img/shop/'         => [['header_images', 'image']],
            'images/training_img/'                 => [['trainings', 'image_url', true]],
            'images/training_step_img/'            => [['training_steps', 'image_url', true]],
        ];
        // article covers live in images/<category>_img/
        foreach (DB::table('articles')->distinct()->pluck('category')->filter() as $category) {
            $map["images/{$category}_img/"] = [['articles', 'image']];
        }
        return $map;
    }

    public function handle()
    {
        $move = (bool) $this->option('move');
        $target = storage_path('app/orphan_images/' . date('Y-m-d_His'));
        $total_files = 0;
        $total_bytes = 0;
        $rows = [];

        foreach ($this->owners() as $dir => $owners) {
            $abs = public_path($dir);
            if (!is_dir($abs)) continue;

            $used = [];
            foreach ($owners as $owner) {
                [$table, $column] = $owner;
                if (!\Schema::hasTable($table) || !\Schema::hasColumn($table, $column)) {
                    $this->warn("$dir: $table.$column missing — folder skipped");
                    continue 2;
                }
                foreach (DB::table($table)->whereNotNull($column)->pluck($column) as $value) {
                    $name = !empty($owner[2]) ? basename((string) parse_url((string) $value, PHP_URL_PATH)) : basename((string) $value);
                    if ($name !== '') $used[pathinfo($name, PATHINFO_FILENAME)] = true;
                }
            }

            $files = 0;
            $bytes = 0;
            // the folder itself + its legacy origin_img/ — never deeper (other folders nest inside)
            foreach ([$abs, $abs . 'origin_img/'] as $scan) {
                if (!is_dir($scan)) continue;
                foreach (File::files($scan) as $file) {
                    if (isset($used[pathinfo($file->getFilename(), PATHINFO_FILENAME)])) continue;
                    if (str_starts_with($file->getFilename(), '.')) continue;   // .gitignore etc.
                    $files++;
                    $bytes += $file->getSize();
                    if ($this->output->isVerbose()) $this->line('  ' . $dir . substr($file->getPathname(), strlen($abs)));
                    if ($move) {
                        $dest = $target . '/' . $dir . substr($file->getPathname(), strlen($abs));
                        File::ensureDirectoryExists(dirname($dest));
                        File::move($file->getPathname(), $dest);
                    }
                }
            }
            if ($files) $rows[] = [$dir, $files, round($bytes / 1048576, 2)];
            $total_files += $files;
            $total_bytes += $bytes;
        }

        $this->table(['Folder', 'Unused files', 'MB'], $rows);
        $this->info("$total_files unused file(s), " . round($total_bytes / 1048576, 2) . ' MB.');
        if ($total_files && !$move) {
            $this->line('Nothing was changed. Run with -v to list the files, with --move to move them to storage/app/orphan_images/.');
        } elseif ($move && $total_files) {
            $this->line("Moved to $target — check the images, then delete that folder.");
        }
        return 0;
    }
}
