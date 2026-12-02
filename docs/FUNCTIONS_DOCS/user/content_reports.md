# Content reports

Anyone — guest or logged-in — can report a piece of user-generated content (App Store guideline 1.2). Every report mails the moderators at once; they act on it in the admin panel. Apple expects reports to be handled **within 24 hours**.

## Report — `POST /api/content_report`

Public, `throttle:content_report` (10 a minute per IP, logged in or not — `RouteServiceProvider`). The reporter is resolved optionally with `auth('sanctum')`. **No reCAPTCHA** — a report must always go through. In `ALWAYS_OPEN` of both the age and e-mail gates: an underage or unverified account can still report abuse.

```json
{ "type": "route_review", "id": 123, "reason": "spam", "details": "optional, ≤ 500", "email": "optional@reporter" }
```

| Field | Rule |
|---|---|
| `type` | `user`, `route_review`, `mtp_review`, `route_ascent`, `mtp_ascent`, `summit_ascent`, `partner_post`, `comment`, `product_feedback` (shop review — the "report" button in `FeedbackComplaintModal.vue`; hide = same flags as a moderator hide) |
| `id` | integer; the record must exist for that type, else `404` |
| `reason` | `hostile`, `off_topic`, `spam`, `sexual_content`, `anger`, `conflict`, `language` |
| `details` | nullable string ≤ 500 |
| `email` | nullable e-mail (guests; a logged-in reporter's account e-mail is stored instead) |

Responses: `201 { status: "reported" }`; the same reporter already has an **open** report on this `type` + `id` → `200 { status: "already_reported" }` (reporter = user id; guests: e-mail, or IP when no e-mail); `422` Laravel's `{ message, errors }`; `429` throttled.

## Moderator mail

`App\Notifications\ContentReportedNotification` (queued on `emails`) to `config('mail.moderation_address')` — `MAIL_MODERATION_ADDRESS`, default **info@climbing.ge**. Template `emails/content_report/admin_content_report` (climbing theme). Subject `🚩 Reported <type> #<id>: <reason>`. Shows type, reason, author, reporter, a short excerpt, the reporter's note, a link to the content on the website and a button to the admin page.

Website links: route review / ascent → the spot's article page; multi-pitch → its sector's article; comment → its article; summit ascent → `summit.climbing.ge/summit/{url_title}`; partner post → `/partners`; user → `/climber/{id}`.

## Admin page — user.climbing.ge/content_reports

Menu Site options → **Content reports**, route `contentReports`, permission `content_report` (`show` = see, `edit` = act; migration `2026_11_24_100300_sync_content_report_permissions_with_admin_role` grants both to `admin`). The open count is an urgent "Needs attention" tile (`get_dashboard/get_admin_overview` → `moderation.content_reports`).

Tabs Open / Resolved / Dismissed / All. Each row: date, type, excerpt + link (or "no longer exists"), how often this content was reported, reason + note, author, reporter, actions:

| Action | Effect | Report |
|---|---|---|
| **Hide / delete content** | reviews, comments → `published=0, admin_hidden=1, hidden_reason` (same flags as the admin hide modal; reason mapped: spam→spam, hostile/anger/conflict→aggressive_remark, sexual_content/language→offensive, off_topic→other); partner post → `admin_hidden=1`; route / multi-pitch / summit ascents have no hide flag → deleted (photo too). Not offered for `user`. | `resolved`, action `hidden` / `deleted` |
| **Ban user** | the existing ban: `ban` role + all tokens revoked. Also needs `user.create_ban`. | `resolved`, action `banned` |
| **Dismiss** | nothing | `dismissed` |

A decision closes **every open report on the same content** and sets `status`, `action`, `handled_by`, `handled_at`.

API (`auth:sanctum` + `banned`): `GET /api/set_content_report/list?status=open|resolved|dismissed|all` → `{ reports, counts }`; `POST /api/set_content_report/handle/{id}` `{ action: hide|ban|dismiss }`.

## Data

`content_reports`: `reporter_user_id` (null on delete), `reporter_email`, `reporter_ip` (guest de-duplication only, hidden from JSON), `type`, `content_id`, `content_user_id` (author at report time, for Ban), `reason`, `details`, `status` (`open` / `resolved` / `dismissed`), `action`, `handled_by`, `handled_at`. Index (`type`, `content_id`).

## Code

`App\Services\ContentReportService`, `App\Http\Controllers\Api\ContentReportController`, `Api\User\Admin\User\ContentReportAdminController`, `resources/js/components/user/pages/content_reports/ContentReportsPage.vue`. Tests: `tests/Feature/UserBlockAndContentReportTest.php`.

The older comment complaints (`article_comment_complaints`, dashboard widget) still work for comments on the website.

Related: [user_blocks.md](user_blocks.md).
