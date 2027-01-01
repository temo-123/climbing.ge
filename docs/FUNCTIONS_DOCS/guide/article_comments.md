# Article comments

Comment thread under guide pages (outdoor / ice spots, articles, mountaineering, business pages, special articles).

## Files

- Frontend: `resources/js/components/guide/items/comments/CommentFormComponent.vue` (prop `article_id`; parents call `update(id)` when the article changes).
- API: `GET get_article/get_guide_comment/get_article_comments/{article_id}`, `POST set_guide_comment_by_gest/create_comment/{article_id}` (dual-flow, reCAPTCHA v3), `DELETE set_article/set_guide_comment/del_comment/{id}`, `POST set_article/set_guide_comment/add_comment_complaint/`.
- Backend: `Api\Guide\CommentController`, `App\Services\CommentService::create_comment` (validation `data.name` ≤25, `data.surname` ≤55, `data.email`, `data.text` — errors come back keyed `data.*`).
- i18n: `guide.comments.*`; report reasons reuse `shop.product.feedback.reasons.*` (the stored value stays the English sentence).

## Design concept

One white card for writing, then the thread. Nothing blocks with `alert()`: errors sit under the field, the result shows as an inline notice under the button.

## Form

- **Signed in:** a small "Commenting as <avatar> Name Surname" line; name / surname / email are sent from the profile. If the server rejects them (empty surname…), a warning links to the user page Options.
- **Guest:** a chalk strip "Log in to comment with your profile…" with a **Log in** button (`open-login-modal`, re-reads the user afterwards), then name / surname / email with labels. Email hint: not shown publicly, a confirmation link is sent (guest comments stay unpublished until confirmed).
- Textarea with a live `n / 500` counter (turns rope-orange near the limit), Ctrl/⌘+Enter sends.
- **Reply:** *Reply* (signed-in only) on a comment scrolls to the form, focuses it and shows a "Replying to <name>" chip with a close button. Replies are one level deep.
- Send button shows a spinner; reCAPTCHA v3 is loaded on demand with an 8 s timeout (ad-blockers stub `grecaptcha`), failure shows the reCAPTCHA notice.
- Client checks before sending: required fields, email shape, non-empty text.

## Thread

- Header: title + total count (comments + replies) pill + round refresh button (spins while loading).
- Each comment: avatar (photo or initials; click → user modal, guests → toast), name (links to the climber profile when registered, *Guest* badge otherwise), date, text (keeps line breaks), text actions *Reply* · *Delete* (own) / *Report* (others).
- Replies are indented with a left rule, on chalk, with "→ <parent name>".
- Empty state: "No comments yet — be the first to share beta."
- **Report** modal: radio cards with the reasons; sending without a choice shows "Please pick a reason."

## Privacy and blocking (Nov 24 2026)

- The public list (`get_article_comments`) no longer sends `email` — not for guest commenters, not for answers. The comment object no longer carries a nested `answers` relation either; answers come only in the top-level `answers` array.
- With a token, comments and answers by climbers the viewer blocked are left out, and a blocked climber can't answer the blocker's comments (`403 { code: "blocked" }`) — [../user/user_blocks.md](../user/user_blocks.md).
- reCAPTCHA uses `verifySmart()` (web + mobile key), so the mobile app can comment.

## Structure, replies and reply mail (Nov 27 2026)

**Storage.** A comment is one `article_comments` row. The author link is `article_comment_user` (registered authors only, guests are matched by `email`). A reply is an ordinary `article_comments` row plus a link `article_comment_answers` (`comment_id` = top-level comment, `answer_id` = reply). Threads stay one level deep: a reply to a reply (possible from the mobile app) is attached to the **top-level** comment, but the mail goes to the person who was actually answered.

**Saving** (`CommentService::create_comment`, shared with product feedbacks):
- Saved through Eloquent (`save()`), not `insertGetId()` — that skipped `created_at`, so every comment had `created_at = NULL`: no date in the thread / dashboard modals and **0 in the dashboard "new comments (7 days)" tile and chart** (`DashboardOverviewController` counts by `created_at`).
- Only `data.name / surname / email / text` (+ `stars / have_product` for feedbacks) are taken from the request. `published`, `admin_hidden`, `deleted_*`, ids used to be writable from the request (a guest could self-publish). `published` = 1 for signed-in users, 0 for unconfirmed guests. A guest who enters a registered user's e-mail gets `422` with `code: login_required` (January 2027; before, the comment was published under that user's name).
- Confirming an address publishes only what is waiting: rows hidden or removed by a moderator stay hidden. Product reviews confirm through the same signed route.
- A banned / over-the-limit commenter gets the plain message back (used to be a 500 when `answer_array.answer` was set). A user without a role row no longer crashes the ban check.

**Replies** (`Api\Guide\CommentController::create_comment` → `App\Services\ArticleCommentAnswerService`):
- `answer_array` is optional (`{answer: true, comment_id}`); a missing one is a top-level comment.
- The target must exist, be published, not removed and be on the same article, else `422 { code: "parent_missing" }`. Blocked check covers both the top-level author and the answered reply's author (`403 { code: "blocked" }`).
- **Reply mail** (`CommentAnswerNotification`, `emails/comment/comment_answer_notificatione`): sent to the answered comment's author — the **current account e-mail** for registered authors (the copy on the comment can be stale), the comment's e-mail for guests. It names who replied and quotes both texts, and links via `ArticleResolver::url()`. It's not sent when you reply to yourself. A guest's reply is sent only after the guest confirms their e-mail (`CommentService::confirm_email` → `notify_published_answers`), because before that the reply isn't visible; the person actually answered is kept until then in `article_comment_answers.replied_to_id` (NULL = the top-level comment), so a guest's reply to a reply also mails the right person. **Language:** Georgian when the answered author's account has `users.lang = 'ka'` (texts, subject, the article's KA title, the `/ka/…` link), otherwise English (guests too). The quoted comment and the reply keep their line breaks. A mail failure is logged and never fails the request. It's still muted by "turn off all notification e-mails" (`MailGuardService`).

**Dashboard lists** (`get_all_comments` — admin, `get_user_comments` — "My comments"; both built by `CommentController::list_rows`). They keep `comment / global_article / locale_article` and add `article_title`, `created_date`, `is_answer`, `reply_to {id, name, text}`, `answers_count`, `author {id, name, surname, image}`, `is_guest` and `status` (`published | hidden | unconfirmed | admin_hidden | removed`). Tables show date, text excerpt, reply-to and article title. The eye modal is filled from the row; "My comments" used to call the admin-only `get_actyve_comment` → 403 / empty modal.

**Schema** (`2026_11_27_190000_fix_article_comment_structure`): `article_comment_user.comment_id` FK is now `ON DELETE CASCADE` (it was `NO ACTION`, so a registered author's self-delete / bulk delete failed with a 500), `article_comment_answers.answer_id` is unique (a reply has one parent), and `article_comments.created_at` is indexed for the dashboard counts.

Tests: `tests/Feature/ArticleCommentAnswerTest.php`.

## List order: newest first (Nov 27 2026)

Every comment, review, feedback and complaint list comes back newest first (`latest('id')` on the server; the dashboard data table and the public lists keep the server order):
- Article comments: dashboard all / my comments, the article page, comment complaints.
- Product feedbacks: dashboard all / my feedbacks, the product page (public and admin), feedback complaints. These used to have no order at all.
- Sport route reviews and MTP reviews: all, per route / MTP, my reviews (public and admin controllers).

Replies under a comment are not reordered.
