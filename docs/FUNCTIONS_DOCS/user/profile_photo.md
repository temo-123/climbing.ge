# Profile photo upload

A user's photo (`users.image`, file in `public/images/user_profil_img/`) is always a **square webp, at most 1080×1080**, shown round with `object-fit: cover`.

**Code:**
- Profile page: `user/items/user_options/UserOptionsComponent.vue` → `single_image/singleImageEditComponent.vue` with `crop_ratio_prop = 1:1`.
- Welcome questions (step 1): `user/items/preferences/WelcomeQuestionsComponent.vue` (`square_jpeg`, 600px square in the browser).
- Endpoint: `POST api/user/user_image_update/{user_id}` → `Api\User\UsersController@user_image_update`. Only your own photo (`user_id` must be you, else 403).
- Server: `ImageControllService::image_upload` / `image_update` with **resize mode 3**.
- Social sign-up photos: `ImageControllService::image_from_url(…, 3)` (see [profile_completion.md](profile_completion.md)).
- **Showing a photo:** always `profile_img(user.image)` from `resources/js/services/image/profileImage.js` — never `'/public/images/user_profil_img/' + image`.

## Google / Facebook photo

`users.image` is a file name, **or an https URL** of the provider's photo:
- **Sign-up** (`SocialController::provider_photo`): the photo is downloaded as a square file. If the download fails, the provider URL is stored so the photo still shows.
- **Each later social sign-in** (`fill_from_provider`): fills the photo only when it is **empty or still a URL** (URL → downloaded file). A photo the user uploaded is never replaced, and uploading a new one replaces the provider photo as usual.
- **Old accounts** (before Nov 2026 every social photo was stored as a URL): `php artisan app:import-social-avatars [--dry-run]` downloads them. A URL the provider answers 4xx for is cleared. On a timeout or network error the URL is kept, and you can rerun the command later.
- The frontend shows both forms through `profile_img()`. Before this fix only the admin "newest sign-ups" list understood URLs, so those photos were missing from the profile, navbar, climber cards, etc.

## Flow

1. Pick a photo. JPEG / PNG / GIF / WEBP only.
2. **Crop (browser):** if the photo isn't already ~square (±2 %), the cropper modal (`ImageCropperModal`, vue-advanced-cropper, 1:1 stencil) opens. Its result is capped at 1920px and re-encoded as JPEG 0.92. Browsers draw the photo upright, so the crop follows what the user sees.
3. **Compress (browser):** only files over 2 MB, to ≤ 1.5 MB / 1920px (`services/image/compressImage.js`). Keeps the aspect ratio.
4. **Server (mode 3):**
   - JPEGs are turned upright from their **EXIF Orientation** first (`apply_exif_orientation`). A phone photo that is already square and under 2 MB skips steps 2–3 and arrives raw, stored sideways with a "rotate" flag. Before this fix it was saved lying on its side.
   - A centred square is cropped and scaled to `min(1080, shorter side)`. It is **never upscaled**: a 600px photo stays 600px.
   - Saved as webp q80 under a new random name. The old file is deleted on replace.

## Resize modes (`ImageControllService::convertImageToWebp`)

| Mode | Result | Used by |
|---|---|---|
| 0 | as is | sector images |
| 1 | centred crop to 1920×1080 | events, summits, locale content (the default when no mode is passed) |
| 2 | fit inside 1920×1080, no crop | summit / route / MTP ascent photos, training |
| 3 | centred square ≤ 1080, no upscaling | **profile photos**, social sign-up photos |

EXIF orientation is applied to every JPEG upload, whatever the mode.

## Old 1920×1080 avatars

Photos saved before mode 3, and by the old admin `Admin\User\UsersController@user_image_update` (not routed, now also mode 3), were 1920×1080 strips. They show wide or stretched where an avatar isn't drawn with `object-fit: cover`.

`php artisan app:fix-profile-images [--dry-run]` (`app/Console/Commands/FixProfileImages.php`) re-crops every **non-square** photo referenced by `users.image` to a centred square ≤ 1080:
- it rewrites the file in place under the same name, so `users.image` doesn't change
- it writes to a temp file first, then swaps it in
- square photos and missing files are skipped, so it's safe to run again
