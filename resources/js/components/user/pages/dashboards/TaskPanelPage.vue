<template>
    <!-- Task panel (/tasks/:section): one page for the shop tasks (production / delivery / all,
         shop_task › show) and the guide team's tasks (guide_task › show). Replaces the separate
         Shop tasks / Guide tasks pages (/shop_task_panel, /guide_task_panel redirect here).
         docs/FRONTEND/ADMIN_PAGES_AUDIT.md -->
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row"><div class="col-md-12"><breadcrumb /></div></div>

            <ul v-if="sections.length > 1" class="nav nav-tabs mb-3 tp-sections" role="tablist">
                <li v-for="s in sections" :key="s.key" class="nav-item" role="presentation">
                    <button type="button" class="nav-link" :class="{ active: section === s.key }" role="tab" :aria-selected="section === s.key" @click="go(s.key)">
                        <i class="fa" :class="s.icon" aria-hidden="true"></i> {{ $t(s.label) }}
                    </button>
                </li>
            </ul>

            <!-- shop: production / delivery / all shop tasks -->
            <template v-if="section === 'shop'">
                <div class="btn-group btn-group-sm mb-3" role="group">
                    <button v-for="f in shop_filters" :key="f.key" type="button" class="btn btn-outline-primary" :class="{ active: shop_filter === f.key }" @click="shop_filter = f.key">
                        {{ $t(f.label) }}
                    </button>
                </div>
                <div class="row">
                    <task_panel :key="'shop-' + shop_filter" global-category="shop" :filter-category="shop_filter === 'all' ? null : shop_filter" />
                </div>
            </template>

            <!-- guide team tasks -->
            <team_tasks_panel v-else-if="section === 'guide'" />
        </div>
    </div>
</template>

<script>
    import breadcrumb from '../../items/BreadcrumbComponent.vue'
    import task_panel from './shop/assets/WorkerTaskControlComponent.vue'
    import team_tasks_panel from './guide/assets/TeamMembersTaskControlComponent.vue'

    export default {
        components: { breadcrumb, task_panel, team_tasks_panel },
        data() {
            return {
                shop_filter: 'production',
                shop_filters: [
                    { key: 'production', label: 'admin.task.production_tasks_tab' },
                    { key: 'delivery', label: 'admin.task.delivery_tasks_tab' },
                    { key: 'all', label: 'admin.task.all_shop_tasks_tab' },
                ],
            }
        },
        computed: {
            // each section only with its permission
            sections() {
                return [
                    { key: 'shop', icon: 'fa-shopping-bag', label: 'user.nav.shop_task_panel', can: this.$can('show', 'shop_task') },
                    { key: 'guide', icon: 'fa-book', label: 'user.nav.guide_task_panel', can: this.$can('show', 'guide_task') },
                ].filter(s => s.can)
            },
            section() {
                const keys = this.sections.map(s => s.key)
                return keys.includes(this.$route.params.section) ? this.$route.params.section : (keys[0] || null)
            },
        },
        methods: {
            go(section) {
                if (section !== this.section) this.$router.replace({ name: 'taskPanel', params: { ...this.$route.params, section } }).catch(() => {})
            },
        },
    }
</script>

<style scoped>
    .tp-sections .nav-link { display: inline-flex; align-items: center; gap: .4rem; }
    .tp-sections .nav-link.active { border-bottom-color: var(--cg-accent); }
</style>
