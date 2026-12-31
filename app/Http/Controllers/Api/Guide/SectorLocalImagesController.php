<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Services\Abstract\ImageControllService;

use App\Models\Guide\Sector_local_image;
use App\Models\Guide\SectorLocalImagesJson;

class SectorLocalImagesController extends Controller
{
    public function get_all_sector_local_images()
    {
        return Sector_local_image::latest('id')->get();
    }

    public function get_sector_local_img_for_modal($id)
    {
        $sector_local_image = Sector_local_image::where("id", "=", $id)->firstOrFail();

        $data = [
            "image"   => $sector_local_image,
            "sectors" => $sector_local_image->sectors,
            "layouts" => SectorLocalImagesJson::where('sector_local_image_id', $id)
                            ->with('sector')
                            ->get(),
        ];

        return $data;
    }

    public function get_layout($layout_id)
    {
        $layout = SectorLocalImagesJson::with('sector')->find($layout_id);
        return response()->json(['layout' => $layout]);
    }

    public function get_layouts($sector_local_image_id)
    {
        $layouts = SectorLocalImagesJson::where('sector_local_image_id', $sector_local_image_id)
            ->with('sector')
            ->get();
        return response()->json(['layouts' => $layouts]);
    }
}
