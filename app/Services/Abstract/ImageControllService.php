<?php

namespace App\Services\Abstract;

use Illuminate\Http\Request;

use Storage;
use Carbon\Carbon;
use App\Models\Article;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Intervention\Image\ImageManagerStatic as Image;

class ImageControllService
{
    /**
     * @param string $image_dir: image derectory from '/public/'
     * @param int $request:  HTTP request
     * @param int $form_value_id:  image value name in your form
     * @param int $resize:  Image resize action (defolt it null). 0 = no resize, 1 = resize + crop to 1920x1080, 2 = resize to fit inside 1920x1080 keeping original aspect ratio (no crop), 3 = resize + crop to a 1080x1080 square (avatars)
     *
     * This function deliting old image and upload new
     */
    public static function image_upload($image_dir, $request, $form_value_id, $resize = 1)
    {
        // https://therichpost.com/vue-laravel-image-upload/

        [$file_temp_path, $isOwnTempFile] = ImageControllService::resolveImageSource($request, $form_value_id);
        if (!$file_temp_path) {
            return null;
        }

        $new_name = ImageControllService::generate_image_name();
        $file_new_name = $new_name . '.webp';

        $converted = ImageControllService::convertImageToWebp($file_temp_path, public_path($image_dir . $file_new_name), 80, $resize);

        if ($isOwnTempFile) {
            @unlink($file_temp_path);
        }

        return $converted ? $file_new_name : null;
    }

    /**
     * Like image_upload(), but an ANIMATED GIF / animated WEBP is stored as-is (original
     * bytes, own extension) instead of being re-encoded — GD only decodes the first frame,
     * so image_upload() turned every animation into a still. Used for training workout
     * images (cover + step), where a looping GIF shows the movement. Static images keep
     * the normal webp conversion + resize.
     *
     * @return string|null the new file name (.gif / .webp), or null if nothing was uploaded
     */
    public static function animated_image_upload($image_dir, $request, $form_value_id, $resize = 2)
    {
        [$file_temp_path, $isOwnTempFile] = ImageControllService::resolveImageSource($request, $form_value_id);
        if (!$file_temp_path) {
            return null;
        }

        $ext = ImageControllService::animated_image_extension($file_temp_path);
        if ($ext === null) {
            if ($isOwnTempFile) {
                @unlink($file_temp_path);
            }
            return ImageControllService::image_upload($image_dir, $request, $form_value_id, $resize);
        }

        $dir = public_path($image_dir);
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
        }

        $file_new_name = ImageControllService::generate_image_name() . '.' . $ext;
        $copied = @copy($file_temp_path, $dir . $file_new_name);

        if ($isOwnTempFile) {
            @unlink($file_temp_path);
        }

        return $copied ? $file_new_name : null;
    }

    /**
     * 'gif' / 'webp' when the file is an animated GIF / animated WEBP (checked on the
     * bytes, not the client-sent name or mime), otherwise null.
     */
    public static function animated_image_extension(string $path): ?string
    {
        $bytes = @file_get_contents($path);
        if ($bytes === false || strlen($bytes) < 16) {
            return null;
        }

        if (str_starts_with($bytes, 'GIF87a') || str_starts_with($bytes, 'GIF89a')) {
            if (@getimagesize($path) === false) {
                return null;
            }
            // one Graphic Control Extension per frame — more than one = animation
            $frames = preg_match_all('#\x00\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $bytes);
            return $frames > 1 ? 'gif' : null;
        }

        // RIFF....WEBPVP8X with the animation flag (bit 1 of the VP8X flags byte)
        if (substr($bytes, 0, 4) === 'RIFF' && substr($bytes, 8, 4) === 'WEBP' && substr($bytes, 12, 4) === 'VP8X') {
            $flags = ord($bytes[20] ?? "\0");
            return ($flags & 0x02) && str_contains($bytes, 'ANMF') ? 'webp' : null;
        }

        return null;
    }

    /**
     * Downloads a remote image (e.g. a Google / Facebook profile photo) and stores it
     * like an upload: webp in $image_dir, same naming and resize modes as image_upload().
     * https only, ≤ 5 MB, must be an image. Returns the new file name, or null on any
     * problem (never throws — a missing photo must not break a sign-in).
     */
    public static function image_from_url($image_dir, ?string $url, $resize = 3): ?string
    {
        if (!$url || !preg_match('#^https://#i', $url)) return null;

        $tempPath = null;
        try {
            $res = \Illuminate\Support\Facades\Http::timeout(8)->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])->get($url);
            $type = strtolower((string) $res->header('Content-Type'));
            $body = $res->body();
            if (!$res->ok() || !str_starts_with($type, 'image/') || $body === '' || strlen($body) > 5 * 1024 * 1024) {
                return null;
            }

            $tempPath = tempnam(sys_get_temp_dir(), 'avt_');
            file_put_contents($tempPath, $body);
            if (@getimagesize($tempPath) === false) return null;

            $file_new_name = ImageControllService::generate_image_name() . '.webp';
            $converted = ImageControllService::convertImageToWebp($tempPath, public_path($image_dir . $file_new_name), 80, $resize);

            return $converted ? $file_new_name : null;
        } catch (\Throwable $e) {
            Log::warning('ImageControllService::image_from_url failed: ' . $e->getMessage());
            return null;
        } finally {
            if ($tempPath) @unlink($tempPath);
        }
    }

    /**
     * Resolves either a real multipart upload OR a base64 fallback field into a
     * temp file path. The mobile app now sends new images as base64 inside a
     * plain JSON body (e.g. "photo_base64" / "photo_ext") instead of multipart,
     * because some networks and on-device software (VPNs, firewalls, "security"
     * apps that proxy all app traffic to inspect it) reject or corrupt
     * multipart/form-data bodies specifically while leaving plain JSON/
     * urlencoded POSTs untouched. Device-confirmed case: an upload failed on
     * every attempt with the connection-level error
     * "multipart != application/x-www-form-urlencoded" — some interceptor
     * rejecting the Content-Type outright — while an identical plain-JSON
     * request from the same device always succeeded.
     *
     * @return array{0: ?string, 1: bool} [$tempPath, $isOwnTempFile] — the
     *         second element tells the caller whether it's safe/necessary to
     *         unlink $tempPath afterwards (true for our own base64-decoded
     *         file; false for Laravel's framework-managed upload tmp path).
     */
    private static function resolveImageSource($request, $form_value_id)
    {
        if ($request->hasFile($form_value_id)) {
            return [$request->file($form_value_id)->getPathName(), false];
        }

        $base64 = $request->input($form_value_id . '_base64');
        if (!$base64) {
            return [null, false];
        }

        $decoded = base64_decode($base64, true);
        if ($decoded === false) {
            Log::warning('ImageControllService: invalid base64 for ' . $form_value_id . '_base64');
            return [null, false];
        }

        $ext = preg_replace('/[^a-zA-Z0-9]/', '', $request->input($form_value_id . '_ext', 'jpg')) ?: 'jpg';
        $tempPath = tempnam(sys_get_temp_dir(), 'upl_') . '.' . $ext;
        file_put_contents($tempPath, $decoded);

        return [$tempPath, true];
    }

    /**
     * @param string $image_dir: image derectory from '/public/'
     * @param string $editing_model_value: updated model in copntroller
     * @param int $request:  HTTP request
     * @param int $form_value_id:  image value name in your form
     * @param int $db_value:  Database value name
     * @param int $resize:  Image resize action (defolt it null)
     * 
     * This function deliting old image and upload new
     */
    public static function image_update($image_dir, $editing_model_value, $request, $form_value_id, $db_value, $resize = 1)
    {
        if ($request->hasFile($form_value_id) || $request->filled($form_value_id . '_base64')){
            // delete old image
            ImageControllService::image_delete($image_dir, $editing_model_value, $db_value);

            // add new image
            return ImageControllService::image_upload($image_dir, $request, $form_value_id, $resize);
        }
    }

    /**
     * @param string $image_dir: image derectory from '/public/'
     * @param int $form_value_id:  image value name in your form
     * @param int $resize:  Image resize action (defolt it null)
     * 
     * this function uploading 1 file in files loop
     */
    public static function upload_loop_image($image_dir, $form_value_id, $resize = 1)
    {
        $new_name = ImageControllService::generate_image_name();
        $file_new_name = $new_name . '.webp';

        $file_temp_path = $form_value_id->getPathName();

        $converted = ImageControllService::convertImageToWebp($file_temp_path, public_path($image_dir . $file_new_name), 80, $resize);

        return $converted ? $file_new_name : null;
    }

    /**
     * @param string $image_dir: image derectory from '/public/'
     * @param string $editing_model_value: updated model in copntroller
     * @param int $db_value:  Database value name
     * 
     * This function delite image. it chech ./[dir] and ./[dir]/origin_img/ folder and delite file from this folders
     * If one of them is not exist it skip it
     */
    public static function image_delete($image_dir, $editing_model_value, $db_value)
    {
        ImageControllService::delete_file($image_dir, $editing_model_value->$db_value ?? null);
    }

    /**
     * Removes one stored image: the file itself ($dir/name — also covers animated
     * .gif uploads), its .webp version and the legacy origin_img/ copy. A missing
     * file is skipped. Empty names and external URLs (Google/Facebook avatars) are
     * ignored, and the name is reduced to its basename, so nothing outside $image_dir
     * can be touched.
     */
    public static function delete_file($image_dir, $file_name): void
    {
        $file_name = is_string($file_name) ? trim($file_name) : '';
        if ($file_name === '' || preg_match('#^(https?:)?//#i', $file_name)) {
            return;
        }
        $file_name = basename(str_replace('\\', '/', $file_name));
        if ($file_name === '' || $file_name === '.' || $file_name === '..') {
            return;
        }

        $dir = rtrim(ltrim((string) $image_dir, '/'), '/') . '/';
        $paths = array_unique([
            public_path($dir . $file_name),
            public_path($dir . pathinfo($file_name, PATHINFO_FILENAME) . '.webp'),
            public_path($dir . 'origin_img/' . $file_name),
        ]);
        // inside a DB transaction the files go only once it commits — a rolled-back
        // delete keeps its images; outside a transaction this runs right away
        \Illuminate\Support\Facades\DB::afterCommit(function () use ($paths) {
            foreach ($paths as $path) {
                if (is_file($path)) {
                    File::delete($path);
                }
            }
        });
    }

    /**
     * Same as delete_file() for a stored public URL such as training image_url
     * ("https://climbing.ge/images/training_img/x.webp"). Only files under public/images/
     * of this site are removed; other hosts are left alone.
     */
    public static function delete_file_by_url(?string $url): void
    {
        if (!$url) return;
        $host = parse_url($url, PHP_URL_HOST);
        if ($host && $host !== parse_url((string) config('app.url'), PHP_URL_HOST) && !str_ends_with($host, '.' . (string) parse_url((string) config('app.url'), PHP_URL_HOST)) && $host !== request()->getHost()) {
            return;
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (!preg_match('#^/?(images/[A-Za-z0-9_\-/]+/)([^/]+)$#', $path, $m) || str_contains($m[1], '..')) {
            return;
        }
        ImageControllService::delete_file($m[1], $m[2]);
    }

    private static function generate_image_name()
    {
        return date('Y-m-d-H-m-s-U').'{'.rand(1,1000000).'}';
    }

    /**
     * Decodes a GIF/JPEG/PNG/WEBP file into a GD image resource — extracted
     * out of convertImageToWebp() so image_upload_sized() (see below) can
     * decode the same range of source formats without duplicating this
     * format-detection switch.
     *
     * @param string $inputFile: relative or absolute path
     * @return resource|false the decoded GD image, or false if the type is
     *         unrecognized or GD failed to decode it (logged either way)
     */
    /**
     * Turns a JPEG upright according to its EXIF Orientation tag (1–8), like browsers and
     * phones display it. Without this a portrait phone photo was saved lying on its side.
     */
    private static function apply_exif_orientation($image, string $inputFile)
    {
        if (!function_exists('exif_read_data')) return $image;
        $exif = @exif_read_data($inputFile);
        $orientation = (int) ($exif['Orientation'] ?? 1);
        if ($orientation < 2 || $orientation > 8) return $image;

        // mirror first (2, 4, 5, 7), then rotate (GD rotates counter-clockwise)
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, in_array($orientation, [4, 5], true) ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $angle = [3 => 180, 4 => 0, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$orientation] ?? 0;
        if ($angle) {
            $rotated = imagerotate($image, $angle, 0);
            if ($rotated !== false) {
                imagedestroy($image);
                $image = $rotated;
            }
        }
        return $image;
    }

    private static function loadGdImage(string $inputFile)
    {
        $fileType = exif_imagetype($inputFile);

        switch ($fileType) {
            case IMAGETYPE_GIF:
                $image = imagecreatefromgif($inputFile);
                if ($image !== false) {
                    imagepalettetotruecolor($image);
                    imagealphablending($image, true);
                    imagesavealpha($image, true);
                }
                break;
            case IMAGETYPE_JPEG:
                $image = imagecreatefromjpeg($inputFile);
                // phone photos are stored sideways + an EXIF "rotate me" flag that GD ignores
                if ($image !== false) {
                    $image = ImageControllService::apply_exif_orientation($image, $inputFile);
                }
                break;
            case IMAGETYPE_PNG:
                $image = imagecreatefrompng($inputFile);
                if ($image !== false) {
                    imagepalettetotruecolor($image);
                    imagealphablending($image, true);
                    imagesavealpha($image, true);
                }
                break;
            case IMAGETYPE_WEBP:
                $image = imagecreatefromwebp($inputFile);
                if ($image !== false) {
                    imagesavealpha($image, true);
                }
                break;
            default:
                Log::warning('ImageControllService: unrecognized image type, conversion skipped', [
                    'inputFile' => $inputFile,
                    'exif_imagetype' => $fileType,
                ]);
                return false;
        }

        if ($image === false) {
            Log::warning('ImageControllService: GD failed to decode image', [
                'inputFile' => $inputFile,
                'exif_imagetype' => $fileType,
            ]);
            return false;
        }

        return $image;
    }

    /**
     * @param string $image_dir: image derectory from '/public/'
     * @param int $request:  HTTP request
     * @param int $form_value_id:  image value name in your form
     * @param int $minBytes:  lower bound of the target output file size
     * @param int $maxBytes:  upper bound of the target output file size
     * @param int $maxDimension:  longest-side cap in px — the source is
     *        downscaled to fit (never upscaled) so a genuinely small source
     *        photo isn't blown up past its own real detail
     * @param float|null $lockAspectRatio:  width/height of an EXISTING photo
     *        this upload is replacing, if any (see cropToAspectRatio) — pass
     *        null for a brand-new upload with nothing drawn on it yet
     *
     * Uploads an image WITHOUT the generic image_upload()'s fixed 1920x1080
     * crop/quality=80 preset — for photos meant to be examined closely as a
     * climbing reference (a sector/area overview shot, say), that preset
     * discarded real detail regardless of how large/sharp the original
     * upload was. Binary-searches the WEBP quality so the final file size
     * lands inside [$minBytes, $maxBytes] instead of a single fixed quality
     * that swings wildly in size depending on how much detail/noise the
     * photo has (see resources/js/services/canvas/imageSizing.js's
     * canvasToJpegSized for the identical algorithm used client-side when
     * baking a composite from this same image).
     *
     * @return string|null the new filename (always .webp), or null if the
     *         request carried no image / decoding failed
     */
    public static function image_upload_sized($image_dir, $request, $form_value_id, $minBytes, $maxBytes, $maxDimension = 3000, $lockAspectRatio = null)
    {
        [$file_temp_path, $isOwnTempFile] = ImageControllService::resolveImageSource($request, $form_value_id);
        if (!$file_temp_path) {
            return null;
        }

        $image = ImageControllService::loadGdImage($file_temp_path);
        if ($isOwnTempFile) {
            @unlink($file_temp_path);
        }
        if ($image === false) {
            return null;
        }

        if ($lockAspectRatio) {
            $image = ImageControllService::cropToAspectRatio($image, $lockAspectRatio);
        }

        $current_width  = imagesx($image);
        $current_height = imagesy($image);
        $longest = max($current_width, $current_height);
        if ($longest > $maxDimension) {
            $scale     = $maxDimension / $longest;
            $newWidth  = max(1, (int) round($current_width * $scale));
            $newHeight = max(1, (int) round($current_height * $scale));
            $resized = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $current_width, $current_height);
            imagedestroy($image);
            $image = $resized;
        }

        $bytes = ImageControllService::encodeWebpSized($image, $minBytes, $maxBytes);
        imagedestroy($image);

        $new_name      = ImageControllService::generate_image_name();
        $file_new_name = $new_name . '.webp';
        $dir = public_path($image_dir);
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($dir . $file_new_name, $bytes);

        return $file_new_name;
    }

    /**
     * Centered-crops a decoded GD image to match a target width/height
     * ratio, without resizing (the crop region is copied at 1:1 — the
     * caller's own fit-inside-maxDimension step handles final scaling).
     *
     * Why this exists: a sector/area-overview photo has admin-drawn
     * rectangles/labels whose saved positions are computed against that
     * SPECIFIC image's own bg_width/bg_height (see
     * CanvasHandlers.vue's _rescaleToCurrentBackground). Replacing the photo
     * with one of a DIFFERENT aspect ratio changes that width/height
     * relationship, and _rescaleToCurrentBackground reacts by scaling X and
     * Y by DIFFERENT factors to force-fit the old drawing onto the new
     * shape — visibly stretching every existing rectangle/label out of
     * proportion ("the drawing proportion crashed") even though nothing was
     * touched in the editor. Cropping a REPLACEMENT photo to the SAME ratio
     * as the one it's replacing keeps that scale uniform, so existing
     * drawings stay aligned.
     *
     * @param resource $image
     * @param float $targetRatio width / height to crop to
     * @return resource the cropped image (or the original, untouched, if it
     *         already matches closely enough)
     */
    private static function cropToAspectRatio($image, $targetRatio)
    {
        if (!$targetRatio || $targetRatio <= 0) {
            return $image;
        }

        $current_width  = imagesx($image);
        $current_height = imagesy($image);
        $currentRatio = $current_width / $current_height;

        if (abs($currentRatio - $targetRatio) < 0.005) {
            return $image;
        }

        if ($currentRatio > $targetRatio) {
            // Source is relatively WIDER than the target — crop the sides.
            $newWidth  = max(1, (int) round($current_height * $targetRatio));
            $newHeight = $current_height;
            $srcX = (int) (($current_width - $newWidth) / 2);
            $srcY = 0;
        } else {
            // Source is relatively TALLER than the target — crop top/bottom.
            $newWidth  = $current_width;
            $newHeight = max(1, (int) round($current_width / $targetRatio));
            $srcX = 0;
            $srcY = (int) (($current_height - $newHeight) / 2);
        }

        $cropped = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($cropped, false);
        imagesavealpha($cropped, true);
        imagecopyresampled($cropped, $image, 0, 0, $srcX, $srcY, $newWidth, $newHeight, $newWidth, $newHeight);
        imagedestroy($image);

        return $cropped;
    }

    /**
     * Binary-searches WEBP quality (1-95) for a decoded GD image so the
     * encoded byte size lands inside [$minBytes, $maxBytes] — mirrors
     * resources/js/services/canvas/imageSizing.js's canvasToJpegSized.
     * Encodes into an in-memory output buffer (imagewebp's $to=null form)
     * rather than a temp file, since this runs several times per upload.
     *
     * @param resource $image
     * @return string the best-achieved encoded bytes (may fall outside the
     *         range for a source image whose own content can't be
     *         compressed/inflated into it, e.g. an already near-flat photo)
     */
    private static function encodeWebpSized($image, $minBytes, $maxBytes, $maxIterations = 8)
    {
        $encode = function (int $quality) use ($image) {
            ob_start();
            imagewebp($image, null, $quality);
            return ob_get_clean();
        };

        $lo = 5; $hi = 95;
        $best = null; $bestDist = PHP_INT_MAX;
        for ($i = 0; $i < $maxIterations && $lo <= $hi; $i++) {
            $mid   = (int) round(($lo + $hi) / 2);
            $bytes = $encode($mid);
            $size  = strlen($bytes);
            $dist  = $size < $minBytes ? ($minBytes - $size) : ($size > $maxBytes ? ($size - $maxBytes) : 0);
            if ($dist < $bestDist) {
                $bestDist = $dist;
                $best = $bytes;
            }
            if ($dist === 0) break;
            if ($size > $maxBytes) { $hi = $mid - 1; } else { $lo = $mid + 1; }
        }

        return $best ?? $encode(85);
    }

    /**
     * @param string $inputFile: relative or absolute path
     * @param string $outputFile: relative or absolute path
     * @param int $quality of output: 0 is worst, 100 is best
     * @return bool true if the image was decoded and written, false if the type was unrecognized or decoding failed
     *
     * exemple -> convertImageToWebp('/home/paul/image.gif', 'image.webp', 90);
     */
    private static function convertImageToWebp(string $inputFile, string $outputFile, int $quality = 80, int $resize = 1): bool
    {
        $dir = dirname($outputFile);
        if (!file_exists($dir)) {
            mkdir($dir, 0755, true);
        }

        $image = ImageControllService::loadGdImage($inputFile);
        if ($image === false) {
            return false;
        }

        if ($resize == 1) {
            ImageControllService::resize_image($image, $outputFile, $quality, 1920, 1080, true);
        } elseif ($resize == 2) {
            ImageControllService::resize_image($image, $outputFile, $quality, 1920, 1080, false);
        } elseif ($resize == 3) {
            // square avatar: centred square crop, at most 1080px — never blown up past the
            // photo's own size (a 600px photo stays 600px instead of a blurry 1080)
            $side = min(1080, imagesx($image), imagesy($image));
            ImageControllService::resize_image($image, $outputFile, $quality, $side, $side, true);
        } else {
            imagewebp($image, $outputFile, $quality);
        }

        imagedestroy($image);

        return true;
    }


    /**
     * @param resource $image: GD image resource
     * @param string $destination_file: relative or absolute path
     * @param int $quality of output: 0 is worst, 100 is best
     * @return void
     *
     * exemple -> resize_image($image,'dst_image.webp',75);
     * https://honarsystems.com/php-resize-image/
     */
    private static function resize_image($image, $destination_file, $quality = 80, $width = 1920, $height = 1080, $crop = TRUE)
    {
        $current_width = imagesx($image);
        $current_height = imagesy($image);
        $rate = $current_width / $current_height;

        $src_x = 0;
        $src_y = 0;
        $src_width = $current_width;
        $src_height = $current_height;

        if ($crop) {
            // Crop a centered rectangle matching the target aspect ratio, then scale it to fit.
            if ($rate > $width / $height) {
                $src_width = ceil($current_height * ($width / $height));
                $src_x = (int) (($current_width - $src_width) / 2);
            } else {
                $src_height = ceil($current_width * ($height / $width));
                $src_y = (int) (($current_height - $src_height) / 2);
            }
            $newwidth = $width;
            $newheight = $height;
        } else {
            if ($width/$height > $rate) {
                $newwidth = $height*$rate;
                $newheight = $height;
            } else {
                $newheight = $width/$rate;
                $newwidth = $width;
            }
        }
        $src_file = $image;
        $dst_file = imagecreatetruecolor($newwidth, $newheight);
        imagealphablending($dst_file, false);
        imagesavealpha($dst_file, true);
        imagecopyresampled($dst_file, $src_file, 0, 0, $src_x, $src_y, $newwidth, $newheight, $src_width, $src_height);

        imagewebp($dst_file, $destination_file, $quality);
        imagedestroy($dst_file);
    }
}