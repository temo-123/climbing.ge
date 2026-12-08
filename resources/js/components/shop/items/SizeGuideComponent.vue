<template>
    <!-- "Size guide" link + dialog for products whose category has one (product_categories.*_size_guide).
         Text: one row per line, cells split by "|", first line = header. Plain text only (no HTML). -->
    <span v-if="rows.length" class="sg">
        <button type="button" class="btn btn-link btn-sm px-0 sg__link" @click="open = true">
            <i class="fa fa-arrows-h me-1" aria-hidden="true"></i>{{ $t('shop.size_guide.link') }}
        </button>
        <teleport to="body">
            <div v-if="open" class="sg__backdrop" @click.self="open = false" @keydown.esc="open = false">
                <div class="sg__dialog" role="dialog" aria-modal="true" :aria-label="$t('shop.size_guide.title')">
                    <div class="sg__top">
                        <h3>{{ $t('shop.size_guide.title') }}</h3>
                        <button type="button" class="btn-close" :aria-label="$t('common.close')" @click="open = false"></button>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm table-striped mb-0">
                            <thead v-if="rows.length > 1"><tr><th v-for="(c, i) in rows[0]" :key="i">{{ c }}</th></tr></thead>
                            <tbody><tr v-for="(r, ri) in body" :key="ri"><td v-for="(c, i) in r" :key="i">{{ c }}</td></tr></tbody>
                        </table>
                    </div>
                    <p v-if="notes.length" class="small text-muted mt-2 mb-0">{{ notes.join(' ') }}</p>
                </div>
            </div>
        </teleport>
    </span>
</template>

<script>
export default {
    name: 'SizeGuideComponent',
    props: { text: { type: String, default: '' } },
    data() { return { open: false } },
    computed: {
        lines() { return String(this.text || '').split(/\r?\n/).map(l => l.trim()).filter(Boolean) },
        // lines with "|" are table rows; the rest are notes under the table
        rows() { return this.lines.filter(l => l.includes('|')).map(l => l.split('|').map(c => c.trim())) },
        body() { return this.rows.length > 1 ? this.rows.slice(1) : this.rows },
        notes() { return this.lines.filter(l => !l.includes('|')) },
    },
}
</script>

<style scoped>
    .sg__link { color: var(--cg-accent-dark, var(--cg-accent)); }
    .sg__backdrop { position: fixed; inset: 0; z-index: 2000; background: rgba(21, 33, 43, .5); display: flex; align-items: center; justify-content: center; padding: 1rem; }
    .sg__dialog { background: #fff; border-radius: .75rem; padding: 1rem 1.25rem; max-width: 720px; width: 100%; max-height: 85vh; overflow: auto; box-shadow: 0 12px 40px rgba(0, 0, 0, .25); }
    .sg__top { display: flex; align-items: center; justify-content: space-between; margin-bottom: .75rem; }
    .sg__top h3 { font-size: 1.15rem; font-weight: 700; margin: 0; }
</style>
