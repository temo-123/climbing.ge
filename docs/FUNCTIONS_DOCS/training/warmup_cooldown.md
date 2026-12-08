# Warm-up & cool-down

Trainings can be marked as a **warm-up**, a **cool-down** or both, for chosen kinds of training (warm-up for fingerboard, for yoga, …). Each plan day can then get an optional warm-up before its main workouts and an optional cool-down after them. Any training can be used in those blocks, including a normal workout.

Migration: `2026_12_10_100000_add_warmup_cooldown_to_trainings_and_plans.php`. Constants: `Training::ROLES`, `SUITS`, `BLOCKS`. Frontend helpers: `resources/js/services/training/warmup.js`.

## Data

| Column | Values | Meaning |
|---|---|---|
| `trainings.role` | `workout` (default) · `warmup` · `cooldown` · `both` | What the training is used as. `both` = fits as a warm-up and as a cool-down. |
| `trainings.suits` | JSON list of `fingerboard`, `campus`, `strength`, `endurance`, `flexibility`, `yoga`, `climbing`; NULL | The kinds of training a warm-up / cool-down is made for. NULL / empty = **general**, fits any day. A `workout` always has NULL. |
| `plan_session_trainings.block` | `warmup` · `main` (default) · `cooldown` | Where the training sits in a plan day. `sort_order` runs through the whole day: warm-up → main → cool-down. |

Existing trainings and plan rows became `workout` / `main`, so nothing changed for current plans or the app.

`yoga` and `climbing` are only "suits" categories, not training types (`trainings.type` is unchanged, because the app knows only its five types). A yoga warm-up is a `flexibility` training with role `warmup` and suits `yoga`.

## Admin

- **Training add / edit → General info → "Use as":** four cards (Workout / Warm-up / Cool-down / Warm-up & cool-down). For anything except Workout, the **Good before / after** chips set `suits` ("General" = none). Sent as `role` + `suits[]` (`suits=''` clears it). A request without `role` leaves both unchanged, so older forms can't wipe them. The workouts list has a **Use as** column.
- **Plan add / edit → step 3 "Warm-up & cool-down"** (`items/TrainingPlanWarmupEditor.vue`, see [admin_training_forms.md](admin_training_forms.md#plan-steps)):
  - **Same for every day:** pick a warm-up and / or cool-down once, then **Put on days without one** (fills only empty days) or **Replace on all days**. **Remove from all days** asks first.
  - **Per day:** a 1 → 2 → 3 flow (Warm-up · Main workouts · Cool-down). Warm-up and cool-down are marked *optional*: an empty block means the day has none. Each block can:
    - hold up to 5 trainings, in order (↑ to move one up, × to remove);
    - add one with **+ Add warm-up / cool-down**;
    - copy another day's block with **Copy from…**.
  - The main workouts show for context, with a link back to step 2.
  - The picker (`items/TrainingPicker.vue`) has two modes:
    - **Warm-ups / Cool-downs** lists trainings whose role fits the block. The day's own categories come first (the types of its main workouts), then general ones, then the rest.
    - **Any workout** lists every training, so a normal workout can be used as a warm-up or cool-down. It gets an ⓘ "normal workout used here" mark, which is fine. Fitting ones stay on top.
- **Step 2 "Week":**
  - Each day card shows a line "Warm-up: … · Cool-down: …" with **Edit warm-up & cool-down**.
  - The main-workout search hides warm-up / cool-down-only trainings unless **Also show warm-ups / cool-downs** is ticked.
  - A warm-up / cool-down placed in the main list gets a yellow badge, and Review warns about it.
  - Day time and **Copy to…** include the warm-up and cool-down.
- Saving: `sessions.*.warmup_ids[]` / `sessions.*.cooldown_ids[]` (optional, ≤ 5 each, must exist) next to `training_ids[]`. Days are fully replaced as before (`TrainingPlanController::syncSessions`). A 422 on them opens step 3.

## App API

- **Training object** (`Api\Training\TrainingController::format`): `role` (`workout` | `warmup` | `cooldown` | `both`) and `suits` (`[]` = general).
- **`GET get_training/get_all_trainings`:**
  - `?role=warmup` / `?role=cooldown` also returns `both`; `?role=workout` returns only normal workouts.
  - `?suits=<category>` returns that category plus general ones.
  - Without the parameters, the list is unchanged (everything).
- **Plan session** (`Api\Training\TrainingPlanController::format`):

```json
{ "dayIndex": 0, "dayLabel": "Monday",
  "warmups":   [ /* training objects, in order; [] = no warm-up */ ],
  "workouts":  [ /* main workouts only */ ],
  "cooldowns": [ /* [] = no cool-down */ ] }
```

`workouts` is still the main block only, so older app builds keep working and simply don't show the warm-up / cool-down. Paid-plan locking applies to all three lists. The app should run a day as warm-ups → workouts → cool-downs, and let the climber skip the optional parts.

## Planner

`NextSessionPlanner` never recommends a warm-up / cool-down as a session:

- `PlannerStateLoader` passes only a day's **main** block as its `training_ids`;
- `trainingMeta` carries `role`;
- `allowed()` and `nextPlanSlot()` skip `Training::is_extra_role()` (warmup / cooldown / both).

If an admin puts a warm-up-only training in the main block, the planner takes the next main workout of that day. Feedback for a finished warm-up still counts in stress / recovery like any other training.

## Tests

`tests/Feature/Training/WarmupCooldownTest.php`:

- role / suits are saved; a workout's suits are cleared; a missing role is kept; invalid values give 422;
- plan blocks are stored in order, and the public `warmups` / `workouts` / `cooldowns` are correct, including empty ones; more than 5 in a block gives 422;
- the public list filters by role and suits;
- the planner takes the plan day's main workout and never a warm-up.
