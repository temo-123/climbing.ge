<template>
    <div class="row">
        <left-menu />
        <div class="col-sm-12">
            <div class="row">
                <div class="col-md-12">
                    <breadcrumb />
                </div>
            </div>
            <admin_attention :blocks="['shop', 'tours', 'rentals', 'training']" :title="$t('admin.overview.shop_title')" />
            <div class="row">
                <div class="col-md-12">
                    <order_diagram @period="p => paid_period = p" />
                </div>
            </div>
            <div class="row mt-4">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-body">
                            <paid_overview :period="paid_period" />
                        </div>
                    </div>
                </div>
            </div>
            <div class="row mt-4">
                <div class="col-md-12">
                    <div class="card">
                        <div class="card-body">
                            <shop_data_tabs />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import breadcrumb from '../../../items/BreadcrumbComponent.vue'
    import order_diagram from '../../../items/dashboards/OrderDiogramComponent.vue'
    import shop_data_tabs from './assets/ShopDataTabsComponent.vue'
    import admin_attention from '../../../items/dashboards/AdminAttentionComponent.vue'
    import paid_overview from '../../../items/dashboards/PaidOverviewComponent.vue'

    export default {
        components: { breadcrumb, order_diagram, shop_data_tabs, admin_attention, paid_overview },
        data() {
            // starts on the order chart's default period; the chart's period buttons drive both
            return { paid_period: '7days' }
        },
    }
</script>
