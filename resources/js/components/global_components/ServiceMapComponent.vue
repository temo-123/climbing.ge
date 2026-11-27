<template>
    <!-- About us page map: the service's own embed from site global data
         (sites.guide_map / shop_map / blog_map / summit_map / films_map,
         edited in User → Site info → Global data). Nothing when it's empty. -->
    <section v-if="has_map" class="cg-service-map d-print-none">
        <h2 class="cg-service-map__title"><i class="fa fa-map-marker" aria-hidden="true"></i> {{ $t('common.service_map_title') }}</h2>
        <div class="cg-service-map__frame" v-html="map"></div>
    </section>
</template>

<script>
    export default {
        name: 'ServiceMap',
        props: {
            // guide | shop | blog | summit | films
            service: { type: String, required: true },
        },
        computed: {
            map() {
                const g = this.$globalSiteData && this.$globalSiteData.data;
                return (g && g[this.service + '_map']) || '';
            },
            // an embed is only an <iframe> — don't use a text check (it strips tags)
            has_map() {
                return /<iframe\b/i.test(this.map);
            },
        },
    };
</script>

<style scoped>
    .cg-service-map { margin: 1.5rem 0; }
    .cg-service-map__title { margin: 0 0 .75rem !important; font-size: 1.25rem !important; color: var(--cg-ink); }
    .cg-service-map__title .fa { color: var(--cg-accent); }
    .cg-service-map__frame {
        overflow: hidden;
        border: 1px solid var(--cg-line);
        border-radius: var(--cg-r-lg);
        background: var(--cg-chalk-2);
        aspect-ratio: 16 / 9;
    }
    .cg-service-map__frame :deep(iframe) { display: block; width: 100% !important; height: 100% !important; border: 0; }
    @media (max-width: 576px) { .cg-service-map__frame { aspect-ratio: 4 / 3; } }
</style>
