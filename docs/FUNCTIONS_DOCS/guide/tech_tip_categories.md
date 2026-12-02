# Tech tip categories

Tech tips are articles with `category = 'tech_tip'`. Each tip can have **one** optional category (Knots, Belaying, Gear…), used to sort and filter tips.

## Data

- `tech_tip_categories`: `id`, `us_name`, `ka_name`, `sort_num` (lower first, then `id`), timestamps. Model `App\Models\Guide\Tech_tip_category` (`ordered()` scope).
- `articles.tech_tip_category_id`: nullable FK, **ON DELETE SET NULL**, so deleting a category leaves its tips uncategorised.
- Relation `Article::tech_tip_category()`.
- Migration: `2026_12_02_120000_create_tech_tip_categories_table.php`.

## API

| Method | URL | Notes |
|---|---|---|
| GET | `/api/get_tech_tip_category/get_all_categories` | Public. Ordered list + `tips_count` (published tips only) |
| GET | `/api/set_tech_tip_category/get_editing_category/{id}` | `article.show` |
| POST | `/api/set_tech_tip_category/add_category` | `article.add`. Body `{ data: { us_name, ka_name, sort_num } }` |
| POST | `/api/set_tech_tip_category/edit_category/{id}` | `article.edit` |
| DELETE | `/api/set_tech_tip_category/del_category/{id}` | `article.del` |
| POST | `/api/set_tech_tip_category/bulk_delete` | `article.del`. Body `{ ids: [] }` |

Categories use the **`article` permissions**, the same ones that manage the tips themselves, so there is no separate permission subject.

Tip payloads include the category (`id, us_name, ka_name, sort_num`):
- `get_article/get_category_articles/tech_tip` (admin table)
- `get_article/get_locale_articles/tech_tip/{lang}` (public block): `global_data.tech_tip_category`

Saving an article: `Admin\Guide\ArticleController::normalize_tech_tip_category()` stores the id only for `tech_tip` articles and only if the category exists; anything else (`''`, `0`, other categories) becomes `null`.

## Admin (user panel → Articles → tech_tip)

`articleListComponent.vue`:
- **Tab 1, tips**: a *Category* column, plus a *Filter by category* select that filters on the client side against `all_tech_tips`.
- **Tab 2, Categories**: id, English and Georgian names, sort order, number of tips (all tips, published or not), edit and delete. *Add* and *edit* open `items/modal/tab_modals/TechTipCategoryModalComponent.vue` (one modal; `open_modal()` adds, `open_modal(id)` edits). Bulk delete is supported.
- Article add/edit form (`forms/{add,edit}_forms/GlobalDataFormComponent.vue`): a *Category* select shown only for `tech_tip` (*Without category* = `null`).

## Public site (guidebook home → `TechtipsComponent.vue`)

- **Filter chips** above the slider: *All* plus each category that has at least one loaded tip, in `sort_num` order. The chips are hidden when no tip has a category. Clicking a chip filters the slider; the slider is re-keyed so it restarts from the first card.
- **Card badge**: an accent `cg-chip` with a tag icon above the tip title, named in the current locale (`ka_name` on `/ka/`, otherwise `us_name`).

i18n: `admin.tech_tip_categories.*`, `guide.tech_tips.*` (en + ka).
