<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

use App\Models\User;
use App\Models\User\Role;
use App\Models\User\ContentReport;
use App\Models\Guide\Comment;
use App\Models\Guide\Article_comment_user;
use App\Models\Guide\Sport_route_review;
use App\Models\Guide\Mtp_review;
use App\Models\Guide\RouteAscent;
use App\Models\Guide\MtpAscent;
use App\Models\Guide\PartnerPost;
use App\Models\Summit\SummitAscent;
use App\Notifications\ContentReportedNotification;
use App\Services\Abstract\ImageControllService;
use Illuminate\Support\Facades\Notification;

/**
 * Reports on user-generated content (App Store guideline 1.2: a way to report
 * content, acted on within 24 hours).
 *
 * create()  — POST /api/content_report (public, guests too)
 * handle()  — admin panel → Content reports: hide / delete the content, ban
 *             the author, or dismiss; sets status, action, handled_by, handled_at
 *             on every open report for the same content.
 * Docs: docs/FUNCTIONS_DOCS/user/content_reports.md
 */
class ContentReportService
{
    const TYPES = ['user', 'route_review', 'mtp_review', 'route_ascent', 'mtp_ascent', 'summit_ascent', 'partner_post', 'comment', 'product_feedback'];

    const REASONS = ['hostile', 'off_topic', 'spam', 'sexual_content', 'anger', 'conflict', 'language'];

    // report reason → the hidden_reason vocabulary of AdminHideModal (spam / aggressive_remark / offensive / other)
    const HIDDEN_REASON = [
        'spam'           => 'spam',
        'hostile'        => 'aggressive_remark',
        'anger'          => 'aggressive_remark',
        'conflict'       => 'aggressive_remark',
        'sexual_content' => 'offensive',
        'language'       => 'offensive',
        'off_topic'      => 'other',
    ];

    // articles.category → guide URL segment (same map as SummitPublicController)
    const ARTICLE_PATHS = [
        'outdoor' => 'outdoor', 'indoor' => 'indoor', 'ice' => 'ice', 'other' => 'other',
        'mount_route' => 'mountaineering', 'news' => 'news', 'tech_tip' => 'tech_tip',
        'partners' => 'partner', 'special' => 'special_article', 'spot_projects' => 'spot_project',
    ];

    public static function moderation_address(): string
    {
        return config('mail.moderation_address') ?: 'info@climbing.ge';
    }

    /** The reported record, or null when it doesn't exist. */
    public static function find_content(string $type, int $id)
    {
        return match ($type) {
            'user'          => User::find($id),
            'route_review'  => Sport_route_review::find($id),
            'mtp_review'    => Mtp_review::find($id),
            'route_ascent'  => RouteAscent::find($id),
            'mtp_ascent'    => MtpAscent::find($id),
            'summit_ascent' => SummitAscent::find($id),
            'partner_post'  => PartnerPost::find($id),
            'comment'       => Comment::find($id),
            'product_feedback' => \App\Models\Shop\Product_feedback::find($id),
            default         => null,
        };
    }

    /** Id of the account that wrote it (null for guest content). */
    public static function author_id(string $type, $content): ?int
    {
        $id = match ($type) {
            'user'          => $content->id,
            'summit_ascent' => $content->users()->value('user_id'),
            'comment'       => Article_comment_user::where('comment_id', $content->id)->value('user_id'),
            'product_feedback' => DB::table('user_product_feedbacks')->where('feedback_id', $content->id)->value('user_id'),
            default         => $content->user_id ?? null,
        };

        return $id ? (int) $id : null;
    }

    /**
     * @return array{0: string, 1: int} [status, http code] — reported/201 or already_reported/200
     */
    public static function create(array $data, ?User $reporter, string $ip, $content): array
    {
        $type = $data['type'];
        $id   = (int) $data['id'];
        $email = $reporter ? $reporter->email : ($data['email'] ?? null);

        // one open report per reporter and content: user id, else e-mail, else IP
        $duplicate = ContentReport::where('type', $type)
            ->where('content_id', $id)
            ->where('status', 'open')
            ->where(function ($q) use ($reporter, $email, $ip) {
                if ($reporter) {
                    $q->where('reporter_user_id', $reporter->id);
                } elseif ($email) {
                    $q->whereNull('reporter_user_id')->where('reporter_email', $email);
                } else {
                    $q->whereNull('reporter_user_id')->whereNull('reporter_email')->where('reporter_ip', $ip);
                }
            })
            ->exists();

        if ($duplicate) return ['already_reported', 200];

        $report = ContentReport::create([
            'reporter_user_id' => $reporter?->id,
            'reporter_email'   => $email,
            'reporter_ip'      => $ip,
            'type'             => $type,
            'content_id'       => $id,
            'content_user_id'  => self::author_id($type, $content),
            'reason'           => $data['reason'],
            'details'          => $data['details'] ?? null,
            'status'           => 'open',
        ]);

        // queued (emails queue); a mail problem never fails the report
        try {
            Notification::route('mail', self::moderation_address())
                ->notify(new ContentReportedNotification(self::mail_info($report, $content, $reporter)));
        } catch (\Throwable $e) {
            report($e);
        }

        return ['reported', 201];
    }

    /** What the moderators' mail shows. */
    public static function mail_info(ContentReport $report, $content, ?User $reporter): array
    {
        $author = $report->content_user_id ? User::find($report->content_user_id, ['id', 'name', 'surname']) : null;

        return [
            'report_id'   => $report->id,
            'type'        => $report->type,
            'content_id'  => $report->content_id,
            'reason'      => $report->reason,
            'details'     => $report->details,
            'excerpt'     => self::excerpt($report->type, $content),
            'author'      => $author ? trim($author->name . ' ' . $author->surname) . ' (#' . $author->id . ')' : null,
            'reporter'    => $reporter
                ? trim($reporter->name . ' ' . $reporter->surname) . ' (#' . $reporter->id . ', ' . $reporter->email . ')'
                : ($report->reporter_email ? 'Guest, ' . $report->reporter_email : 'Guest (no e-mail)'),
            'content_url' => self::content_url($report->type, $content),
            'admin_url'   => self::admin_url(),
        ];
    }

    /** Short text of the reported content, for the mail and the admin list. */
    public static function excerpt(string $type, $content): ?string
    {
        if (!$content) return null;

        $text = match ($type) {
            'user'          => trim($content->name . ' ' . $content->surname),
            'route_review', 'mtp_review', 'product_feedback' => $content->text,
            'route_ascent', 'mtp_ascent', 'summit_ascent' => $content->comment,
            'partner_post'  => trim(($content->place ?? '') . ' — ' . ($content->note ?? ''), ' —'),
            'comment'       => $content->text,
            default         => null,
        };

        return $text !== null ? mb_strimwidth(strip_tags((string) $text), 0, 300, '…') : null;
    }

    /** Where the content is shown on the website (null when it can't be resolved). */
    public static function content_url(string $type, $content): ?string
    {
        if (!$content) return null;

        $site = config('app.app_ssh') . config('app.site_url');
        $article_url = function ($article) use ($site) {
            if (!$article || !isset(self::ARTICLE_PATHS[$article->category])) return null;
            return $site . '/' . self::ARTICLE_PATHS[$article->category] . '/' . $article->url_title;
        };

        return match ($type) {
            'user'          => $site . '/climber/' . $content->id,
            'route_review', 'route_ascent' => $article_url($content->route?->sector?->article),
            'mtp_review', 'mtp_ascent'     => $article_url(\App\Models\Guide\Sector::find($content->mtp?->sector_id)?->article),
            'summit_ascent' => ($s = $content->summit) ? config('app.app_ssh') . config('app.summit_url') . '/summit/' . $s->url_title : null,
            'partner_post'  => $site . '/partners',
            'comment'       => $article_url($content->article),
            'product_feedback' => ($p = \App\Models\Shop\Product::find($content->product_id)) ? config('app.app_ssh') . config('app.shop_url') . '/product/' . $p->url_title : null,
            default         => null,
        };
    }

    public static function admin_url(): string
    {
        return config('app.app_ssh') . config('app.user_page_url') . '/content_reports';
    }

    /**
     * Admin list. $status: open / resolved / dismissed / all.
     */
    public static function admin_list(string $status = 'open')
    {
        $reports = ContentReport::with([
                'reporter:id,name,surname,email',
                'content_user:id,name,surname,email',
                'handler:id,name,surname',
            ])
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->latest('id')
            ->limit(500)
            ->get();

        return $reports->map(function (ContentReport $r) {
            $content = self::find_content($r->type, (int) $r->content_id);
            return array_merge($r->toArray(), [
                'content_exists'  => (bool) $content,
                'content_hidden'  => self::is_hidden($r->type, $content),
                'excerpt'         => self::excerpt($r->type, $content),
                'content_url'     => self::content_url($r->type, $content),
                'author_banned'   => $r->content_user ? $r->content_user->isBanned() : false,
                // every report on the same content, so the moderator sees how often it was flagged
                'reports_on_content' => ContentReport::where('type', $r->type)->where('content_id', $r->content_id)->count(),
            ]);
        })->values();
    }

    public static function is_hidden(string $type, $content): bool
    {
        if (!$content) return false;

        return match ($type) {
            'route_review', 'mtp_review', 'comment', 'product_feedback' => (bool) $content->admin_hidden,
            'partner_post' => (bool) $content->admin_hidden,
            default => false,
        };
    }

    /**
     * Moderator decision. $action: hide (hide or delete the content — hidden where the
     * type has a hide flag, deleted where it hasn't), ban (ban the author), dismiss.
     * @return array{0: bool, 1: string} [ok, message]
     */
    public static function handle(ContentReport $report, string $action, User $moderator): array
    {
        $content = self::find_content($report->type, (int) $report->content_id);
        $done = null;

        if ($action === 'hide') {
            if ($report->type === 'user') return [false, 'A user profile can\'t be hidden — ban the user instead.'];
            $done = $content ? self::hide_content($report, $content) : 'deleted';   // already gone → nothing left to hide
            $status = 'resolved';
        } elseif ($action === 'ban') {
            $author_id = $report->content_user_id ?? ($content ? self::author_id($report->type, $content) : null);
            $author = $author_id ? User::find($author_id) : null;
            if (!$author) return [false, 'This content has no registered author to ban.'];
            if ($author->id === $moderator->id) return [false, 'You cannot ban yourself.'];
            [$ok, $msg] = self::ban($author);
            if (!$ok) return [false, $msg];
            $done = 'banned';
            $status = 'resolved';
        } else {
            $done = 'dismissed';
            $status = 'dismissed';
        }

        // the decision covers every open report on the same content
        ContentReport::where('type', $report->type)
            ->where('content_id', $report->content_id)
            ->where('status', 'open')
            ->orWhere('id', $report->id)
            ->update([
                'status'     => $status,
                'action'     => $done,
                'handled_by' => $moderator->id,
                'handled_at' => now(),
                'updated_at' => now(),
            ]);

        return [true, $done];
    }

    /** @return string hidden / deleted */
    private static function hide_content(ContentReport $report, $content): string
    {
        $hidden_reason = self::HIDDEN_REASON[$report->reason] ?? 'other';
        $hidden_text = 'Reported: ' . $report->reason;

        switch ($report->type) {
            case 'route_review':
            case 'mtp_review':
            case 'comment':
            case 'product_feedback':
                // same flags as the admin "hide" action (AdminHideModal)
                $content->published = 0;
                $content->admin_hidden = 1;
                $content->hidden_reason = $hidden_reason;
                $content->hidden_reason_text = $hidden_text;
                $content->save();
                return 'hidden';

            case 'partner_post':
                $content->admin_hidden = 1;
                $content->save();
                return 'hidden';

            case 'route_ascent':
                if ($content->photo) ImageControllService::image_delete('images/route_ascents_img/', $content, 'photo');
                $content->delete();
                return 'deleted';

            case 'mtp_ascent':
                if ($content->photo) ImageControllService::image_delete('images/mtp_ascents_img/', $content, 'photo');
                $content->delete();
                return 'deleted';

            case 'summit_ascent':
                // same as the admin summit-ascent delete (SummitController::delete_ascent)
                $content->delete();
                return 'deleted';
        }

        return 'hidden';
    }

    /** The existing ban flow (BanController::create_ban): ban role + revoke tokens. */
    private static function ban(User $user): array
    {
        $ban_role = Role::where('slug', 'ban')->first();
        if (!$ban_role) return [false, 'Ban role not found. Please create a role with slug "ban" first.'];

        if (!$user->isBanned()) {
            $user->role()->attach($ban_role->id);
        }
        $user->tokens()->delete();

        return [true, 'banned'];
    }
}
