# Training app: feedback → adaptive next session

After every session the training mobile app asks a few questions (effort, difficulty, pain, energy, enjoyment) and sends them here. The server stores the answers, adjusts the climber's personal load on that training, and answers with **one recommended next session**: which training, on which day, at what load, and why.

**No AI.** The planner is a fixed, rule-based algorithm in PHP. The same input always gives the same output, every decision carries a `reasonCode`, and nothing calls out to another service (a test enforces this with `Http::preventStrayRequests()`).

Code: `app/Services/Training/NextSessionPlanner.php` (all rules, pure functions), `PlannerStateLoader.php` (reads the database into arrays), `TrainingFeedbackService.php` (store / progression / persist / response), `app/Http/Controllers/Api/User/Training/TrainingFeedbackController.php`. Paid content rules: [paid_categories.md](paid_categories.md). Content model: [TRAINING.md](../../TRAINING.md).

---

## Design concept

- **Safety before progress.** Pain overrides everything: sharp pain → rest + "see a physio", mild pain → lighter session that avoids the area.
- **Small, explainable steps.** One level = one rep or one second or one set. Every output names the rule that produced it (`reasonCode` + localized `reason`).
- **Offline-first app.** Feedback is queued on the phone and retried; `clientId` makes every retry idempotent. The endpoint stays open for unverified e-mails (like `/sync`), so nothing logged offline is lost.
- **Tunable by hand.** All thresholds are class constants in `NextSessionPlanner`. Change them, bump `ALGORITHM_VERSION` (`adaptive-1`), and compare `training_recommendations` before / after. Every row stores its `inputs` (ACWR, monotony, readiness parts, top candidate scores) for review.

---

## Flow

### `POST /api/user_training/feedback`

Body: the app's `utils/feedback.ts` payload (camelCase; snake_case accepted, unknown keys ignored). Validation (`StoreTrainingFeedbackRequest`): `rpe` 1–10, enums for `difficulty`, `painLevel`, `energy`, `stopReason`; `painAreas` ⊆ `fingers|wrist|elbow|shoulder|back|skin`; `stopReason` required when `session.status = stopped`; `clientId` ≤ 64, `note` ≤ 500. Errors → `422 {message, errors}`.

1. Upsert `user_training_profiles` from `context.profile` + `context.timezone` (`weight` → `weight_kg`, `height` → `height_cm`). An empty `equipment` list is stored as "has none".
2. Upsert `training_feedback` by `(user_id, client_id)`. Times are converted from the app's UTC ISO strings to the app timezone. `session_load` is computed (§ Load).
   - **Exact repeat** → `200`, the same recommendation, nothing recomputed (JSON columns compared without key order — MySQL reorders JSON keys).
   - **Edited repeat** → `200`, stored and re-planned, but the progression step is **not** applied twice.
3. `session.recommendationId` → that recommendation becomes `completed` with `completed_feedback_id`.
4. Progression step for the training (skipped for custom workouts and unknown training ids).
5. Planner → new `training_recommendations` row `active`; the previous active one → `superseded`.
6. `201` `{ feedback: {id, clientId}, recommendation }`.

### `GET /api/user_training/next_recommendation?lang=&active_plan_id=&plan_start_date=&tz=`

`204` when the user has no feedback. Otherwise the stored active recommendation, **recomputed** when it is older than 6 h, its `recommended_date` has passed (old row → `expired`), or the context (plan id, plan start date, timezone — `context_hash`) changed.

### `POST /api/user_training/recommendations/{id}/status` `{status: started|dismissed}`

Own recommendations only (`404` otherwise). `started` sets `started_at`.

### `GET /api/user_training/feedback?since=<ISO>&per_page=`

The user's feedback rows, newest first, paginated (`data`, `meta`). `since` filters on `updated_at`. For multi-device; the app doesn't use it yet.

### Recommendation JSON

```json
{
  "id": "129", "action": "deload", "recommendedDate": "2026-11-18", "restDays": 2, "readiness": 48,
  "training": { "…Workout object as GET /get_training/get_training_data/{id}, with personal hangTime/restTime/reps/sets and scaled step durations…" },
  "adjustments": { "reps": -1 }, "stepScale": null,
  "reasonCode": "pain_mild", "reason": "…localized (lang en|ka)…", "warnings": [],
  "algorithmVersion": "adaptive-1", "generatedAt": "2026-11-15T17:25:31Z"
}
```

`training` is `null` for a plain rest day, or a flexibility session for `rest` / `recover`. It is **never** a paid training the user can't open (re-checked when the response is built, so an expired subscription can't leak through a stored recommendation).

---

## Rules

All "days" are calendar days in the user's timezone (`tz` → stored profile → `Asia/Tbilisi`).

### Load (Foster session-RPE)

`load = rpe × minutes`, minutes = `duration_seconds / 60` clamped 1–120. Duration 0 → estimated from params `(12 + sets·(reps·hang + (reps−1)·rest) + (sets−1)·recover) / 60`. Stopped sessions × completion (0.2–1): `steps_completed / steps_total`, else `(sets_completed·reps + reps_completed) / (sets·reps)` — `setsCompleted` = finished sets, `repsCompleted` = reps finished in the set in progress.

### Type defaults (training metadata NULL)

| type | intensity | stress areas | rest h (RPE ≥ 8) | rest h | min experience |
|---|---|---|---|---|---|
| fingerboard | 4 | fingers, wrist, elbow | 48 | 36 | 1.0 y |
| campus | 5 | fingers, elbow, shoulder | 72 | 48 | 2.0 y |
| strength | 3 | shoulder, elbow, back | 48 | 24 | 0 |
| endurance | 3 | fingers, elbow | 24 | 12 | 0 |
| flexibility | 1 | — | 0 | 0 | 0 |

No intensity set → from `difficulty`: easy 2, medium 3, hard 4.

### Readiness (0–100)

Start 70. ACWR = load last 7 days ÷ (load last 28 days ÷ 4): > 1.5 → −25 (`load_spike`), 1.3–1.5 → −10, < 0.8 with ≥ 3 sessions in 28 days → +5. Monotony (mean ÷ SD of 7 daily loads) > 2 → −10. Last feedback energy drained −10 / fresh +10. Last RPE ≥ 9 within 48 h → −15. Hours since last session < 12 → −15, > 72 → +10. Mild pain in the last 7 days → −10 per distinct day (max −20).

**Deviation from the original spec:** ACWR is only computed once a session at least 21 days old exists (`ACWR_MIN_HISTORY_DAYS`). With every session inside the last week the rolling ratio is always ≈ 4, so every new user would otherwise be told "load spike" and deloaded in their first week.

### Progression (per training)

| Feedback | Level |
|---|---|
| sharp pain | −2 |
| stopped: too_hard / pain | −1 |
| stopped: no_time / equipment / other | hold (not a fitness signal) |
| too_hard, or RPE ≥ 9 | −1 |
| too_easy and RPE ≤ 6 | +1 |
| just_right and RPE ≤ 7 | streak +1; second in a row → +1 |
| anything else (just right at RPE 8, too easy at RPE ≥ 7) | hold |

Level −5…+12. Cold start (< 3 feedbacks in total): never above +1.

Level → params, applied step by step from the authored base (each +1 takes the next action of the cycle; actions at their cap are skipped; −1 levels walk the cycle backwards):

| type | cycle |
|---|---|
| fingerboard | +1 rep (≤ base+2) → +1 s hang → +1 set (≤ base+2) |
| campus, strength | +1 rep → +1 set |
| endurance | +1 rep → +1 set → −10 % rest |
| flexibility | +5 s hold |

Caps: `trainings.progression` (`maxHangTime`, `maxReps`, `maxSets`, `minRestTime`) else hang ≤ base+5 (fingerboard also ≤ 15 s, never below the base), reps ≤ base+4, sets ≤ base+3, rest ≥ 2 s. Floors: reps 1, sets 1, hang 3 s.

**Step-mode trainings** (with `training_steps`): structure untouched; `step_scale = clamp(1 + 0.05·level, 0.75, 1.5)`; hang / work × scale (≥ 3 s), rest / recover × (2 − scale) (≥ 2 s), prepare / stretch unchanged. A 0 s step (untimed, e.g. campus hangs) stays 0. Legacy params stay at the base.

`adjustments` = final params − base, zeros omitted.

### Candidates

Published trainings that pass all of:

- **Access:** free, or the user's entitlements include the group (tier inclusion — [paid_categories.md](paid_categories.md)).
- **Equipment:** the user owns one of the training's compatible shop products (`training_products` ∩ profile `products`), **or** the profile `equipment` has the type's equipment (fingerboard → `fingerboard`, campus → `campus_board`). No profile at all = not filtered. *(The spec said "⊆"; the pivot lists alternatives, so owning one is enough.)*
- **Experience:** `min_experience_years` ≤ profile experience (unknown → 0.5 y).
- **Pain:** doesn't stress an area with sharp pain in the last 7 days, or mild pain on 2 distinct days less than 7 days apart — that exclusion lasts until 7 days after the later of them.
- **Recovery** (date-dependent): every past session sharing a stress area imposes its window (its training's `min_rest_hours`, else the type default by its RPE, and at least the candidate's own `min_rest_hours`). The window has passed on a date when it ends before that local day is over.

### Decision

1. **Sharp pain in the last feedback** → `rest`, 3 days (fingers / elbow / shoulder) else 2, `warnings: [see_physio]`, the best flexibility session not loading the area (or none). `pain_sharp`.
2. **Mild pain in the last feedback** → `deload`, rest ≥ 2 days, those areas excluded; the chosen training one level lighter; nothing left → the same training one level lighter. `pain_mild`.
3. **Readiness** → rest days: ≥ 75 → 0, 50–74 → 1, 30–49 → 2 + `deload` (`low_readiness` / `load_spike`), < 30 → 3 days + `recover` with a flexibility session or `rest` (`very_low_readiness`). Cold start: ≥ 1 rest day after fingerboard / campus.
4. **Active plan** (`active_plan_id` + `plan_start_date`): the first plan day (0 = Monday) on / after today + rest days within the plan's weeks, whose session has a published, accessible **main** training (a day's warm-up / cool-down block is never the session, and warm-up / cool-down-only trainings are skipped everywhere, see [warmup_cooldown.md](warmup_cooldown.md#planner)). If that training is excluded (pain, equipment, experience, recovery on that date) → the most similar allowed one (same type with the closest intensity, then intensity − 1, then the best score) and `switch_type`. `plan_next`. No usable plan day → step 5.
5. **No plan** — every candidate is scored:
   `score = need + 0.8·fit + 0.3·enjoy + variety + success`
   - need = days since that type ÷ target gap (fingerboard 3, campus 4, strength 3, endurance 2, flexibility 2), 0–2 (never done = 2)
   - fit = 1 − |intensity − desired| / 4, desired = 4 / 3 / 2 for readiness ≥ 75 / ≥ 50 / below
   - enjoy = (average enjoyment of the type − 3) / 4
   - variety = −0.6 if the training was one of the last 2 sessions
   - success = +0.3 if its last feedback was just right, −0.3 if it was stopped as too hard
   Cold start prefers intensity ≤ 3. The best candidate whose recovery window has passed on today + rest days wins; if a higher-scored one was blocked → `recovery_window` (`{{hours}}`). Everything still recovering → the one available soonest. Ties → slug order.

**Action** (unless set above): flexibility chosen with readiness < 50 → `recover`; same training as last time → `progress` / `repeat` / `deload` by what the last feedback did to its level; other type → `switch_type`; else `repeat`.

**Reason** (first that applies): pain / readiness codes above → `recovery_window` → `plan_next` → (same training) `too_hard` / `too_easy` / `progress_streak` → `cold_start` → (same training) `repeat_consolidate` → `variety`.

`variety` is an **addition** to the spec's list ("A different session this time keeps your training balanced.") — for a switch to another training that no other rule explains. Texts: `resources/lang/training/{en,ka}.json` (`{{hours}}` placeholder).

---

## Data

Migration `2026_11_15_150100_create_training_feedback_planner_tables.php`:

| Table | Purpose |
|---|---|
| `trainings` + `intensity`, `stress_areas`, `min_rest_hours`, `progression`, `min_experience_years` | Planner metadata (NULL = type default) |
| `user_training_profiles` | Profile snapshot from the app (PK `user_id`) |
| `training_feedback` | One row per session; unique `(user_id, client_id)`; `training_id` / `plan_id` = public slugs, **no FK** (history survives deleted trainings) |
| `user_training_progressions` | Personal `level`, `params`, `step_scale`, `consecutive_ok` per training |
| `training_recommendations` | Every planner output + status (`active` / `superseded` / `started` / `completed` / `dismissed` / `expired`), `inputs` snapshot, `context_hash` |
| `user_training_history` + `session_id`, `training_id` | §9: history from `/user_training/sync` links to `training_feedback.client_id` / `training_id` |

Everything cascades on user delete.

---

## Admin

`user.climbing.ge` → Training → Add / Edit:

- **Planner & access** tab (`trainings/items/TrainingPlannerTab.vue`): paid category, intensity, min rest hours, min experience, stress areas, progression caps — all optional, placeholders show the type default. Sent as plain fields; `''` = default. The backend only touches planner fields the request contains (`TrainingController::plannerAttributes`), so older clients can't wipe them.
- **Feedback** tab (Edit only, `TrainingFeedbackTab.vue`, `GET set_training/get_training_feedback/{id}`, `training:show`): sessions rated, last 30 days, climbers, avg RPE, too hard / just right / too easy %, avg enjoyment, stopped, mild / sharp pain, pain areas, last 10 pain reports (no user identity). Warning colours at too hard / too easy ≥ 40 %, avg RPE ≥ 8.5, any pain.

---

## Endpoints

| Method | Path | Auth | Purpose |
|---|---|---|---|
| POST | `/api/user_training/feedback` | sanctum + banned (open for unverified e-mail) | Store feedback, return recommendation |
| GET | `/api/user_training/feedback` | sanctum + banned | Feedback history |
| GET | `/api/user_training/next_recommendation` | sanctum + banned | Current recommendation (204 = no feedback) |
| POST | `/api/user_training/recommendations/{id}/status` | sanctum + banned (open for unverified e-mail) | started / dismissed |
| GET | `/api/set_training/get_training_feedback/{id}` | `training:show` | Admin stats |

Error semantics the app relies on: 401 = logged out; 404 / 405 / 501 = not built yet (keeps its local queue); 5xx = retry later.

---

## Tests

`tests/Unit/Training/NextSessionPlannerTest.php` (pure rules: load, progression, ladders, caps, step scaling, readiness, pain, entitlements, recovery, plan, cold start, determinism) and `tests/Feature/Training/TrainingFeedbackApiTest.php` (idempotency, validation, safety, progression, ACWR spike, experience / equipment, paid access with tier inclusion, plan date, step mode, stale recompute, status, no outbound HTTP, determinism, sync ids).

```bash
php artisan test tests/Unit/Training tests/Feature/Training
```

---

## Known limits

- An edited feedback (same `clientId`, different answers) re-plans but doesn't redo the progression step.
- Recovery windows are coarse (calendar-day "end of day" rule), and the loader reads the newest 200 feedbacks — plenty at real volumes.
