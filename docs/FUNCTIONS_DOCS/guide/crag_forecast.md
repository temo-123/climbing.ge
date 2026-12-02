# Crag for today: forecast ranking

## Summary

The "Crag for today" picker on the outdoor list suggests the three best outdoor areas for any of the **next 5 days**, or for each area's **best day in those 5 days**. For every area it simulates the rock hour by hour over 8 days (3 past + 5 ahead): rain, rock drying, seepage after wet spells, snow and melt, dew and fog. It turns that into a climbing-conditions score where dryness counts most, then combines the score with the climber's grade band, sun / shade choice and the family filter.

## At a glance

| | |
|---|---|
| Where | Guide: outdoor list, collapsed "Crag for today" panel under the page head |
| Who | Everyone (public, no login) |
| Data | Weather from [Open-Meteo](https://open-meteo.com) (free, no API key), one request for all areas: 3 past + 5 forecast days. Area coordinates come from `articles.latitude` / `longitude` |
| Files | `guide/items/CragPickerComponent.vue`; backend `App\Services\CragForecastService`, `Api\Guide\OutdoorController::get_area_forecast` (+ `get_area_profiles`) |
| API | `GET /api/get_outdoor/get_area_forecast` |
| Cache | `outdoor_area_forecast`: 1 hour, or 10 minutes when Open-Meteo fails. Clear it with `php artisan cache:forget outdoor_area_forecast` |
| Technical reference | [GUIDBOOK.md](../../GUIDBOOK.md) (Crag for today) |

## How it works

**Backend (`CragForecastService::forecast`)**: the rain analysis decides, temperature only adjusts.

1. **One Open-Meteo request** for every published outdoor area with coordinates. It covers the last 3 days and the next 5, in Tbilisi time.
   - Hourly: `temperature_2m`, `dew_point_2m`, `rain`, `showers`, `snowfall`, `snow_depth`, `precipitation_probability`, `wind_gusts_10m`, `relative_humidity_2m`, `weather_code`, `cloud_cover`, `et0_fao_evapotranspiration`, `sunshine_duration`.
   - Daily: `sunrise`, `sunset`.

2. **Rock simulation, hour by hour over all 8 days** (`score_area()` + `drying_rate()`):
   - **Surface water** (capped at 3 mm). Each hour adds liquid rain plus **snowmelt**, where melt = the drop in snow depth while it is above 0 °C, with 1 cm of snow ≈ 1 mm of water. An hour without water takes off `(0.1 by day | 0.04 at night) + 2 × ET0`. ET0 is the forecast evaporation, which already includes sun, warmth, wind and humidity. That amount is then adjusted:
     - × (1 + gust / 80)
     - × 1.4 with sunshine on sunny sectors (× 1.1 on the others)
     - × 0.7 for shady-only areas
     - × 0.3 below 0 °C (ice)
     - × 0.3 in fog (humidity ≥ 95 %)
   - The rock is **wet** above 0.3 mm.
   - **Seepage store**: 25 % of all water soaks in (capped at 12 mm) and drains at `0.02 + 0.3 × ET0` per hour. Above 3 mm the rock has **damp streaks**. After a wet spell they last ≈ 2–3 days, even when the surface is dry.

3. **Climbing window** = daylight: from 09:00 (or later sunrise) to the last full hour before sunset, at most 19:00. In winter that is 8 hours.

4. **Hourly status** (`hour_status()`). Each status counts towards *climbable hours* by a weight:

| Status | When | Weight |
|---|---|---|
| `rain` | rain / showers ≥ 0.1 mm, snowfall ≥ 0.1 cm, or a thunderstorm code | 0 |
| `snow` | snow depth ≥ 5 cm | 0.1 |
| `wet` | surface water ≥ 0.3 mm | 0.2 |
| `damp` | seepage ≥ 3 mm, humidity ≥ 97 %, or temperature within 1° of the dew point | 0.55 |
| `risk` | rain chance ≥ 50 % | 0.7 (0.5 at ≥ 80 %) |
| `ok` | otherwise | 1 |

5. **Score (0–100)**:

| Part | Points |
|---|---|
| Rain / dryness | `min(1, climbable / target) × 65`, where target = 70 % of the window (at least 4 h) |
| Temperature | 20 when it "feels" 10–24 °C, then −1.5 per ° outside that range. Sunny sectors add up to +7° (× the share of sunshine) below 12 °C; shady sectors take −5° above 22 °C |
| Wind | 10, then −0.4 per km/h of gust above 35 |
| Humidity | 5, then −0.25 per % above 80 |
| Snowing (≥ 0.3 cm) | −20 |
| Freezing (high ≤ 3 °C) | −10 |

6. **Label**: great ≥ 75, good ≥ 55, fair ≥ 35, otherwise poor.
7. **Confidence**: today and tomorrow are high, day 3 is medium, days 4–5 are low.
8. **Reasons**, rain first:
   - `climb_hours` (n, of)
   - then `rain_until` / `rain_later` / `rain` / `snow` / `storm`, or `showers`
   - `snow_lying`
   - `dries_by` (n:00), `wet_rock` or `icy`
   - `seepage` or `dew`, or `dry` / `dry_days` (nothing in the 72 h before)
   - then `sun_warms`, `shade_cools`, `cold` / `hot` / `good_temp`, `windy`, `humid`
9. **Outlook per area** (`outlook()`):
   - `best_date` / `best_score`: the best day, with a far-off day needing 3 (medium) or 6 (low) more points to beat a sure one
   - `good_days`: days scoring ≥ 55
   - `streak`: the longest run of ≥ 2 good days, as `{ from, to, days }`

Response: `{ available, updated_at, days: ['Y-m-d' ×5], areas: { <id>: [ { date, score, label, icon, t_min, t_max, rain_mm, rain_prob, rain_before (72 h), climb_hours, window: [from, to], gust, wet_rock, confidence, hours: [{ h, s }], reasons } ] }, outlook: { <id>: { best_date, best_score, good_days, streak } } }`. When the API fails: `available: false`.

**Frontend (`CragPickerComponent.vue`)**
- **Day** chips: Today, Tomorrow, the next 3 weekday names, and **★ Best in 5 days**. They are shown only when the forecast is available.
  - For days 4–5, a hint says the forecast can still change.
  - In best mode each area is shown on its own best day, with a "Best day: Friday" line and a "Good n days in a row (Thu–Sat)" chip when it has a streak.
- The filters work as before: grade band, sun / shade, family. Areas with no routes in the band are dropped.
- **Ranking**: `0.7 × weather score + 0.3 × route fit`. Route fit = the area's route count in the band ÷ the highest count among the matching areas × 100. In best mode, medium days lose 3 points and low days lose 6.
- **Card**:
  - weather icon, temperature range, rain mm, rain chance and a coloured condition pill with the score
  - an **hourly daylight strip**: green dry, yellow rain possible, light blue damp, grey wet rock, blue rain, outlined snow lying. Its label reads "n climbable daylight hours"
  - a **5-day row** (weekday, icon, score coloured by label) with the shown day outlined
  - the first 3 weather reasons, then the sun / family / walk chips
- When all three suggestions are *poor*, a hint suggests another day or an indoor gym.
- **Without the forecast**, it falls back to ranking by route count, with the seasonal sun / shade pre-selection and the season hint.

## Rules
- Only published outdoor areas with coordinates and published sectors with routes appear (same as `get_area_profiles`).
- The service never throws: an HTTP error or a mismatch in the number of locations is logged as a warning and treated as "forecast unavailable".
- The thresholds are class constants plus `drying_rate()`, `hour_status()` and `score_day()`. If you change them, update the tables above.
