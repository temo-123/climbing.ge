<?php

namespace App\Http\Controllers\Api\User\Admin\Guide;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Services\Abstract\ImageControllService;
use App\Services\CanvasService;
use App\Services\PermissionService;

use App\Models\Guide\Sector_local_image;
use App\Models\Guide\Sector_local_image_sector;
use App\Models\Guide\SectorLocalImagesJson;
use App\Models\Guide\SectorLocalImagesJsonSector;
use App\Models\Guide\Sector;
use Illuminate\Support\Facades\DB;

class SectorLocalImagesController extends Controller
{
    public function get_editing_sectors(Request $request)
    {
        if ($auth = PermissionService::authorize('sector_local_image', 'show')) return $auth;
        
        $sector_local_image = Sector_local_image::where("id", "=", $request->image_id)->firstOrFail();
        return $sector_local_image->sectors;
    }

    public function get_editing_locale_image($id)
    {
        if ($auth = PermissionService::authorize('sector_local_image', 'show')) return $auth;
        
        $sector_local_image = Sector_local_image::where("id", "=", $id)->firstOrFail();
        $sector_local_image_sectors = $sector_local_image->sectors;
        
        $data = [
            'sector_local_image'=>$sector_local_image,
            'sector_local_image_sectors'=>$sector_local_image_sectors,
        ];
        return $data;
    }

    public function add_sector_local_image(Request $request)
    {
        $auth = PermissionService::authorize('sector_local_image', 'add');
        if ($auth) return $auth;
        
        $new_sector_local_image = new Sector_local_image;

        $new_sector_local_image['title'] = $request['title'];

        if($request->hasFile('image')){
            // NOT the generic image_upload() — its fixed 1920x1080 crop +
            // quality=80 preset (meant for thumbnails/cover images) discarded
            // real rock/wall detail on a photo meant to be examined closely
            // as a climbing reference. See ImageControllService::image_upload_sized.
            $file_new_name = ImageControllService::image_upload_sized(
                'images/sector_local_img/', $request, 'image', 800 * 1024, 1500 * 1024
            );
            $new_sector_local_image['image'] = $file_new_name;
        }

        $new_sector_local_image -> save();

        $array = json_decode($request->image_sectors, true );
        foreach ($array as $image_sector) {
            $new_sector_local_image_sector = new Sector_local_image_sector;
            $new_sector_local_image_sector['image_id'] = $new_sector_local_image['id'];
            $new_sector_local_image_sector['sector_id'] = $image_sector['id'];
            $new_sector_local_image_sector -> save();
        }
    }

    public function get_for_editor($id)
    {
        if ($auth = PermissionService::authorize('sector_local_image', 'show')) return $auth;

        $image = Sector_local_image::with('allSectors')->findOrFail($id);
        $image->has_original = file_exists(public_path('images/sector_local_img/origin_img/' . $image->image));

        return [
            'image'   => $image,
            'sectors' => $image->allSectors,
            'layouts' => SectorLocalImagesJson::where('sector_local_image_id', $id)
                            ->with('sector')
                            ->get(),
        ];
    }

    public function save_canvas_data(Request $request, $image_id)
    {
        $auth = PermissionService::authorize('sector_local_image', 'edit');
        if ($auth) return $auth;

        $json            = $request->canvasData;
        $sectorId        = $request->sectorId;
        $editedImageData = $request->edited_image;
        $canvasWidth     = $request->canvas_width  ? (int) $request->canvas_width  : null;
        $canvasHeight    = $request->canvas_height ? (int) $request->canvas_height : null;
        // The background photo's own actual position + size within that view —
        // see the migration/CanvasManager comments for why this can't be
        // assumed to be (0,0) + the full view size.
        $bgLeft          = $request->bg_left;
        $bgTop           = $request->bg_top;
        $bgWidth         = $request->bg_width;
        $bgHeight        = $request->bg_height;

        if (!$sectorId) {
            return response()->json(['error' => 'sectorId is required'], 422);
        }

        $sectorLocalImage = Sector_local_image::findOrFail($image_id);
        $filename    = $sectorLocalImage->image;
        $hasOriginal = false;

        // Save composite image (background photo + all drawn strokes baked in)
        if ($filename && $editedImageData) {
            $originalDir  = public_path('images/sector_local_img/origin_img/');
            $editedPath   = public_path('images/sector_local_img/' . $filename);
            $originalPath = $originalDir . $filename;

            if (!is_dir($originalDir)) {
                mkdir($originalDir, 0775, true);
            }

            // Backup the clean original once — never overwrite it
            if (!file_exists($originalPath) && file_exists($editedPath)) {
                copy($editedPath, $originalPath);
            }

            // Overwrite main file with the composite (photo + strokes)
            $imageData = preg_replace('/^data:image\/\w+;base64,/', '', $editedImageData);
            file_put_contents($editedPath, base64_decode($imageData));
            $hasOriginal = file_exists($originalPath);

            // The filename never changes on re-save, so bump updated_at — the
            // admin "view" modal cache-busts the <img> src with it, otherwise
            // the browser keeps showing the pre-edit image it already cached.
            $sectorLocalImage->touch();
        }

        // Upsert by (sector_local_image_id, sector_id) — guarantees one record per sector,
        // prevents duplicates regardless of what layoutId the client sends.
        $jsonRecord = SectorLocalImagesJson::updateOrCreate(
            [
                'sector_local_image_id' => $image_id,
                'sector_id'             => $sectorId,
            ],
            [
                'json'          => $json,
                'canvas_width'  => $canvasWidth,
                'canvas_height' => $canvasHeight,
                'bg_left'       => $bgLeft,
                'bg_top'        => $bgTop,
                'bg_width'      => $bgWidth,
                'bg_height'     => $bgHeight,
            ]
        );

        return response()->json([
            'success'      => true,
            'layout_id'    => $jsonRecord->id,
            'has_original' => $hasOriginal,
        ]);
    }

    public function del_layout($layout_id)
    {
        $auth = PermissionService::authorize('sector_local_image', 'edit');
        if ($auth) return $auth;

        $layout = SectorLocalImagesJson::find($layout_id);
        if ($layout) $layout->delete();

        return response()->json(['success' => true]);
    }

    public function update_image(Request $request, $id)
    {
        $auth = PermissionService::authorize('sector_local_image', 'edit');
        if ($auth) return $auth;
        
        $editing_sector_local_image = Sector_local_image::where("id", "=", $id)->first();

        $editing_sector_local_image['title'] = $request['title'];

        if($request->hasFile('image')){
            // See add_sector_local_image() above for why this bypasses the
            // generic image_update()/image_upload() preset.
            //
            // This is a REPLACEMENT for a photo that may already have
            // sectors drawn on it, unlike a brand-new upload — read the
            // EXISTING file's own aspect ratio first (prefer the untouched
            // origin_img backup, since that's what admin-drawn rectangles'
            // bg_width/bg_height were actually computed against; the "main"
            // file may already be a re-baked composite at a slightly
            // different pixel size) and lock the new upload to match it, or
            // every existing rectangle/label would get stretched out of
            // proportion the next time this sector is opened (see
            // ImageControllService::cropToAspectRatio for the full why).
            $existingPath = public_path('images/sector_local_img/origin_img/' . $editing_sector_local_image->image);
            if (!file_exists($existingPath)) {
                $existingPath = public_path('images/sector_local_img/' . $editing_sector_local_image->image);
            }
            $lockAspectRatio = null;
            if (file_exists($existingPath)) {
                $dims = @getimagesize($existingPath);
                if ($dims && $dims[0] > 0 && $dims[1] > 0) {
                    $lockAspectRatio = $dims[0] / $dims[1];
                }
            }

            ImageControllService::image_delete('images/sector_local_img/', $editing_sector_local_image, 'image');
            $file_new_name = ImageControllService::image_upload_sized(
                'images/sector_local_img/', $request, 'image', 800 * 1024, 1500 * 1024, 3000, $lockAspectRatio
            );
            $editing_sector_local_image['image'] = $file_new_name;
        }

        $editing_sector_local_image -> save();

        $array = json_decode($request->image_sectors, true );

        foreach ($array as $image_sector) {
            // foreach ($variable as $key => $value) {
            //     # code...
            // }
            $item_count = Sector_local_image_sector::where("image_id", "=", $editing_sector_local_image['id'])->where("sector_id", "=", $image_sector['id'])->count();
            if($item_count == 0){
                $new_sector_local_image_sector = new Sector_local_image_sector;
                $new_sector_local_image_sector['image_id'] = $editing_sector_local_image['id'];
                $new_sector_local_image_sector['sector_id'] = $image_sector['id'];
                $new_sector_local_image_sector -> save();
            }
            else{

            }
        }

        // Lets the frontend know whether the photo itself was actually
        // replaced (and under what filename) so it can trigger an automatic
        // re-bake of any existing layouts/extra-drawing onto the new photo —
        // see rebakeAfterReplace.js. Previously returned nothing at all.
        return response()->json([
            'success' => true,
            'image'   => $editing_sector_local_image['image'],
        ]);
    }

    public function del_locale_image($id)
    {
        $auth = PermissionService::authorize('sector_local_image', 'del');
        if ($auth) return $auth;

        $this->deleteOneLocaleImage($id);
    }

    /**
     * Deletes a single sector local image along with its sector relations
     * and canvas drawing data. Extracted from del_locale_image so bulk_delete
     * can reuse the exact same cascade. Matches the original method's
     * behavior of not guarding against a missing image — bulk_delete checks
     * existence before calling this.
     */
    private function deleteOneLocaleImage($id)
    {
        $deleting_sector_local_images = Sector_local_image::where("id", "=", $id)->first();

        $image_sector_relations = Sector_local_image_sector::where("image_id", "=", $deleting_sector_local_images->id)->get();

        if (count($image_sector_relations) > 0) {
            foreach ($image_sector_relations as $image_sector_relation) {
                $image_sector_relation ->delete();
            }
        }

        CanvasService::deleteSectorLocalImageCanvasData($deleting_sector_local_images->id);

        ImageControllService::image_delete('images/sector_local_img/', $deleting_sector_local_images, 'image');

        $deleting_sector_local_images->delete();
    }

    public function bulk_delete(Request $request)
    {
        $auth = PermissionService::authorize('sector_local_image', 'del');
        if ($auth) return $auth;

        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        DB::transaction(function () use ($request) {
            foreach ($request->ids as $id) {
                if (!Sector_local_image::where('id', $id)->exists()) continue;
                $this->deleteOneLocaleImage($id);
            }
        });

        return response()->json(['success' => true, 'count' => count($request->ids)]);
    }

    public function del_image_sector_from_db(Request $request)
    {
        $auth = PermissionService::authorize('sector_local_image', 'edit');
        if ($auth) return $auth;

        $deleted_sector = Sector_local_image_sector::where("image_id", "=", $request->image_id)->where("sector_id", "=", $request->sector_id)->first();
        if (!$deleted_sector) {
            return response()->json(['success' => true]);
        }
        $deleted_sector->delete();

        return 'Deliting socsesful';
    }
}
