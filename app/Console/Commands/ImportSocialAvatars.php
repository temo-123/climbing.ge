<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Abstract\ImageControllService;
use Illuminate\Console\Command;

/**
 * One-off fix: before Nov 2026 a Google / Facebook sign-up stored the provider's photo
 * URL in users.image, but every page reads users.image as a file in
 * images/user_profil_img/ — those photos never showed. This downloads each one and
 * stores it like an upload. A URL the provider says is gone (4xx) is cleared; one that
 * fails for another reason (timeout, network) is kept — the pages show provider URLs too
 * (resources/js/services/image/profileImage.js) — so a rerun can try it again.
 * New sign-ups store a file, or the URL when the download failed (SocialController).
 * Safe to run again.
 *   php artisan app:import-social-avatars [--dry-run]
 */
class ImportSocialAvatars extends Command
{
    protected $signature = 'app:import-social-avatars {--dry-run : only list what would change}';

    protected $description = 'Download profile photos that are stored as provider URLs into images/user_profil_img/';

    public function handle(): int
    {
        $users = User::where('image', 'like', 'http%')->orWhere('image', 'like', '//%')->get(['id', 'image']);
        $this->info($users->count() . ' account(s) with a URL as profile photo');

        $saved = $cleared = $kept = 0;
        foreach ($users as $user) {
            $url = str_starts_with($user->image, '//') ? 'https:' . $user->image : $user->image;
            if ($this->option('dry-run')) { $this->line("#{$user->id} {$url}"); continue; }

            $file = ImageControllService::image_from_url('images/user_profil_img/', $url, 3);
            if (!$file && !$this->is_gone($url)) { $kept++; $this->warn("#{$user->id} kept (download failed, URL still answers)"); continue; }
            // saveQuietly: no model events / updated_at bump for a data fix
            $user->forceFill(['image' => $file])->saveQuietly();
            $file ? $saved++ : $cleared++;
        }

        if (!$this->option('dry-run')) $this->info("saved {$saved}, cleared {$cleared} (photo gone), kept {$kept} (try again later)");
        return self::SUCCESS;
    }

    /** The provider answers 4xx (deleted / expired photo) → nothing left to show. */
    private function is_gone(string $url): bool
    {
        try {
            $status = \Illuminate\Support\Facades\Http::timeout(8)->get($url)->status();
            return $status >= 400 && $status < 500;
        } catch (\Throwable $e) {
            return false;   // network trouble — keep it
        }
    }
}
