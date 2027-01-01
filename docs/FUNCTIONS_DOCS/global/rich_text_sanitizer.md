# Rich-text sanitizer

Editor texts and pasted embeds (Google map, meteoblue weather) are printed with `v-html`. They are cleaned with an allow-list when they are **saved**, so a script in a text can't run in a visitor's or an admin's browser.

## Flow

- `App\Services\Html\RichTextSanitizer::clean()` (package `symfony/html-sanitizer`) does the cleaning.
- `App\Models\Concerns\SanitizesHtml` calls it on every model save, for the changed columns in the model's `HTML_FIELDS`.
- Query-builder writes fire no model events. They call `Model::clean_html_fields($data)` first (`LocaleContentControllService`, `RouteController`, `ProductBrandController`).

## Rules

| | |
|---|---|
| Kept | text markup, lists, tables, images, links (`http`, `https`, `mailto`, `tel`), inline styles, editor classes and `data-*` |
| `<iframe>` | only hosts in `config/html.php` (subdomains included); another host loses its `src` |
| Removed | scripts, `on…` handlers, forms, `javascript:` links, SVG, `srcdoc`, styles with `position: fixed/sticky` or `url()` |
| Plain text | not touched (`M&M`, `<10 m`) |

- Older rows change only when that field is edited.
- **New `v-html` column:** add the trait and the column to `HTML_FIELDS`.
- **An embed stays empty after saving:** add its host to `config/html.php`.

## Tests

`tests/Feature/RichTextSanitizerTest.php`
