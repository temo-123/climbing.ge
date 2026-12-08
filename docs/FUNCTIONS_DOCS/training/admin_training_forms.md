# Admin training forms (user panel CMS)

Training add/edit (`TrainingAddComponent` / `TrainingEditComponent`), plan add/edit (`TrainingPlan*Component`) and price-category form (`TrainingCategoryGroupFormComponent`) in `resources/js/components/user/pages/trainings/`. Backend: `Api/User/Admin/Training/TrainingController`, `TrainingPlanController`. Tests: `tests/Feature/Training/TrainingAdminFormsTest.php`.

## Leaving a form
Every form has `is_back_action_query` + `beforeRouteLeave`: the Back button and the browser back both ask `common.confirm_leave_unsaved` (same as the article forms). A successful save sets the flag to `false` before redirecting to the list, so saving never asks.

## Errors
422 → the field messages list at the top. Any other failure → one generic message (`admin.training.save_failed_error` / `common.server_error_try_again`) — never a silent failure. The page scrolls to the top.

## Shop product vs Linked Products
- **General info → shop-product block** (own coloured block at the top of the tab: dashed grey in Custom mode, accent border + soft accent background in Shop Product mode). Training mode + category → subcategory → product picker → `trainings.product_id` (app: `productId`) — the one product the training is *built for*; requires an image on every step. The block also shows how many linked products there are, with a button to the Linked Products tab.
- **Linked Products tab** → `training_products` pivot (app: `productIds`) — every product the training *also works on*. The planner allows the training for a user who owns **any one** of them, even if their equipment list lacks the type's equipment (`NextSessionPlanner::allowed`).
- On save, the main `product_id` is always added to the linked list (`TrainingController::linkedProductIds`), so owning the main board counts too.

## Steps tab — `items/TrainingStepsEditor.vue`
Shared by Add and Edit. Edits `form.steps` in place; a step is `{ phase, label (≤120), duration_seconds, instructions, image_url (saved), _imageFile (new upload) }` — `new_step()` builds one.

- **Compact list:** each step is a collapsed row (number, image thumbnail, coloured phase badge, label, duration, "No image" badge in shop-product mode). Click to open the full editor (same fields as before). Expand / collapse all.
- **Reorder / duplicate:** ↑ ↓ ⧉ on each row. Keys are stable per step (WeakMap uid), so removing or moving a step never moves another step's image.
- **Images:** click the 16:9 box or drop a file onto the step card; crop (16:9) + compression as in `single_image_*`. Remove clears both the new file and the saved `image_url`.
- **Animated GIFs (cover + steps, up to 30 MB each):** a GIF skips the crop and the compression (both go through a canvas, which keeps only the first frame). This is set by `keep_gif_animation_prop` (`image_crop_mixin`): on by default in `TrainingStepsEditor`, passed `true` to the cover widget. The server stores an animated GIF or animated WEBP **as-is** (`ImageControllService::animated_image_upload()`, which checks the file bytes and keeps its own `.gif`/`.webp` extension). Static images, including a single-frame GIF, still go through the normal webp convert + resize. Other admin image widgets are unchanged and still flatten GIFs.
- **Shared step files are sent once:** `buildStepsFormData()` uploads a file that several steps share (from "use for all «Hang» steps" or bulk fill) only for the first step. Later steps send `steps[i][image_from]=<first index>`, and `syncSteps()` reuses that step's uploaded URL. This keeps big GIFs under the 100 MB `post_max_size` and stores one copy instead of one per step.
- **Bulk upload:** "Upload images for steps" (multi-select) fills the steps **without** an image, in order, files sorted by name (numeric-aware: `2.jpg` before `10.jpg`). Dropping several files on a step fills that step and the next empty ones.
- **Same image for a phase:** "Use for all «Hang» steps without an image" copies a step's image to every other empty step of that phase.
- **Summary:** step count · total time · steps with an image.
- **Effort phase follows the training type** (`WORK_PHASE` / `work_phase_for()` in the editor): fingerboard & campus → `hang`, strength & endurance → `work`, flexibility → `stretch`. It drives Generate steps, the phase of a new "Add Step", the formula's time label (Hang / Work / Stretch-hold time) and the generate hint. Changing the type offers to convert the existing steps of the old effort phase (and the phase word in their labels, e.g. "Set 1 • Hang 2" → "Set 1 • Stretch 2"). On Edit this only reacts to the admin's change, not to loading the training. Note: the adaptive planner scales `hang`/`work` durations but leaves `stretch` alone (by design — flexibility isn't progressed).
- **Campus = untimed hangs, timed recover** (`isCampus` in Add/Edit): Generate steps builds hang → hang → hang → recover → hang …. Each hang has `duration_seconds = 0` (no timer, the climber taps Done), there is no `rest` between hangs, and the `recover` between sets uses Recover Time. The Hang Time and Rest Time inputs are hidden, and on save `hang_time` and `rest_time` are sent as `0`. In the steps editor (`untimed_work` prop = `isCampus`), hang steps show a **No timer** badge instead of "0s". Their duration field is replaced by a note, "Add step" and switching a step to Hang set it to 0, the total time leaves them out, and `buildStepsFormData()` always sends `0` for them. Any 0 s step in any training also shows **No timer**.
- **Generate steps from formula:** effort → rest → … → effort per set (rest only *between* reps), one recover between sets; never a rest before/after a recover. Labels: `generated_work_label` ("Set {set} • {phase} {rep}").
- **Shop-product mode** requires an image on every step; on save, the form switches to the Steps tab and lists the step numbers that are missing one.

## Plan steps — `items/TrainingPlanForm.vue`
Plan add and edit share one form: the pages (`TrainingPlanAddComponent` / `TrainingPlanEditComponent`) only load, save and show errors. The form is five numbered steps in a stepper. Each tile shows its number, title and a short state ("3 days · 5 workouts", "optional", "2 notes"): green ✓ = done, yellow ! = something to fix. Every step has a one-line help under its title and **Back / Next: <step>** buttons at the bottom. Steps can be opened in any order, and **Save** (toolbar, or the last step) works from anywhere.

1. **Basics:**
   - name (with an example placeholder);
   - emoji, typed or chosen from quick picks;
   - level as four cards with a short "who is it for" each;
   - tagline (one line under the name in the app's list);
   - description and coach note (with placeholders);
   - published and paid categories.
2. **Week:** `TrainingPlanWeekEditor` (below).
3. **Warm-up & cool-down** (optional): `TrainingPlanWarmupEditor`, see [warmup_cooldown.md](warmup_cooldown.md#admin).
4. **Georgian** (optional): the KA fields. The English name / tagline show as placeholders, and the English description / coach note show under their boxes.
5. **Review:**
   - a summary card (emoji, name, level, days / week, weeks, public, free / paid);
   - a list of checks, each with a **Fix** link to its step. **Errors:** no name, no training days, a day without a main workout, a training that no longer exists. **Warnings:** a non-public training (the app hides it), a warm-up / cool-down in the main workouts, a public plan without Georgian text;
   - a Monday → Sunday table: warm-up · main workouts · cool-down · time, and rest days.

A 422 opens the step that holds the first wrong field:

- warm-up / cool-down → step 3;
- other `sessions.*`, days per week or weeks → step 2;
- translations → step 4;
- anything else → step 1.

## Weekly schedule — `items/TrainingPlanWeekEditor.vue`
Plan add/edit, step 2. Shared by Add and Edit; edits `form.sessions` in place and `days_per_week` / `weeks` through `v-model:`. A session is `{ day_index (0 = Mon … 6 = Sun), day_label, warmup_ids[], training_ids[], cooldown_ids[] }` (`training_ids` = the main workouts). Sessions are fully replaced on save; list order = the order the climber does them.

- **Program length** (`weeks`, 0 = ongoing) with the total number of sessions. **Days per week** is not typed any more once there is a schedule: it follows the number of training days, set when the schedule changes, including when an old plan with a different number loads. With no training days the number input stays.
- **Week strip:** seven tiles, Monday first. A training day is filled with the accent colour and shows its workout count; a rest day is dashed with a +. Clicking a rest day makes it a training day; clicking a training day scrolls to its card. A weekday can only hold one day (`day_index` is unique per plan), so duplicates can't be made.
- **Summary:** training days · rest days · workouts · about how long per week (from the trainings' step durations).
- **Day card:** weekday, workout count and time. **Move to** another free weekday, **Copy to…** a free weekday (same workouts and custom name), **Make rest day** (asks first if the day has workouts). **Session name** (`day_label`, ≤ 40) is what the app shows. It defaults to the English weekday ("Monday", the app's base language), an emptied field falls back to it on blur, and a default name follows the day when it is moved.
- **Workouts:** numbered in order, with type, difficulty, duration, and a "Not public" badge for an unpublished training. ↑ ↓ reorder, × removes. **Add:** type to search, filter by type, click a result or press Enter for the first one. The same training may be added twice (e.g. a warm-up repeated).
- Each day card shows its warm-up / cool-down in one line, with **Edit warm-up & cool-down** (→ step 3). The main-workout search hides warm-up / cool-down-only trainings unless **Also show warm-ups / cool-downs** is ticked, and a warm-up in the main list gets a yellow badge. Day time and **Copy to…** include the warm-up and cool-down.
- A 422 on any `sessions.*` field opens this step.

## Backend rules worth knowing
- `validate()` returns only keys that have rules, so `steps.*.label|instructions|image_url|image` have explicit rules. Without them, every save dropped step labels, instructions and kept images. That made a shop-product training impossible to edit: after one save its steps had no images.
- Plan sessions: `sessions.*.training_ids.*` must exist in `trainings` (a 422, not an FK 500).
