<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Abstract\ImageControllService;
use Illuminate\Console\Command;

/**
 * One-off fix: before Nov 2026 a Google / Facebook sign-up stored the provider's photo
 * URL in users.image, but every page reads users.image as a file in
 * images/user_profil_img/ — those photos never showed. This downloads each one and
 * stores it like an upload; a URL that can't be fetched any more is cleared.
 * New sign-ups already store a file (SocialController). Safe to run again.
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

        $saved = $cleared = 0;
        foreach ($users as $user) {
            $url = str_starts_with($user->image, '//') ? 'https:' . $user->image : $user->image;
            if ($this->option('dry-run')) { $this->line("#{$user->id} {$url}"); continue; }

            $file = ImageControllService::image_from_url('images/user_profil_img/', $url, 3);
            // saveQuietly: no model events / updated_at bump for a data fix
            $user->forceFill(['image' => $file])->saveQuietly();
            $file ? $saved++ : $cleared++;
        }

        if (!$this->option('dry-run')) $this->info("saved {$saved}, cleared {$cleared} (photo no longer reachable)");
        return self::SUCCESS;
    }
}
