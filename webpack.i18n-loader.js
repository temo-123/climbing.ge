// Splits the frontend translation files (resources/lang/i18n/{en,ka}.json) by audience.
// The admin panel strings (`admin.*`) are ~45% of each file, and every public page downloaded
// them in its first script (docs/FRONTEND/FRONTEND.md#bundle--boot).
//
//   import en from ".../en.json?public"  → everything, but `admin` cut to PUBLIC_ADMIN below
//   import en from ".../en.json?admin"   → only `admin` (merged in by entries/user.js)
//
// A public-site component (or anything it imports, e.g. the Quill editors) that uses an
// admin.* key must have that key's subtree listed here, or it shows the raw key.
const PUBLIC_ADMIN = [
    'articles.canvas_editor',  // topo legend on crag pages (SectorLocalImageCanvas, canvas services)
    'editor',                  // Quill editors used in public forms (Big/Small/MiniEditor, quillHtml.js)
    'gallery_manager',         // image_compression_mixin messages
];

function pick(admin) {
    const out = {};
    for (const path of PUBLIC_ADMIN) {
        const parts = path.split('.');
        let src = admin;
        for (const p of parts) src = src && typeof src === 'object' ? src[p] : undefined;
        if (src === undefined) continue;
        let des = out;
        parts.slice(0, -1).forEach((p) => { des = des[p] = des[p] || {}; });
        des[parts[parts.length - 1]] = src;
    }
    return out;
}

module.exports = function (source) {
    const data = JSON.parse(source);
    const query = this.resourceQuery || '';
    if (/\badmin\b/.test(query)) {
        return JSON.stringify({ admin: data.admin || {} });
    }
    return JSON.stringify({ ...data, admin: pick(data.admin || {}) });
};
module.exports.PUBLIC_ADMIN = PUBLIC_ADMIN;
