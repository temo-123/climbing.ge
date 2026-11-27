<template>
    <div class="h-recent-work">
        <div class="container">

            <section class="cg-page-head cg-page-head--list cg-art-map">
                <span class="cg-page-head__icon"><i class="fa fa-map-marker" aria-hidden="true"></i></span>
                <div class="cg-page-head__text">
                    <h1>{{ $t('summit.menu.map') }}</h1>
                </div>
            </section><h3 class="article_list_short_description">
                {{ $t('summit.summit_map_description') }}
            </h3>

            <div v-if="loading" class="text-center py-5">
                <i class="fa fa-spinner fa-spin fa-3x text-muted"></i>
            </div>

            <summitsMap v-else :summits="summits" />

            <div class="text-center mt-4">
                <router-link to="/summits/list" class="btn btn-primary main-btn" style="margin: 10px 0;">
                    <i class="fa fa-list"></i> {{ $t('summit.menu.list') }}
                </router-link>
            </div>
        </div>

        <metaData
            :title="$t('summit.menu.map') + ' – Summit Climbing Georgia'"
            :description="$t('summit.summit_map_description')"
            :image="'/public/images/meta_img/mountain.jpg'"
        />
    </div>
</template>

<script>
    import metaData from '../items/MetaDataComponent.vue'
    import summitsMap from '../items/SummitsMapComponent.vue'

    export default {
        components: { metaData, summitsMap },
        data() {
            return {
                summits: [],
                loading: true,
            }
        },
        mounted() {
            this.load_summits()
        },
        methods: {
            load_summits() {
                axios.get('summit/list')
                    .then(response => { this.summits = response.data })
                    .catch(() => {})
                    .finally(() => { this.loading = false })
            },
        }
    }
</script>
