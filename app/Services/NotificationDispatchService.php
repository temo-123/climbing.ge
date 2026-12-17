<?php

namespace App\Services;

use App\Models\User;
use App\Models\User\ContentNotificationLog;
use App\Jobs\UserNotifications;

use App\Services\Notifications\ContentResolverInterface;
use App\Services\Notifications\Resolvers\ArticleResolver;
use App\Services\Notifications\Resolvers\SectorResolver;
use App\Services\Notifications\Resolvers\MountResolver;
use App\Services\Notifications\Resolvers\ProductResolver;
use App\Services\Notifications\Resolvers\ServiceResolver;
use App\Services\Notifications\Resolvers\TourResolver;
use App\Services\Notifications\Resolvers\PostResolver;
use App\Services\Notifications\Resolvers\SummitResolver;
use App\Services\Notifications\Resolvers\FilmResolver;

use App\Models\Guide\Article;
use App\Models\Guide\Sector;
use App\Models\Guide\Mount;
use App\Models\Shop\Product;
use App\Models\Shop\Service;
use App\Models\Shop\Tour;
use App\Models\Blog\Post;
use App\Models\Summit\Summit;
use App\Models\Films\Film;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class NotificationDispatchService
{
    private const RESOLVERS = [
        Article::class => ArticleResolver::class,
        Sector::class  => SectorResolver::class,
        Mount::class   => MountResolver::class,
        Product::class => ProductResolver::class,
        Service::class => ServiceResolver::class,
        Tour::class    => TourResolver::class,
        Post::class    => PostResolver::class,
        Summit::class  => SummitResolver::class,
        Film::class    => FilmResolver::class,
    ];

    public static function resolverFor(string $modelClass): ?ContentResolverInterface
    {
        $resolverClass = self::RESOLVERS[$modelClass] ?? null;
        return $resolverClass ? new $resolverClass() : null;
    }

    public static function usersWithPreference(string $preferenceKey): Collection
    {
        return User::whereHas('notification_list', function ($q) use ($preferenceKey) {
            $q->where('notification_type->' . $preferenceKey, true);
        })->get();
    }

    /**
     * $bypassDedup: still logs (best-effort, insertOrIgnore) for analytics, but always
     * dispatches the email regardless of whether a row already existed for this
     * (user, item, key). Used for the admin's explicit "notify subscribers about
     * this update" checkbox — a deliberate per-save action should always go out,
     * unlike the standard once-ever-per-item guard.
     */
    public static function sendOnce(User $user, Model $notifiable, string $notificationKey, string $url, string $subject, string $text, bool $bypassDedup = false): bool
    {
        // "turn off all notification e-mails" (docs/FUNCTIONS_DOCS/user/notification_mute.md)
        if (NotificationPreferenceService::is_muted($user)) {
            return false;
        }

        $inserted = ContentNotificationLog::insertOrIgnore([[
            'user_id' => $user->id,
            'notifiable_type' => get_class($notifiable),
            'notifiable_id' => $notifiable->id,
            'notification_key' => $notificationKey,
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]]);

        if ($inserted === 0 && !$bypassDedup) {
            return false;
        }

        // product mails (new product, a favourite changed): the product card with photo + price
        $extra = [];
        if ($notifiable instanceof Product) {
            try {
                $extra['product'] = MailProductService::product_card($notifiable, null, $user->lang === 'ka' ? 'ka' : 'us', 'utm_source=climbing_email&utm_medium=email&utm_campaign=' . $notificationKey);
            } catch (\Throwable $e) {
                report($e);   // a broken card never stops the mail
            }
        }
        // tour mails (new tour, a tour changed): the tour card with photo + "from" price
        if ($notifiable instanceof Tour) {
            try {
                $extra['tour'] = MailTourService::card($notifiable, $user->lang === 'ka' ? 'ka' : 'us', 'utm_source=climbing_email&utm_medium=email&utm_campaign=' . $notificationKey);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        UserNotifications::dispatch($url, $text, $subject, $user->email, $extra)->onQueue('emails');

        return true;
    }

    /**
     * $force: bypasses the once-ever-per-item dedup (see sendOnce()). Automatic calls
     * (the draft→published transition) leave this false — nothing to dedupe against
     * yet. An admin explicitly choosing "notify as new content" on an already-published
     * item's edit form passes true, to deliberately re-announce it even to users who
     * were already sent the original new_content email.
     */
    public static function notifyNewContent(string $modelClass, int $id, bool $force = false, bool $productReady = false): void
    {
        // Products are announced only once they can be bought (option + photo + price +
        // stock): publishing marks them pending, app:announce-new-products sends the mail
        // and calls back here with $productReady. docs/FUNCTIONS_DOCS/shop/new_product_mail.md
        if ($modelClass === Product::class && !$productReady) {
            ProductAnnounceService::defer($id, $force);
            return;
        }

        $resolver = self::resolverFor($modelClass);
        if (!$resolver) {
            return;
        }

        $model = $modelClass::find($id);
        if (!$model) {
            return;
        }

        $preferenceKey = $resolver->preferenceKey($model);
        if ($preferenceKey === null) {
            return;
        }

        foreach (self::usersWithPreference($preferenceKey) as $user) {
            $locale = $user->lang === 'ka' ? 'ka' : 'us';
            $title = $resolver->title($model, $locale);

            self::sendOnce(
                $user,
                $model,
                'new_content',
                $resolver->url($model),
                $title,
                self::buildNewContentText($title, $locale),
                $force
            );
        }

        if ($resolver->favoriteModelClass()) {
            self::notifyFavoritersOfPublish($modelClass, $id, $force);
        }
    }

    public static function notifyFavoritersOfPublish(string $modelClass, int $id, bool $force = false): void
    {
        $resolver = self::resolverFor($modelClass);
        if (!$resolver || !$resolver->favoriteModelClass()) {
            return;
        }

        $model = $modelClass::find($id);
        if (!$model) {
            return;
        }

        $favoriteModelClass = $resolver->favoriteModelClass();
        $favoriteForeignKey = $resolver->favoriteForeignKey();

        $favorites = $favoriteModelClass::where($favoriteForeignKey, $id)->get();

        foreach ($favorites as $favorite) {
            $user = User::find($favorite->user_id);
            if (!$user) {
                continue;
            }

            $locale = $user->lang === 'ka' ? 'ka' : 'us';
            $title = $resolver->title($model, $locale);

            self::sendOnce(
                $user,
                $model,
                'favorite_publish',
                $resolver->url($model),
                $title,
                self::buildFavoriteText($title, $locale),
                $force
            );
        }
    }

    /**
     * $force: bypasses the once-ever-per-item dedup (see sendOnce()). This is the only
     * path that ever fires an update notification — it's driven exclusively by the
     * admin's explicit "notify subscribers about this update" checkbox on the edit
     * form, so $force should always be true in practice; there is no automatic/silent
     * trigger for edits to already-published content.
     */
    public static function notifyContentUpdated(string $modelClass, int $id, bool $force = false): void
    {
        $resolver = self::resolverFor($modelClass);
        if (!$resolver) {
            return;
        }

        $model = $modelClass::find($id);
        if (!$model) {
            return;
        }

        $preferenceKey = $resolver->updatePreferenceKey($model);
        if ($preferenceKey === null) {
            return;
        }

        foreach (self::usersWithPreference($preferenceKey) as $user) {
            $locale = $user->lang === 'ka' ? 'ka' : 'us';
            $title = $resolver->title($model, $locale);

            self::sendOnce(
                $user,
                $model,
                'content_updated',
                $resolver->url($model),
                $title,
                self::buildUpdatedContentText($title, $locale),
                $force
            );
        }

        if ($resolver->favoriteModelClass()) {
            self::notifyFavoritersOfUpdate($modelClass, $id, $force);
        }
    }

    public static function notifyFavoritersOfUpdate(string $modelClass, int $id, bool $force = false): void
    {
        $resolver = self::resolverFor($modelClass);
        if (!$resolver || !$resolver->favoriteModelClass()) {
            return;
        }

        $model = $modelClass::find($id);
        if (!$model) {
            return;
        }

        $favoriteModelClass = $resolver->favoriteModelClass();
        $favoriteForeignKey = $resolver->favoriteForeignKey();

        $favorites = $favoriteModelClass::where($favoriteForeignKey, $id)->get();

        foreach ($favorites as $favorite) {
            $user = User::find($favorite->user_id);
            if (!$user) {
                continue;
            }

            $locale = $user->lang === 'ka' ? 'ka' : 'us';
            $title = $resolver->title($model, $locale);

            self::sendOnce(
                $user,
                $model,
                'favorite_updated',
                $resolver->url($model),
                $title,
                self::buildFavoriteUpdatedText($title, $locale),
                $force
            );
        }
    }

    /**
     * Manual admin send (Notifications tab → "Send mail notification" modal,
     * docs/FUNCTIONS_DOCS/user/send_mail_notification.md).
     * Same audience as the automatic triggers — users with the category preference
     * plus users who favorited the item — but each user gets ONE mail (a favoriter
     * gets the personal "your favorite" text). Muted users are left out of the list.
     *
     * $mode: 'new' (announce as new content) | 'update' (announce an update).
     * Returns null when the model / resolver / preference doesn't exist.
     */
    public static function manualPlan(string $modelClass, int $id, string $mode): ?array
    {
        $resolver = self::resolverFor($modelClass);
        $model = $resolver ? $modelClass::find($id) : null;
        if (!$model) {
            return null;
        }

        $isUpdate = $mode === 'update';
        $preferenceKey = $isUpdate ? $resolver->updatePreferenceKey($model) : $resolver->preferenceKey($model);

        $mutedIds = self::mutedUserIds();
        $recipients = [];   // user_id => ['user' => User, 'favorite' => bool]

        if ($preferenceKey !== null) {
            foreach (self::usersWithPreference($preferenceKey) as $user) {
                $recipients[$user->id] = ['user' => $user, 'favorite' => false];
            }
        }

        if ($resolver->favoriteModelClass()) {
            $favoriteUserIds = $resolver->favoriteModelClass()::where($resolver->favoriteForeignKey(), $id)->pluck('user_id');
            foreach (User::whereIn('id', $favoriteUserIds)->get() as $user) {
                $recipients[$user->id] = ['user' => $user, 'favorite' => true];
            }
        }

        $recipients = array_diff_key($recipients, array_flip($mutedIds));

        return [
            'model' => $model,
            'resolver' => $resolver,
            'is_update' => $isUpdate,
            'title' => $resolver->title($model, 'us') ?: ($model->url_title ?? $model->name ?? ('#' . $model->id)),
            'url' => $resolver->url($model),
            'recipients' => $recipients,
        ];
    }

    /** Sends a manualPlan(); returns the number of mails queued. */
    public static function sendManualPlan(array $plan): int
    {
        $sent = 0;
        foreach ($plan['recipients'] as $row) {
            $user = $row['user'];
            $locale = $user->lang === 'ka' ? 'ka' : 'us';
            $title = $plan['resolver']->title($plan['model'], $locale) ?: $plan['title'];

            if ($row['favorite']) {
                $key = $plan['is_update'] ? 'favorite_updated' : 'favorite_publish';
                $text = $plan['is_update'] ? self::buildFavoriteUpdatedText($title, $locale) : self::buildFavoriteText($title, $locale);
            } else {
                $key = $plan['is_update'] ? 'content_updated' : 'new_content';
                $text = $plan['is_update'] ? self::buildUpdatedContentText($title, $locale) : self::buildNewContentText($title, $locale);
            }

            if (self::sendOnce($user, $plan['model'], $key, $plan['url'], $title, $text, true)) {
                $sent++;
            }
        }
        return $sent;
    }

    /** ids of users who turned off all notification mail */
    public static function mutedUserIds(): array
    {
        return \Illuminate\Support\Facades\DB::table('user_notifications')
            ->where('notification_type->' . NotificationPreferenceService::KEY, true)
            ->pluck('user_id')
            ->all();
    }

    private static function buildNewContentText(string $title, string $locale): string
    {
        if ($locale === 'ka') {
            return 'ახალი კონტენტი დაემატა climbing.ge-ზე: (' . $title . '). ეწვიეთ გვერდს მეტის გასაგებად.';
        }

        return 'New content was just added on climbing.ge: (' . $title . '). Visit the page to find out more.';
    }

    private static function buildFavoriteText(string $title, string $locale): string
    {
        if ($locale === 'ka') {
            return 'თქვენი რჩეული გვერდი განახლდა climbing.ge-ზე: (' . $title . '). ეწვიეთ გვერდს სიახლის სანახავად.';
        }

        return 'One of your favorites was just updated on climbing.ge: (' . $title . '). Visit the page to see what is new.';
    }

    private static function buildUpdatedContentText(string $title, string $locale): string
    {
        if ($locale === 'ka') {
            return 'კონტენტი განახლდა climbing.ge-ზე: (' . $title . '). ეწვიეთ გვერდს ცვლილებების სანახავად.';
        }

        return 'Content was just updated on climbing.ge: (' . $title . '). Visit the page to see what changed.';
    }

    private static function buildFavoriteUpdatedText(string $title, string $locale): string
    {
        if ($locale === 'ka') {
            return 'თქვენი რჩეული გვერდი შეიცვალა climbing.ge-ზე: (' . $title . '). ეწვიეთ გვერდს ცვლილებების სანახავად.';
        }

        return 'One of your favorites was just edited on climbing.ge: (' . $title . '). Visit the page to see what changed.';
    }
}
