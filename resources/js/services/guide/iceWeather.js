// Ice weather block (IceWeatherComponent.vue, WeatherColumnsChart.vue): chart geometry and what
// the visitor wants to see. Data: /get_ice_weather/{id} — docs/FUNCTIONS_DOCS/guide/ice_weather.md

/** The last `past` finished days + today + the forecast. */
export function days_in_range(days, today, past) {
    const first = days.findIndex(d => d.date >= today);
    const from = first === -1 ? days.length : first;
    return days.slice(Math.max(0, from - past));
}

/**
 * Chart columns: one per day, or one per week when days would be too thin. Weeks are counted back
 * from today and forward from tomorrow, so a column is never half past, half forecast.
 */
export function group_days(days, today, weekly) {
    const size = weekly ? 7 : 1;
    const past = days.filter(d => d.date <= today);
    const next = days.filter(d => d.date > today);
    const groups = [];
    for (let end = past.length; end > 0; end -= size) groups.unshift(past.slice(Math.max(0, end - size), end));
    for (let i = 0; i < next.length; i += size) groups.push(next.slice(i, i + size));

    const round = (n) => Math.round(n * 10) / 10;
    const mean = (list, k) => {
        const v = list.map(d => d[k]).filter(n => n !== null && n !== undefined);
        return v.length ? round(v.reduce((s, n) => s + n, 0) / v.length) : null;
    };
    return groups.map(g => ({
        from: g[0].date,
        to: g[g.length - 1].date,
        future: g[0].date > today,
        t_mean: mean(g, 't_mean'),
        t_min: Math.min(...g.map(d => d.t_min)),
        t_max: Math.max(...g.map(d => d.t_max)),
        snow: round(g.reduce((s, d) => s + d.snow_cm, 0)),
        rain: round(g.reduce((s, d) => s + d.rain_mm, 0)),
        last_year: mean(g, 'last_year'),
        average: mean(g, 'average'),
    }));
}

/** Round ticks that always hold 0: at least up to `min_top`, and down to −min_top when something is below 0. */
export function column_scale(values, min_top) {
    const list = values.filter(v => v !== null);
    const high = Math.max(min_top, ...list);
    const low = Math.min(0, ...list);
    const bottom = low < 0 ? Math.min(-min_top, low) : 0;
    const step = [1, 2, 5, 10, 20, 50, 100, 200].find(s => (high - bottom) / s <= (bottom ? 6 : 3)) || 500;
    const min = Math.floor(bottom / step) * step;
    const max = Math.ceil(high / step) * step;
    const ticks = [];
    for (let t = min; t <= max; t += step) ticks.push(t);
    return { min, max, ticks };
}

/** SVG path through [x, y] points; null = a gap. */
export function line_path(points) {
    let pen = 'M';
    return points.map(p => {
        if (!p) { pen = 'M'; return ''; }
        const part = pen + p[0].toFixed(1) + ' ' + p[1].toFixed(1);
        pen = 'L';
        return part;
    }).join('');
}

/** YYYY-MM-DD + days */
export function add_days(date, n) {
    const d = new Date(date + 'T12:00:00Z');
    d.setUTCDate(d.getUTCDate() + n);
    return d.toISOString().slice(0, 10);
}

/** Everything a visitor can switch off. The ice trend and the safety note always stay. */
export const OPTIONS = ['statistics', 'last_year', 'average', 'chart', 'forecast', 'snow', 'rain', 'notes', 'table'];

// chart lines, switched with the buttons above the chart; last year's starts hidden (two lines are hard to read)
const LINES = ['line_last_year', 'line_average'];
const DEFAULT_HIDDEN = ['line_last_year'];

const VIEW_KEY = 'ice_weather_view_2';

export function load_view() {
    try {
        const view = JSON.parse(localStorage.getItem(VIEW_KEY));
        if (view && Array.isArray(view.hidden)) return { past: view.past, hidden: view.hidden.filter(o => [...OPTIONS, ...LINES].includes(o)) };
    } catch (e) { /* private mode or broken value */ }
    return { hidden: [...DEFAULT_HIDDEN] };
}

export function save_view(view) {
    try { localStorage.setItem(VIEW_KEY, JSON.stringify(view)); } catch (e) { /* private mode */ }
}
