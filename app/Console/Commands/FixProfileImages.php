<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * One-off fix: profile photos saved before the square avatar mode (and by the old admin
 * path) were cropped to a 1920×1080 strip, so avatars showed wide / stretched wherever
 * they are not drawn with object-fit: cover. This re-crops every non-square photo in
 * images/user_profil_img/ to a centred square (at most 1080px), in place under the same
 * file name — users.image does not change. Square photos are left alone; safe to run again.
 *   php artisan app:fix-profile-images [--dry-run]
 */
class FixProfileImages extends Command
{
    protected $signature = 'app:fix-profile-images {--dry-run : only list what would change}';

    protected $description = 'Re-crop non-square profile photos (old 1920x1080 avatars) to a centred square';

    public function handle(): int
    {
        $dir = public_path('images/user_profil_img/');
        $files = User::whereNotNull('image')->where('image', '!=', '')
            ->where('image', 'not like', 'http%')->where('image', 'not like', '//%')
            ->pluck('image')->unique();

        $fixed = $skipped = $failed = 0;
        foreach ($files as $name) {
            $path = $dir . basename($name);
            $size = is_file($path) ? @getimagesize($path) : false;
            if (!$size) { $skipped++; continue; }
            [$w, $h] = $size;
            if ($w === $h) { $skipped++; continue; }

            $side = min(1080, $w, $h);
            $this->line("{$name}: {$w}×{$h} → {$side}×{$side}");
            if ($this->option('dry-run')) { $fixed++; continue; }

            $src = $this->load($path, $size[2]);
            if (!$src) { $failed++; $this->warn("  could not read {$name}"); continue; }

            // centred square of the shorter side, scaled to $side
            $crop = min($w, $h);
            $dst = imagecreatetruecolor($side, $side);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagecopyresampled($dst, $src, 0, 0, (int) (($w - $crop) / 2), (int) (($h - $crop) / 2), $side, $side, $crop, $crop);

            // write next to it first, then swap — a crash never leaves a half-written avatar
            $tmp = $path . '.tmp';
            $ok = match ($size[2]) {
                IMAGETYPE_JPEG => imagejpeg($dst, $tmp, 88),
                IMAGETYPE_PNG => imagepng($dst, $tmp),
                default => imagewebp($dst, $tmp, 80),
            };
            imagedestroy($src);
            imagedestroy($dst);
            if ($ok && rename($tmp, $path)) { $fixed++; } else { @unlink($tmp); $failed++; $this->warn("  could not write {$name}"); }
        }

        $verb = $this->option('dry-run') ? 'would fix' : 'fixed';
        $this->info("{$verb} {$fixed}, already square / missing {$skipped}, failed {$failed}");
        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function load(string $path, int $type)
    {
        return match ($type) {
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            default => false,
        };
    }
}
