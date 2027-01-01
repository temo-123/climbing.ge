# Ice weather: history, statistics and forecast

Ice depends on the weeks before, not on today. Every ice climbing page shows the weather of the last weeks together with the next days, the totals of the period, and how the ice has probably changed.

## At a glance

| | |
|---|---|
| Where | Guide → ice climbing pages, section "Ice weather" after the optional meteoblue widget (`ArticleTextBlocksComponent.vue`). It also appears in the right menu |
| Who | Everyone |
| Which areas | Category `ice`, `published` 1 or 2, with a map pin (`articles.latitude` / `longitude`). Add the pin in the admin map editor; the weather comes with the next update |
| Data | [Open-Meteo](https://open-meteo.com), daily values, Tbilisi time. Saved in `article_weather_days` |
| Update | `php artisan app:ice-weather`, scheduled every 3 hours at :25. As a safety net a page visit updates it too, see *Without cron* |
| Files | `app/Services/IceWeatherService.php`, `app/Console/Commands/IceWeather.php`, `Api/Guide/IceWeatherController.php`, `guide/items/IceWeatherComponent.vue`, `guide/items/WeatherColumnsChart.vue`, `services/guide/iceWeather.js` |
| API | `GET /api/get_ice_weather/{article_id}` |
| Tests | `tests/Feature/IceWeatherTest.php` |

**First time on a server:** only `php artisan migrate`. The first visit to an ice page (or the next scheduled run) reads the last 92 days, then the earlier years back to 2022 (about 10 seconds for 5 areas); later days are kept forever.

**Without cron (`refresh_if_needed()`):** an area without weather is read during the visit (about a second, the rest of the page doesn't wait); weather older than 7 hours is read after the answer was sent. All visits together start at most one update in 10 minutes, also when Open-Meteo is down. Missing earlier years are read by the queue worker (`Artisan::queue`) or the next scheduled run.

**Licence:** the free Open-Meteo API is for non-commercial use. With a paid plan set `OPEN_METEO_API_KEY` in `.env` (and run `config:cache`); the service then uses the customer address. `CragForecastService` still uses the free address.

## Saving (`sync()`)

- One row per area and day: min / max / mean temperature, snow (cm), rain incl. showers (mm), and the pin it was read for.
- `is_forecast = 1` for today and later. A day becomes history only when it is read again after it ended. If cron stops, old forecasts are left out, never shown as history.
- Days read per run: 3 normally (the model corrects the last days), the whole gap after a stop, 92 for a new or moved pin (the most the forecast API gives back). Rows older than that keep the values of the old pin.
- When Open-Meteo fails, the saved days stay, a warning is logged and the command ends with an error.

## Last year and the average

- **Source:** Open-Meteo's *historical forecast* API, from `HISTORY_FROM` = 2022-01-01. Checked in January 2027 for the 5 areas, 5 Oct – 25 Dec 2026: the same values as our own days. The climate archive (ERA5) was 1–2° colder in the mountains, so **don't mix it in**: every winter would look warmer than normal. Data before 2022 comes from that archive too.
- `backfill()` reads one year per call, newest first, and goes on where it stopped.
- **Last year** = the same calendar days one year earlier. **Average** ("Usual") = all other years with at least 90 % of the days (2 years or more); the years are named under the tiles. For a chosen past winter the later years count too. It is an average of a few years, not a climate normal (30 years), and grows by one year every year.
- A year is named after its last day: in January, "last year" can hold days of the December before.
- Chart lines and bars are daily means. The average line uses the day ± 3 days of every year, because one day alone jumps too much. 29 February is left out of other years.

API: `statistics: {"14"|"30"|"90": {now, last_year, average, years: [from, to]}}`; with `?from=Y-m-d&to=Y-m-d` the answer is `{available, days, statistics: {now, last_year, average, years}}` for those days only (422 for wrong dates). Each part is `{days, frost, thaw, t_mean, t_min, t_max, snow, rain}` or null; `days[].last_year`, `days[].average` = mean temperature or null.

## Ice trend (an estimate)

*Frost left* = going day by day through the saved 90 days, a mean below 0 °C adds its degrees, a mean above takes them away, never below 0.

| State | Rule (now against 7 days ago) | Text "now" |
|---|---|---|
| `little` | less than 10 left (and it was below 15) | Probably not enough frost yet for solid ice |
| `growing` | +5 or more | Probably stronger than a week ago |
| `melting` | −5 or more | Probably weaker than a week ago |
| `stable` | between | Probably about the same as a week ago |

`next` compares today with the last forecast day in the same way. No trend when one of the last 7 days is missing.

## Notes

| Note | When |
|---|---|
| thaw | 2 or more days with a mean above 0 °C in the last 7 |
| rain | 2 mm or more in the last 3 days |
| snow | 10 cm or more in the last 3 days (check the avalanche danger) |
| brittle | today's mean −5 °C or lower and at least 6° colder than the warmest of the last 3 days |
| thaw_coming | frost today, and a forecast day with a mean above 0 °C |

The limits are rules of thumb, not yet checked by an ice climbing expert. They are constants / conditions in `IceWeatherService`; change this page with them.

## The block (top to bottom)

1. **Two cards:** ice now compared with a week ago, and the next 6 days. Blue = growing, orange = melting / too little frost, grey = about the same.
2. **Safety note**, always visible: an approximate computer analysis, check the ice again yourself.
3. **Before you go:** the notes above as sentences.
4. **Period:** last 14, 30 (default) or 90 days (phones start with 14), or **Choose dates**: any dates from 2022 to the last forecast day, 2 to 366 days, starting before today. The chosen dates are not remembered for the next visit.
5. **Numbers:** one tile per value with "Previous year" and "Usual" under it, and one sentence: "4.4° warmer than usual · 5.6° warmer than the previous year" (less than 0.5° = about the same). Only finished days count. A mean of exactly 0 °C is neither a frost day nor a thaw day.
6. **Three simple charts** (`WeatherColumnsChart.vue`), one question each:
   - *Frost or thaw?* One bar per day from the **daily mean**: down and blue = frost, up and orange = thaw. Don't go back to min–max bars with mean lines over them: people could not read them. "Compare with" adds the usual line (on) and last year's line (off at first).
   - *New snow* and *Rain*. Without any, a sentence replaces the chart.
   - The forecast is shaded and paler. When a day would be thinner than 5 px, each bar is a **week** (temperature averaged, snow and rain added up); a week never mixes past and forecast days.
   - Mouse, touch or ← → marks the same day in all three charts and shows its numbers in the box above, which stays in view while scrolling.
7. **All days as a table** and **Choose what to show** (statistics, previous year, usual values, charts, forecast, snow, rain, advice, table). Saved in the browser with the period (`localStorage.ice_weather_view_2`). The cards and the safety note can't be switched off. A place in the code can drop options with `:without="['table', 'rain']"`. New option: add it to `OPTIONS` in `iceWeather.js` and an `option_…` text.

Hidden when there is no data, and when no day of the last 90 and the forecast goes below 0 °C (summer). Month and weekday names are our own texts: Chrome has no Georgian dates.

## Rules

- **Never write "safe".** The block says "probably" and always shows the safety note: a weather model, not a measurement, and it knows nothing about water flow, sun or avalanches.
- Open-Meteo must stay named with a link (data licence CC BY 4.0).

## Wording (en / ka)

Georgian is the main language here. Keep these choices when a text changes:

- "Previous year" / „წინა წელს“, never "last year" / „შარშან“: the visitor can choose an old winter.
- A frozen waterfall is „ჩანჩქერი“ or just „ყინული“. „ყინულვარდნილი“ is a glacier icefall.
- Frost = „ყინვა“, thaw = „დათბობა“, charts = „დიაგრამები“ everywhere in the block.
- No lone endings („დან“, „მდე“) as labels, and no ending glued to a date: put the date after a colon.
- Forecasts and ice states stay careful: "probably", "may" / „სავარაუდოდ“, „შეიძლება“.
