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

## Backend rules worth knowing
- `validate()` returns only keys that have rules, so `steps.*.label|instructions|image_url|image` have explicit rules. Without them, every save dropped step labels, instructions and kept images. That made a shop-product training impossible to edit: after one save its steps had no images.
- Plan sessions: `sessions.*.training_ids.*` must exist in `trainings` (a 422, not an FK 500).
