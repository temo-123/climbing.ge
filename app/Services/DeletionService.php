<?php

namespace App\Services;

use App\Services\Abstract\ImageControllService;
use Illuminate\Support\Facades\DB;

/**
 * Removes the image FILES of rows that a delete takes with it — the database
 * cascades (see docs/BACKEND/DATA_DELETION.md) delete the rows, but a cascade never
 * touches public/images/, so every delete path calls the matching method here
 * BEFORE deleting the parent row.
 *
 * Rule of thumb used across the app:
 *  - a row that cannot exist without its parent is deleted with it (options of a
 *    product, sectors of a crag, routes of a sector, ascents of a route ...);
 *  - a row that only points at a parent keeps living with the link set to NULL
 *    (products of a brand/subcategory, tech tips of a category, tours of a category);
 *  - company records are never deleted by deleting something else: orders,
 *    order lines, tour reservations, donations, training payments.
 */
class DeletionService
{
    const SECTOR_IMG       = 'images/sector_img/';
    const SECTOR_LOCAL_IMG = 'images/sector_local_img/';
    const ROUTE_ASCENT_IMG = 'images/route_ascents_img/';
    const MTP_ASCENT_IMG   = 'images/mtp_ascents_img/';
    const SUMMIT_ASCENT_IMG = 'images/summit_ascents_img/';
    const SUMMIT_IMG       = 'images/summit_img/';
    const LIVE_CAMERA_IMG  = 'images/live_cameras_img/';
    const MOUNT_ROUTE_IMG  = 'images/mount_route_description_img/';
    const PRODUCT_IMG      = 'images/product_img/';
    const PRODUCT_OPTION_IMG = 'images/product_option_img/';

    private static function files(string $dir, iterable $names): int
    {
        $n = 0;
        foreach ($names as $name) {
            if ($name) {
                ImageControllService::delete_file($dir, $name);
                $n++;
            }
        }
        return $n;
    }

    private static function ids($ids): array
    {
        return collect($ids)->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    // ── climbing guide ──────────────────────────────────────────────────────

    /** Photos of the ascents logged on these routes (rows go with the route). */
    public static function route_ascent_files($route_ids): void
    {
        $route_ids = self::ids($route_ids);
        if (!$route_ids) return;
        self::files(self::ROUTE_ASCENT_IMG, DB::table('route_ascents')->whereIn('route_id', $route_ids)->pluck('photo'));
    }

    /** Photos of the ascents logged on these multi-pitch routes. */
    public static function mtp_ascent_files($mtp_ids): void
    {
        $mtp_ids = self::ids($mtp_ids);
        if (!$mtp_ids) return;
        self::files(self::MTP_ASCENT_IMG, DB::table('mtp_ascents')->whereIn('mtp_id', $mtp_ids)->pluck('photo'));
    }

    /**
     * Deletes sectors with everything that belongs only to them: topo images
     * (file + drawings), local overview images no other sector uses, and the
     * ascent photos of their routes / multi-pitches. Routes, MTPs, reviews,
     * ascents and drawings are removed by the database cascade.
     */
    public static function delete_sectors($sector_ids): int
    {
        $sector_ids = self::ids($sector_ids);
        if (!$sector_ids) return 0;

        self::route_ascent_files(DB::table('routes')->whereIn('sector_id', $sector_ids)->pluck('id'));
        self::mtp_ascent_files(DB::table('mtps')->whereIn('sector_id', $sector_ids)->pluck('id'));

        foreach (DB::table('sector_images')->whereIn('sector_id', $sector_ids)->get(['id', 'image']) as $img) {
            CanvasService::deleteSectorImageCanvasData($img->id);
            ImageControllService::delete_file(self::SECTOR_IMG, $img->image);
        }
        DB::table('sector_images')->whereIn('sector_id', $sector_ids)->delete();

        // an overview image can show several sectors — keep it while another sector uses it
        $local_ids = DB::table('sector_local_image_sector')->whereIn('sector_id', $sector_ids)->pluck('image_id')->unique();
        $still_used = DB::table('sector_local_image_sector')->whereIn('image_id', $local_ids)
            ->whereNotIn('sector_id', $sector_ids)->pluck('image_id')->unique();
        DB::table('sector_local_image_sector')->whereIn('sector_id', $sector_ids)->delete();
        foreach (DB::table('sector_local_images')->whereIn('id', $local_ids->diff($still_used))->get(['id', 'image']) as $img) {
            CanvasService::deleteSectorLocalImageCanvasData($img->id);
            ImageControllService::delete_file(self::SECTOR_LOCAL_IMG, $img->image);
            DB::table('sector_local_images')->where('id', $img->id)->delete();
        }

        return DB::table('sectors')->whereIn('id', $sector_ids)->delete();
    }

    /** Deletes live cameras with their photo files. */
    public static function delete_live_cameras($camera_ids): int
    {
        $camera_ids = self::ids($camera_ids);
        if (!$camera_ids) return 0;
        self::files(self::LIVE_CAMERA_IMG, DB::table('live_camera_photos')->whereIn('live_camera_id', $camera_ids)->pluck('image'));
        return DB::table('live_cameras')->whereIn('id', $camera_ids)->delete();
    }

    /**
     * Everything of an article (crag, mountain route, ice spot ...) that lives in
     * other tables and owns files: sectors (→ routes, MTPs), live cameras, mountain
     * route description images. Gallery / spot-rock images, the cover image and the
     * locale rows are handled by LocaleContentControllService::del_content().
     * Comments, condition reports, pivots etc. go with the database cascade.
     */
    public static function article_children(int $article_id): void
    {
        self::delete_sectors(DB::table('sectors')->where('article_id', $article_id)->pluck('id'));
        self::delete_live_cameras(DB::table('live_cameras')->where('article_id', $article_id)->pluck('id'));
        self::files(self::MOUNT_ROUTE_IMG, DB::table('mount_route_images')->where('article_id', $article_id)->pluck('image'));
    }

    /** A summit's cover and the photos of every ascent logged on it. */
    public static function summit_files(int $summit_id): void
    {
        ImageControllService::delete_file(self::SUMMIT_IMG, DB::table('summits')->where('id', $summit_id)->value('image'));
        self::files(self::SUMMIT_ASCENT_IMG, DB::table('summit_ascents')->where('summit_id', $summit_id)->pluck('photo'));
    }

    // ── shop ────────────────────────────────────────────────────────────────

    /**
     * Files of a product that its delete takes with it: gallery images and the
     * images of its option combinations (option images are removed with each option).
     */
    public static function product_files(int $product_id): void
    {
        self::files(self::PRODUCT_IMG, DB::table('product_images')->where('product_id', $product_id)->pluck('image'));
        $combo_ids = DB::table('product_option_combinations')->where('product_id', $product_id)->pluck('id');
        if ($combo_ids->isNotEmpty()) {
            self::files(self::PRODUCT_OPTION_IMG, DB::table('combinate_product_option_images')->whereIn('combination_id', $combo_ids)->pluck('image'));
        }
    }

    // ── users ───────────────────────────────────────────────────────────────

    /** Photos of a user's ascents — called when the account's ascents are deleted, not kept. */
    public static function user_ascent_files(int $user_id): void
    {
        self::files(self::ROUTE_ASCENT_IMG, DB::table('route_ascents')->where('user_id', $user_id)->pluck('photo'));
        self::files(self::MTP_ASCENT_IMG, DB::table('mtp_ascents')->where('user_id', $user_id)->pluck('photo'));
        $summit_ascent_ids = DB::table('summit_ascent_users')->where('user_id', $user_id)->pluck('ascent_id');
        self::files(self::SUMMIT_ASCENT_IMG, DB::table('summit_ascents')->whereIn('id', $summit_ascent_ids)->pluck('photo'));
    }

    // ── training ────────────────────────────────────────────────────────────

    /**
     * Cover + step images of a training (stored as full URLs). A URL another
     * training or step still uses (copied workouts) is kept.
     */
    public static function training_files(int $training_id): void
    {
        $urls = DB::table('training_steps')->where('training_id', $training_id)->pluck('image_url')
            ->push(DB::table('trainings')->where('id', $training_id)->value('image_url'))
            ->filter()->unique();
        foreach ($urls as $url) {
            $shared = DB::table('trainings')->where('id', '!=', $training_id)->where('image_url', $url)->exists()
                || DB::table('training_steps')->where('training_id', '!=', $training_id)->where('image_url', $url)->exists();
            if (!$shared) {
                ImageControllService::delete_file_by_url($url);
            }
        }
    }
}
