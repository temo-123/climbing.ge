# IndexNow — instant reindexing on Bing, Yandex and others

[IndexNow](https://www.indexnow.org) lets a site tell search engines "this URL was added, changed or removed" instead of waiting for their next crawl. One submission to `api.indexnow.org` is shared with every participating engine: **Bing** (and so DuckDuckGo, Ecosia, Yahoo and ChatGPT search, which use Bing's index), **Yandex**, Seznam, Naver, Yep.

**Google does not take part.** For Google the signals are the sitemap's `<lastmod>` (regenerated daily), internal links, and "Request indexing" in Search Console (the SEO dashboard's Indexing tab links straight to it). Google's Indexing API is only for job postings and livestream videos, so it isn't used.

## Flow

1. `INDEXNOW_KEY` in `.env`: any 8–128 characters `[A-Za-z0-9-]`, e.g. `openssl rand -hex 16`. Empty = off, nothing is sent.
2. The key proves ownership: `https://<host>/<key>.txt` answers the key on every subdomain (`SeoFilesController@indexnow_key`, registered in `routes/web.php` before the SPA catch-alls; any other `*.txt` name answers 404).
3. `php artisan app:indexnow` (scheduled **hourly at :20**, `--since=65`): the en + ka URLs of every article, event, product, service, tour, post, summit and film whose `updated_at` is in the last 65 minutes. Unpublished ones are sent too: they now answer 404 / noindex, so the engines drop them.
4. `App\Services\Seo\IndexNowService::submit()` posts one request per host (`host`, `key`, `keyLocation`, `urlList` ≤ 10 000). 200 / 202 = accepted; other answers are logged (`403` = key file not reachable, `422` = URL not on that host, `429` = too many).

## Commands

| Command | What |
|---|---|
| `php artisan app:indexnow` | pages changed in the last 65 minutes |
| `php artisan app:indexnow --since=1440` | the last day |
| `php artisan app:indexnow --all` | every URL of the generated sitemaps (once, after enabling) |
| `php artisan app:indexnow --dry` | list the URLs, send nothing |

## Setup (once)

1. `INDEXNOW_KEY=<key>` in `.env`, then `php artisan config:cache`.
2. Check `https://climbing.ge/<key>.txt` and `https://shop.climbing.ge/<key>.txt` show the key.
3. `php artisan app:indexnow --all`.
4. In Bing Webmaster Tools → IndexNow, the submitted URLs appear within a day. (Bing Webmaster can import the sites straight from Search Console.)
