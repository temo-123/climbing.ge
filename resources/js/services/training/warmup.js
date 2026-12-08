// Warm-up / cool-down helpers shared by the training + plan admin forms.
// docs/FUNCTIONS_DOCS/training/warmup_cooldown.md
export const ROLES = ['workout', 'warmup', 'cooldown', 'both']
export const SUITS = ['fingerboard', 'campus', 'strength', 'endurance', 'flexibility', 'yoga', 'climbing']
export const BLOCKS = ['warmup', 'main', 'cooldown']

export function role_of(t) {
    return (t && t.role) || 'workout'
}

/** Can be used in this block by its role ('warmup' | 'cooldown'); a 'both' fits either. */
export function fits_block(t, block) {
    const r = role_of(t)
    return r === 'both' || r === block
}

/** Only a warm-up / cool-down (not offered as a main workout by default). */
export function is_extra(t) {
    return role_of(t) !== 'workout'
}

/** Suits one of these categories; an empty `suits` = general = fits everything. */
export function suits_any(t, cats) {
    const s = Array.isArray(t && t.suits) ? t.suits : []
    if (!s.length || !cats || !cats.length) return true
    return s.some(c => cats.includes(c))
}

/** Seconds of a training from its steps (0 = untimed / unknown). */
export function training_seconds(t) {
    if (!t || !Array.isArray(t.steps)) return 0
    return t.steps.reduce((n, s) => n + (parseInt(s.duration_seconds, 10) || 0), 0)
}

/** A plan session with every list present (old data has only training_ids). */
export function normalize_session(s) {
    s.training_ids = Array.isArray(s.training_ids) ? s.training_ids : []
    s.warmup_ids = Array.isArray(s.warmup_ids) ? s.warmup_ids : []
    s.cooldown_ids = Array.isArray(s.cooldown_ids) ? s.cooldown_ids : []
    return s
}

/** Plan session from the admin API (plan_session_trainings with block) → form session. */
export function session_from_api(session) {
    const rows = [...(session.plan_session_trainings || [])].sort((a, b) => a.sort_order - b.sort_order)
    const ids = block => rows.filter(r => (r.block || 'main') === block).map(r => r.training_id)
    return {
        day_index: session.day_index,
        day_label: session.day_label,
        warmup_ids: ids('warmup'),
        training_ids: ids('main'),
        cooldown_ids: ids('cooldown'),
    }
}
