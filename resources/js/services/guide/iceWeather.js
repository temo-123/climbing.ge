// Ice weather block (IceWeatherComponent.vue): totals and chart geometry.
// Data: /get_ice_weather/{id} — docs/FUNCTIONS_DOCS/guide/ice_weather.md

/** The last `past` finished days + today + the forecast. */
export function days_in_range(days, today, past) {
    const first = days.findIndex(d => d.date >= today);
    const from = first === -1 ? days.length : first;
    return days.slice(Math.max(0, from - past));
}

/** Totals of a list of days. Frost / thaw day = daily mean below / above 0 °C. */
export function totals(days) {
    if (!days.length) return null;
    const sum = (k) => Math.round(days.reduce((s, d) => s + d[k], 0) * 10) / 10;
    return {
        days: days.length,
        frost: days.filter(d => d.t_mean < 0).length,
        thaw: days.filter(d => d.t_mean > 0).length,
        t_min: Math.min(...days.map(d => d.t_min)),
        t_max: Math.max(...days.map(d => d.t_max)),
        snow: sum('snow_cm'),
        rain: sum('rain_mm'),
    };
}

/** Round temperature ticks that always hold 0. */
export function temp_scale(days) {
    const low = Math.min(0, ...days.map(d => d.t_min));
    const high = Math.max(0, ...days.map(d => d.t_max));
    const step = high - low > 24 ? 10 : 5;
    const min = Math.floor(low / step) * step;
    const max = Math.max(step, Math.ceil(high / step) * step);
    const ticks = [];
    for (let t = min; t <= max; t += step) ticks.push(t);
    return { min, max, ticks };
}

/** "−5", "+3", "0" — a real minus sign, whole degrees */
export function degrees(t) {
    const n = Math.round(t);
    return n > 0 ? '+' + n : (n < 0 ? '−' + Math.abs(n) : '0');
}
