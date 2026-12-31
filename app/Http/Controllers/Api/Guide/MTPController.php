<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Guide\Sector;
use App\Models\Guide\Route;
use App\Models\Guide\Mtp;
use App\Models\Guide\Mtp_pitch;
use App\Models\Guide\MtpPitchJson;

use Validator;

class MTPController extends Controller
{
    public function index()
    {
        return MTP::latest('id')->get();
    }

    public function get_mtps_for_forum($sector_id)
    {
        return MTP::where('sector_id','=', $sector_id)->get();
    }

    public function get_mtp_for_modal(Request $request)
    {
        $mtp = Mtp::with('review')->where('id', strip_tags($request->mtp_id))->firstOrFail();
        $mtp_pitchs = $mtp->pitchs()->with(['json.pitch'])->orderBy('num')->get();

        // Attach sector image filename to each pitch's json relation
        $mtp_pitchs->each(function($pitch) {
            if ($pitch->json && $pitch->json->sector_image_id) {
                $img = \App\Models\Guide\Sector_image::find($pitch->json->sector_image_id);
                if ($img) {
                    $pitch->json->sector_image_filename = $img->image;
                    // has_original isn't a stored column — it must be computed here the
                    // same way every other controller serving this flag does (see
                    // SectorController/RouteController). Reading $img->has_original
                    // directly always returned null → false, so the public modal never
                    // used the clean origin_img backup and instead showed the composite
                    // (strokes already baked in) UNDERNEATH the live vector overlay too —
                    // double-rendered and, since it wasn't the origin_img, wrongly scaled.
                    $pitch->json->has_original = file_exists(public_path('images/sector_img/origin_img/' . $img->image));
                }
            }
        });

        $published_reviews = $mtp->review->where('published', 1);
        $reviews_count = $published_reviews->count();
        $reviews_stars = $reviews_count > 0 ? round($published_reviews->avg('stars'), 1) : null;

        return [
            'mtp'           => $mtp,
            'mtp_pitchs'    => $mtp_pitchs,
            'reviews_count' => $reviews_count,
            'reviews_stars' => $reviews_stars,
            'ascents_count' => $mtp->ascents()->count(),
        ];
    }

}
