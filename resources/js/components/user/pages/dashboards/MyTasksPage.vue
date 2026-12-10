<template>
    <!-- My tasks (/my_tasks/:section): the tasks assigned to me — shop (shop_task › show) and
         guide team (team › show) in one page. /shop_worker_tasks_page and /team_member_tasks_page
         redirect here. docs/FRONTEND/ADMIN_PAGES_AUDIT.md -->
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

            <div class="row mt-2">
                <div class="col-md-12">
                    <my_task_list v-if="section" :category="section" />
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import breadcrumb from '../../items/BreadcrumbComponent.vue'
    import my_task_list from './assets/MyTaskListComponent.vue'

    export default {
        components: { breadcrumb, my_task_list },
        computed: {
            sections() {
                return [
                    { key: 'shop', icon: 'fa-shopping-bag', label: 'user.nav.shop_my_tasks', can: this.$can('show', 'shop_task') },
                    { key: 'guide', icon: 'fa-book', label: 'user.nav.guide_my_tasks', can: this.$can('show', 'team') },
                ].filter(s => s.can)
            },
            section() {
                const keys = this.sections.map(s => s.key)
                return keys.includes(this.$route.params.section) ? this.$route.params.section : (keys[0] || null)
            },
        },
        methods: {
            go(section) {
                if (section !== this.section) this.$router.replace({ name: 'myTasks', params: { ...this.$route.params, section } }).catch(() => {})
            },
        },
    }
</script>

<style scoped>
    .tp-sections .nav-link { display: inline-flex; align-items: center; gap: .4rem; }
    .tp-sections .nav-link.active { border-bottom-color: var(--cg-accent); }
</style>
