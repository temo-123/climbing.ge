// Merged admin pages (docs/FRONTEND/ADMIN_PAGES_AUDIT.md): an old page's URL redirects to the
// merged page with ?tab=N. TabsComponent remembers the open tab per route in localStorage
// (`tab_num_<route name>`), so writing that key before it mounts opens the right tab.
// Call in the page's created().
export function preselect_tab(route) {
    const tab = parseInt(route && route.query && route.query.tab, 10);
    if (tab > 0 && route.name) {
        try { localStorage.setItem('tab_num_' + route.name, String(tab)); } catch (e) { /* private mode */ }
    }
}
