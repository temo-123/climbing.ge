# Ice weather: history, statistics and forecast

Ice depends on the weeks before, not on today. Every ice climbing page shows the weather of the last weeks together with the next days, the totals of the period, and how the ice has probably changed.

## At a glance

| | |
|---|---|
| Where | Guide → ice climbing pages, section "Ice weather" after the optional meteoblue widget (`ArticleTextBlocksComponent.vue`). It also appears in the right menu |
| Who | Everyone |
| Which areas | Category `ice`, `published` 1 or 2, with a map pin (`articles.latitude` / `longitude`). Add the pin in the admin map editor; the weather comes with the next update |
| Data | [Open-Meteo](https://open-meteo.com), daily values, Tbilisi time. Saved in `article_weather_days` |
| Update | `php artisan app:ice-weather`, scheduled every 3 hours at :25. Visitors never trigger a call |
| Files | `app/Services/IceWeatherService.php`, `app/Console/Commands/IceWeather.php`, `Api/Guide/IceWeatherController.php`, `guide/items/IceWeatherComponent.vue`, `services/guide/iceWeather.js` |
| API | `GET /api/get_ice_weather/{article_id}` |
| Tests | `tests/Feature/IceWeatherTest.php` |

**First time on a server:** `php artisan migrate`, then `php artisan app:ice-weather` (fills the last 92 days at once; later days are kept forever).

**Licence:** the free Open-Meteo API is for non-commercial use. With a paid plan set `OPEN_METEO_API_KEY` in `.env` (and run `config:cache`); the service then uses the customer address. `CragForecastService` still uses the free address.

## Saving (`sync()`)

- One row per area and day: min / max / mean temperature, snow (cm), rain incl. showers (mm), and the pin it was read for.
- `is_forecast = 1` for today and later. A day becomes history only when it is read again after it ended. If cron stops, old forecasts are left out, never shown as history.
- Days read per run: 3 normally (the model corrects the last days), the whole gap after a stop, 92 for a new or moved pin (the most the forecast API gives back). Rows older than that keep the values of the old pin.
- When Open-Meteo fails, the saved days stay, a warning is logged and the command ends with an error.

## Ice trend (an estimate)

*Frost left* = going day by day through the saved 90 days, a mean below 0 °C adds its degrees, a mean above takes them away, never below 0.

| State | Rule (now against 7 days ago) | Text |
|---|---|---|
| `little` | less than 10 left (and it was below 15) | Probably too little frost for solid ice |
| `growing` | +5 or more | Ice has probably grown this week |
| `melting` | −5 or more | Ice is probably weaker than a week ago |
| `stable` | between | Ice has probably changed little this week |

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

## The block

- **Periods:** last 14, 30 (default) or 90 days; phones start with 14. The forecast is always added on the right, shaded.
- **Statistics** count finished days only: frost days, thaw days (mean below / above 0 °C; exactly 0 is neither), coldest, warmest, snow, rain.
- **Chart (own SVG):** one bar per day from min to max, blue below 0 °C and orange above, with snow and rain rows under it. Mouse, touch or ← → shows a day's numbers above the chart. "All days as a table" has the same numbers.
- Hidden when there is no data, and when no shown day goes below 0 °C (summer).
- Month and weekday names are our own texts: Chrome has no Georgian dates.

## Rules

- **Never write "safe".** The block says "probably" and always shows the warning: a weather model, not a measurement, and it knows nothing about water flow, sun or avalanches.
- Open-Meteo must stay named with a link (data licence CC BY 4.0).
