<?php

namespace App\Http\Controllers\Api\User\Admin\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Guide\Article;
use App\Models\Guide\Sector;
use App\Models\Guide\Mount;
use App\Models\Guide\Event;
use App\Models\Guide\Interested_event;
use App\Models\Shop\Product;
use App\Models\Shop\Service;
use App\Models\Shop\Tour;
use App\Models\Blog\Post;
use App\Models\Summit\Summit;
use App\Models\Films\Film;
use App\Models\User;

use App\Services\PermissionService;
use App\Services\NotificationDispatchService;

/**
 * Admin "Send mail notification" modal (Users → Notifications tab).
 * Flow: category → item → (new | update) → preview → send.
 * "special" is a separate mode: an important announcement to every user.
 * See docs/FUNCTIONS_DOCS/user/send_mail_notification.md
 */
class UserNotificationsController extends Controller
{
    // category => [model class, article category (Article only)]
    const CATEGORIES = [
        'outdoor'   => [Article::class, 'outdoor'],
        'indoor'    => [Article::class, 'indoor'],
        'ice'       => [Article::class, 'ice'],
        'tech_tip'  => [Article::class, 'tech_tip'],
        'news'      => [Article::class, 'news'],
        'sector'    => [Sector::class, null],
        'mount'     => [Mount::class, null],
        'summit'    => [Summit::class, null],
        'product'   => [Product::class, null],
        'service'   => [Service::class, null],
        'tour'      => [Tour::class, null],
        'blog_post' => [Post::class, null],
        'film'      => [Film::class, null],
        'event'     => [Event::class, null],     // no resolver — interested users only
        'special'   => [Article::class, 'special'], // announcement to everyone
    ];

    /** Items of a category for the modal's select: [{id, title, live, date}] newest first, live first. */
    public function get_notification_items(Request $request)
    {
        $auth = PermissionService::authorize('user_notification', 'add');
        if ($auth) return $auth;

        $config = self::CATEGORIES[$request->category] ?? null;
        if (!$config) return response()->json(['error' => 'Unknown category.'], 422);

        [$class, $article_category] = $config;
        $query = $class::query()->latest('id');
        if ($article_category) $query->where('category', $article_category);
        if ($class === Event::class) $query->where('category', 'event');

        $resolver = NotificationDispatchService::resolverFor($class);

        $items = $query->get()->map(function ($model) use ($class, $resolver) {
            if ($class === Event::class) {
                $title = $model->us_event->title ?? '';
            } else {
                $title = $resolver ? $resolver->title($model, 'us') : '';
            }
            // old mounts have published = NULL and are public (Mount::listed())
            $live = (int) $model->published === 1 || ($class === Mount::class && $model->published === null);

            return [
                'id' => $model->id,
                'title' => $title ?: ($model->url_title ?? $model->name ?? '#' . $model->id),
                'live' => $live,
                'date' => $class === Event::class ? $model->start_data : optional($model->updated_at)->toDateString(),
            ];
        })->sortByDesc('live')->values();

        return response()->json($items);
    }

    /** What will be sent and to how many users — shown before pressing Send. */
    public function get_notification_preview(Request $request)
    {
        $auth = PermissionService::authorize('user_notification', 'add');
        if ($auth) return $auth;

        $plan = $this->build_plan($request);
        if (isset($plan['error'])) return response()->json(['error' => $plan['error']], 422);

        return response()->json([
            'item_title' => $plan['title'],
            'url' => $plan['url'],
            'recipients' => $plan['count'],
            'favoriters' => $plan['favoriters'] ?? 0,
        ]);
    }

    /**
     * Sends via NotificationDispatchService::sendOnce($bypassDedup = true): a deliberate
     * admin action always goes out, every mail is queued on the `emails` queue and
     * logged to ContentNotificationLog (Notification Analytics).
     */
    public function send_user_favorites_notification(Request $request)
    {
        $auth = PermissionService::authorize('user_notification', 'add');
        if ($auth) return $auth;

        $plan = $this->build_plan($request);
        if (isset($plan['error'])) return response()->json(['error' => $plan['error']], 422);

        return response()->json(['sent' => ($plan['send'])()]);
    }

    /**
     * ['title', 'url', 'count', 'favoriters', 'send' => fn(): int] or ['error' => '...'].
     */
    private function build_plan(Request $request): array
    {
        $category = $request->category;
        $config = self::CATEGORIES[$category] ?? null;
        if (!$config) return ['error' => 'Unknown category.'];

        $id = (int) $request->input('id', 0);
        $mode = $request->input('mode') === 'update' ? 'update' : 'new';

        if ($category === 'special') return $this->special_plan($id);
        if ($category === 'event') return $this->event_plan($id);

        if (!$id) return ['error' => 'Select an item.'];

        [$class, $article_category] = $config;
        if ($article_category && !Article::where('id', $id)->where('category', $article_category)->exists()) {
            return ['error' => 'Item not found in this category.'];
        }

        $plan = NotificationDispatchService::manualPlan($class, $id, $mode);
        if (!$plan) return ['error' => 'Item not found.'];

        return [
            'title' => $plan['title'],
            'url' => $plan['url'],
            'count' => count($plan['recipients']),
            'favoriters' => count(array_filter($plan['recipients'], fn ($r) => $r['favorite'])),
            'send' => fn () => NotificationDispatchService::sendManualPlan($plan),
        ];
    }

    // Important announcement: a special article to every user (muted users excluded).
    private function special_plan(int $id): array
    {
        $article = Article::where('category', 'special')
            ->when($id, fn ($q) => $q->where('id', $id), fn ($q) => $q->latest('id'))
            ->first();
        if (!$article) return ['error' => 'No special article found.'];

        $title = $article->global_article_us->title ?? $article->url_title;
        $url = config('app.base_url_ssh') . '/special_article/' . $article->url_title;
        $users = User::whereNotIn('id', NotificationDispatchService::mutedUserIds());

        return [
            'title' => $title,
            'url' => $url,
            'count' => (clone $users)->count(),
            'send' => function () use ($users, $article, $url, $title) {
                $sent = 0;
                $users->chunkById(200, function ($chunk) use ($article, $url, $title, &$sent) {
                    foreach ($chunk as $user) {
                        $text = 'Important information from climbing.ge! ' . $title . ' Check this article as soon as possible.';
                        if (NotificationDispatchService::sendOnce($user, $article, 'new_content', $url, 'Important notification from climbing.ge', $text, true)) {
                            $sent++;
                        }
                    }
                });
                return $sent;
            },
        ];
    }

    // Event: users who marked it as interested and keep the interested_event preference on.
    private function event_plan(int $id): array
    {
        $event = $id ? Event::find($id) : null;
        if (!$event) return ['error' => 'Select an event.'];

        $title = $event->us_event->title ?? $event->url_title;
        $url = config('app.base_url_ssh') . '/event/' . $event->url_title;
        $users = User::whereIn('id', Interested_event::where('event_id', $id)->select('user_id'))
            ->whereHas('notification_list', fn ($q) => $q->where('notification_type->interested_event', true))
            ->whereNotIn('id', NotificationDispatchService::mutedUserIds());

        return [
            'title' => $title,
            'url' => $url,
            'count' => (clone $users)->count(),
            'send' => function () use ($users, $event, $url, $title) {
                $sent = 0;
                $text = 'An event you are interested in has news on climbing.ge: (' . $title . '). Check what is new.';
                foreach ($users->get() as $user) {
                    if (NotificationDispatchService::sendOnce($user, $event, 'favorite_publish', $url, $title, $text, true)) {
                        $sent++;
                    }
                }
                return $sent;
            },
        ];
    }
}
