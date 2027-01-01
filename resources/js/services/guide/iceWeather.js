// Ice weather block (IceWeatherComponent.vue): chart geometry and what the visitor wants to see.
// Data: /get_ice_weather/{id} — docs/FUNCTIONS_DOCS/guide/ice_weather.md

/** The last `past` finished days + today + the forecast. */
export function days_in_range(days, today, past) {
    const first = days.findIndex(d => d.date >= today);
    const from = first === -1 ? days.length : first;
    return days.slice(Math.max(0, from - past));
}

/** Round temperature ticks that always hold 0. */
export function temp_scale(days) {
    const all = days.flatMap(d => [d.t_min, d.t_max, d.last_year ?? 0, d.average ?? 0]);
    const low = Math.min(0, ...all);
    const high = Math.max(0, ...all);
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

/** Everything a visitor can switch off. The ice trend and the safety warning always stay. */
export const OPTIONS = ['statistics', 'last_year', 'average', 'chart', 'forecast', 'snow', 'rain', 'notes', 'table'];

const VIEW_KEY = 'ice_weather_view';

export function load_view() {
    try {
        const view = JSON.parse(localStorage.getItem(VIEW_KEY)) || {};
        return { past: view.past, hidden: (Array.isArray(view.hidden) ? view.hidden : []).filter(o => OPTIONS.includes(o)) };
    } catch (e) {
        return { hidden: [] };
    }
}

export function save_view(view) {
    try { localStorage.setItem(VIEW_KEY, JSON.stringify(view)); } catch (e) { /* private mode */ }
}
