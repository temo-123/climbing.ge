# Blocking users

A logged-in climber can block another climber (App Store guideline 1.2, user-generated content). The mobile app has the UI (Block on a profile / a piece of content, Options → Blocked users). The server makes the block hold on the website and on every device.

## What a block does

A blocks B:

| Effect | Where |
|---|---|
| B's content is left out of the public lists A loads **with a token** | comments + their answers (`get_article/get_guide_comment/get_article_comments/{id}`), route and multi-pitch reviews (`get_route/get_route_review/get_all_route_reviews/{id}`, `get_mtp_review/get_all_mtp_reviews/{id}`), route and multi-pitch ascents (`get_route_ascent/get_route_ascents/{id}`, `get_mtp_ascent/get_mtp_ascents/{id}`), summit ascents (`summit/ascents/{url_title}`), partner posts (`get_partner_post/get_partner_posts`), climber list (`get_climber_profile/list`) |
| Follows between A and B are deleted, both directions | on block |
| B can't follow A (A can't follow B either while the block stands) | `set_user_follow/follow/{id}` → `403 { code: "blocked" }` |
| B can't answer A's comments | `set_guide_comment_by_gest/create_comment/{article_id}` with `answer_array.answer` → `403 { code: "blocked" }` |
| A sees "blocked" on B's profile | `get_climber_profile/{id}` → `"blocked_by_me": true` |

Guests see everything (nothing to filter by). B sees A's content as before — a block only filters the blocker's view, like Instagram / X.
Content without an account (guest comments, guest summit ascents, "Deleted user" content kept anonymously) is never filtered: `UserBlockService::exclude_blocked()` keeps `NULL` authors (a plain `NOT IN` would drop them).

## API (`auth:sanctum` + `banned`, `routes/api/get_user_routes.php`)

| Verb + path | Response |
|---|---|
| `GET /api/user_block/list` | `200 [{ id, name, surname, image, updated_at }]`, newest block first, `[]` when none. `image` is the `users.image` filename (same as on climber profiles). |
| `POST /api/user_block/block/{user_id}` | idempotent → `200 { status: "blocked" }`; yourself → `422`; unknown user → `404` |
| `DELETE /api/user_block/unblock/{user_id}` | idempotent → `200 { status: "unblocked" }` |

Gates: block is a write, so the age and e-mail gates apply (`age_restricted` / `email_not_verified` 403). **Unblock** is in the e-mail gate's `ALWAYS_OPEN` ("removing your own things", like unfollow).

## Data

`user_blocks`: `user_id` (blocker) → `blocked_user_id`, unique pair, both FKs `ON DELETE CASCADE` — deleting either account removes the row. Model `App\Models\User\UserBlock`, relation `User::blocked_users()`.

## Code

- `App\Services\UserBlockService` — `viewer()` (sanctum guard: the lists are dual-flow), `blocked_ids()` (cached on the request), `exclude_blocked($query, $column)`, `has_blocked()`, `blocked_between()`, `block()`, `unblock()`, `list()`
- `App\Http\Controllers\Api\User\UserBlockController`
- filters: `Api\Guide\{CommentController, RoutesReitingController, MtpReitingController, RouteAscentController, MtpAscentController, PartnerPostController, ClimberProfileController}`, `Api\Summit\SummitPublicController::get_ascents`
- tests: `tests/Feature/UserBlockAndContentReportTest.php`

A **new public list of user content** must call `UserBlockService::exclude_blocked()` (or filter by `blocked_ids()`), or blocked climbers show up in it.

Related: [content_reports.md](content_reports.md).
