<template>
    <!-- "Find a spot" on a map: type → matching pins → fly there and open the card -->
    <div class="cg-msearch" :class="{ 'is-open': open && results.length }" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter.prevent="choose(results[cursor])" @keydown.esc="close">
        <i class="fa fa-search cg-msearch__icon" aria-hidden="true"></i>
        <input
            ref="input"
            v-model="q"
            type="search"
            class="cg-msearch__input"
            :placeholder="$t('global.map.search_placeholder')"
            :aria-label="$t('global.map.search_placeholder')"
            autocomplete="off"
            @focus="open = true"
            @blur="close_soon"
        >
        <ul v-if="open && q.trim()" class="cg-msearch__list" role="listbox">
            <li v-for="(r, i) in results" :key="r.id" role="option" :aria-selected="i === cursor" :class="{ 'is-cursor': i === cursor }" @mousedown.prevent="choose(r)" @mouseenter="cursor = i">
                <span class="cg-msearch__dot" :style="{ background: r.color }"></span>
                <span class="cg-msearch__text">
                    <strong>{{ r.title }}</strong>
                    <small v-if="r.sub">{{ r.sub }}</small>
                </span>
            </li>
            <li v-if="!results.length" class="cg-msearch__empty">{{ $t('global.map.no_results') }}</li>
        </ul>
    </div>
</template>

<script>
    // case / accent-insensitive "contains"
    const norm = s => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')

    export default {
        name: 'MapSearchComponent',
        props: {
            // [{ id, title, sub, color }]
            items: { type: Array, default: () => [] },
        },
        emits: ['select'],
        data() {
            return { q: '', open: false, cursor: 0 }
        },
        computed: {
            results() {
                const q = norm(this.q.trim())
                if (!q) return []
                return this.items.filter(i => norm(i.title).includes(q) || norm(i.sub).includes(q)).slice(0, 8)
            },
        },
        watch: {
            q() { this.cursor = 0 },
        },
        methods: {
            move(d) {
                if (!this.results.length) return
                this.cursor = (this.cursor + d + this.results.length) % this.results.length
            },
            choose(r) {
                if (!r) return
                this.$emit('select', r.id)
                this.q = ''
                this.open = false
                this.$refs.input && this.$refs.input.blur()
            },
            close() { this.open = false },
            close_soon() { setTimeout(() => { this.open = false }, 150) },
        },
    }
</script>

<style scoped>
.cg-msearch { position: relative; width: min(340px, 100%); }
.cg-msearch__icon { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--cg-muted); font-size: .85rem; pointer-events: none; }
.cg-msearch__input {
    width: 100%;
    height: 36px;
    padding: 0 12px 0 32px;
    border: 0;
    border-radius: 2rem;
    background: rgba(255, 255, 255, .97);
    box-shadow: 0 1px 5px rgba(0, 0, 0, .3);
    font-size: .88rem;
    color: var(--cg-ink);
}
.cg-msearch__input:focus { outline: 2px solid var(--cg-accent); outline-offset: 0; }
.cg-msearch__list {
    position: absolute;
    left: 0;
    right: 0;
    top: 42px;
    margin: 0;
    padding: 4px;
    list-style: none;
    max-height: 280px;
    overflow: auto;
    border-radius: 12px;
    background: #fff;
    box-shadow: 0 10px 28px -8px rgba(21, 33, 43, .45);
}
.cg-msearch__list li { display: flex; align-items: center; gap: 8px; padding: 7px 10px; border-radius: 8px; cursor: pointer; }
.cg-msearch__list li.is-cursor { background: var(--cg-accent-soft); }
.cg-msearch__dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; border: 2px solid #fff; box-shadow: 0 0 0 1px var(--cg-line); }
.cg-msearch__text { display: flex; flex-direction: column; min-width: 0; }
.cg-msearch__text strong { font-size: .86rem; color: var(--cg-ink); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.cg-msearch__text small { font-size: .74rem; color: var(--cg-muted); }
.cg-msearch__empty { color: var(--cg-muted); font-size: .85rem; cursor: default !important; }
</style>
