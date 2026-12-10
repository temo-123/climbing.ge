<template>
    <div class="row">
        <!-- <div class="col-sm-3"> -->
            <left-menu />
        <!-- </div> -->
        <div class="col-sm-12">
            <div class="row">
                <div class="col-md-12">
                    <breadcrumb />
                </div>
            </div>
            <!-- sections: warehouses / stock alerts (low stock + buyers waiting, product › show).
                 ?section=stock opens the alerts; the tab badge = the menu badge (low-stock options).
                 docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#low-stock -->
            <ul v-if="sections.length > 1" class="nav nav-tabs mb-3 wh-sections" role="tablist">
                <li v-for="s in sections" :key="s.key" class="nav-item" role="presentation">
                    <button type="button" class="nav-link" :class="{ active: section === s.key }" role="tab" :aria-selected="section === s.key" @click="go(s.key)">
                        <i class="fa" :class="s.icon" aria-hidden="true"></i> {{ $t('admin.warehouses.section_' + s.key) }}
                        <span v-if="s.key === 'stock' && low_count > 0" class="badge rounded-pill text-bg-warning wh-sections__badge">{{ low_count }}</span>
                    </button>
                </li>
            </ul>

            <stock-alerts v-if="section === 'stock'" @count="n => low_count = n" />

            <div v-else class="row">
                <div class="col-sm-12">
                    <tabsComponent 
                        :table_data="this.data_for_tab"
                        @update="get_warehouses_data"

                        @show_warehouse_edit_medal="show_warehouse_edit_medal"
                        @show_warehouse_add_medal="show_warehouse_add_medal"
                        @del_warehouse="del_warehouse"
                        @delete_selected="delete_selected"
                    />
                </div>
            </div>
        </div>

        <warehouse_add_medal
            ref="show_warehouse_add_medal"
            @update="get_warehouses_data"
        />
        <warehouse_edit_medal
            ref="show_warehouse_edit_medal"
            @update="get_warehouses_data"
        />
    </div>
</template>

<script>
    import tabsComponent  from '../../items/data_table/TabsComponent.vue'
    import breadcrumb from '../../items/BreadcrumbComponent.vue'

    import warehouse_add_medal from '../../items/modal/tab_modals/add/AddWarehouseModalComponent.vue'
    import warehouse_edit_medal from '../../items/modal/tab_modals/edit/EditWarehouseModalComponent.vue'
    import stockAlerts from './stock/StockAlertsComponent.vue'
    import { menu_badge } from '../../../../services/menuBadges.js'
    export default {
        components: {
            tabsComponent ,
            breadcrumb,
            stockAlerts,

            warehouse_add_medal,
            warehouse_edit_medal,
        },
    
        data() {
            return {
                data_for_tab:[],
                section: 'warehouses',
                // low-stock options: from the alerts list once loaded, the menu badge until then
                low_count: 0,
            }
        },

        computed: {
            // each section only with its permission (route: warehouse › show OR product › show)
            sections() {
                return [
                    { key: 'warehouses', icon: 'fa-building-o', can: this.$can('show', 'warehouse') },
                    { key: 'stock', icon: 'fa-battery-quarter', can: this.$can('show', 'product') },
                ].filter(s => s.can);
            },
        },

        watch: {
            // menu badge / dashboard tile link to ?section=stock while the page is open
            '$route.query.section'() { this.pick_section(); },
        },

        mounted() {
            const b = menu_badge('/warehouses');
            this.low_count = (b && b.urgent) || 0;
            this.pick_section();
        },
         
        methods: {
            pick_section() {
                const keys = this.sections.map(s => s.key);
                const want = this.$route.query.section === 'stock' ? 'stock' : 'warehouses';
                this.section = keys.includes(want) ? want : (keys[0] || 'warehouses');
                if (this.section === 'warehouses' && !this.data_for_tab.length) this.get_warehouses_data();
            },

            go(section) {
                if (this.section === section) return;
                const query = { ...this.$route.query };
                if (section === 'stock') query.section = 'stock'; else { delete query.section; delete query.filter; }
                this.$router.replace({ query }).catch(() => {});
            },

            get_warehouses_data: function(){
                this.data_for_tab = []
                axios
                .get("/get_warehouse/get_warehouses")
                .then(response => {
                    this.data_for_tab.push({
                                            'id': 1,
                                            'table_name': this.$t('admin.warehouses.warehouses_table'),
                                            'list_page': process.env.MIX_APP_SSH + process.env.MIX_SHOP_URL + '/products',
                                            'list_page_title': this.$t('admin.warehouses.products_list_title'),
                                            'add_action': {
                                                'action': 'function',
                                                'link': 'show_warehouse_add_medal', 
                                                'class': 'btn btn-primary'
                                            },
                                            'tab_data': {
                                                'data': response.data, 
                                                'tab': {
                                                    'head': [
                                                        this.$t('common.id'),
                                                        this.$t('common.name'),
                                                        this.$t('admin.warehouses.general_warehouse_col'),
                                                        this.$t('admin.warehouses.sale_point_col'),
                                                        this.$t('admin.warehouses.options_col'),
                                                        this.$t('common.edit'),
                                                        this.$t('common.delete'),
                                                    ],
                                                    'body': [
                                                        ['data', ['id']],
                                                        ['data', ['name']],
                                                        ['data', ['general'], 'bool'],
                                                        ['data', ['is_sale_point'], 'bool'],
                                                        ['action_router', 'warehouseOptions', 'btn btn-success', '<i class="fa fa-list" aria-hidden="true"></i>'],
                                                        ['action_fun_id', 'show_warehouse_edit_medal', 'btn btn-primary', '<i aria-hidden="true" class="fa fa-pencil"></i>'],
                                                        ['action_fun_id', 'del_warehouse', 'btn btn-danger', '<i aria-hidden="true" class="fa fa-trash"></i>'],
                                                    ],
                                                    'perm': [
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['no'],
                                                        ['warehouse', 'edit'],
                                                        ['warehouse', 'edit'],
                                                        ['warehouse', 'del'],
                                                    ]
                                                }
                                            },
                                        });
                })
                .catch(
                    error => console.log(error)
                );
            },

            show_warehouse_add_medal(){
                this.$refs.show_warehouse_add_medal.show_modal();
            },

            show_warehouse_edit_medal(id){
                this.$refs.show_warehouse_edit_medal.show_modal(id);
            },

            del_warehouse(id){
                if(confirm(this.$t('admin.common.confirm_delete'))){
                    axios
                    .post('/set_warehouse/del_warehouse/'+id, {
                        _method: 'DELETE'
                    })
                    .then(Response => {
                        this.get_warehouses_data();
                    })
                    .catch(error => console.log(error))
                }
            },

            delete_selected(ids){
                axios
                .post('/set_warehouse/bulk_delete', { ids })
                .then(Response => {
                    this.get_warehouses_data();
                })
                .catch(error => console.log(error))
            },
        }
    }
</script>

<style scoped>
    .wh-sections .nav-link { display: inline-flex; align-items: center; gap: .4rem; }
    .wh-sections .nav-link.active { border-bottom-color: var(--cg-accent); }
    .wh-sections__badge { font-size: .7rem; }
</style>
