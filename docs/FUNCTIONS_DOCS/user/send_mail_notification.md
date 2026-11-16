# Send mail notification (admin)

Users page → **Notifications** tab → "Make mail notification" opens
`resources/js/components/user/items/modal/notifications/UserMailNotificationModelComponent.vue`.
Backend: `app/Http/Controllers/Api/User/Admin/User/UserNotificationsController.php` + `NotificationDispatchService::manualPlan()` / `sendManualPlan()`.
Permission: `user_notification` › `add`.

## Design concept

- **Same audience as the automatic mails.** A manual send goes to the same people as the automatic one: users who turned on that category's alert, plus users who saved the item. It uses the content resolvers in `app/Services/Notifications/Resolvers/` and the same localized texts (Georgian for `lang = ka`).
- **One mail per person.** Someone who is subscribed *and* saved the item gets one mail, with the personal "your favorite" text.
- **See the reach first.** The Send button reads "Send to N" and stays disabled at 0.
- **Announcements look different.** Mailing everyone has its own mode, red styling, and a confirm checkbox.

## Two modes

### Content notification
1. **Category**: chips grouped as Guidebook (outdoor, sectors, gyms, ice, mountaineering, tech tips, news, events), Shop (products, services, tours), and Summit, blog & films.
2. **Item**: a searchable list (newest first, live items first, hidden items get a "Hidden" badge).
3. **What happened**: *New content* (`preferenceKey`, e.g. `add_new_outdoor_spot`) or *Updated* (`updatePreferenceKey`, e.g. `outdoor_spot_updated`). Events skip this step.
4. **Preview → Send.**

| Category | Recipients |
|---|---|
| resolver categories | users with the new/update preference ∪ users who saved the item (`favoriteModelClass`) |
| `event` | users who marked the event as interested **and** keep `interested_event` on |

### Important announcement
A `special` article (the latest is preselected) goes to **every user**. The admin must tick "I understand this email goes to all N users" before Send is enabled.

Muted users (`all_off`, [notification_mute.md](notification_mute.md)) are left out of every count and every send.

## API (`routes/api/admin/set_user_routes.php`, prefix `api/set_user/set_notifications`)

| Method | Path | Returns |
|---|---|---|
| GET | `get_notification_items/{category}` | `[{ id, title, live, date }]` |
| GET | `get_notification_preview/{category}?id=&mode=new\|update` | `{ item_title, url, recipients, favoriters }` or 422 `{ error }` |
| POST | `send_user_favorites_notification/{category}` `{ id, mode }` (throttle 10/min) | `{ sent }` |

`{category}` is one of the keys of `UserNotificationsController::CATEGORIES`, or `special`. Preview and send share `build_plan()`, so the count always matches the send.

Every mail goes through `NotificationDispatchService::sendOnce(…, bypassDedup: true)`: it is queued on the `emails` queue (supervisor worker) and logged to `content_notification_logs`, so it appears in Notification Analytics. After a send the modal emits `sent` and the analytics page reloads its stats.
