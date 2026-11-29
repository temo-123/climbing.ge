 
<template>
    <form class="width_100">
        <div class="form-group clearfix">
            <label for="name" class='col-xs-2 control-label'> {{ $t('common.email') }} </label>
            <div class="col-8">
                <input type="email" name="email" v-model="global_editing_data.email" class="form-control">
            </div>
        </div>
        <div class="form-group clearfix">
            <label for="name" class='col-xs-2 control-label'> {{ $t('admin.site_info.phone_row') }} </label>
            <div class="col-8">
                <input type="text" name="number" v-model="global_editing_data.number" class="form-control">
            </div>
        </div>
        <!-- map = Georgia-wide climbing sectors / regions map; *_map = one per service (its About us page).
             Same field for all: paste the <iframe> embed, small live preview under it. -->
        <div class="form-group clearfix" v-for="m in map_fields" :key="m">
            <label :for="m" class='col-xs-2 control-label'> {{ m === 'map' ? $t('admin.site_info.map_row') : $t('admin.site_info.service_maps.' + m) }} </label>
            <div class="col-8">
                <textarea :id="m" :name="m" rows="3" v-model="global_editing_data[m]" class="form-control" :placeholder="'<iframe src=&quot;https://www.google.com/maps/embed?...&quot;></iframe>'"></textarea>
                <small class="form-text text-muted">{{ m === 'map' ? $t('admin.site_info.general_map_hint') : $t('admin.site_info.service_map_hint') }}</small>
                <!-- live preview of what was pasted -->
                <div v-if="has_map(global_editing_data[m])" class="map_edit_preview" v-html="global_editing_data[m]"></div>
                <div v-if="errors[m]" class="text-danger small">{{ errors[m][0] }}</div>
            </div>
        </div>

        <!-- the general map's own geometry (guidebook home OpenStreetMap; saved on its own, map_geometry.md) -->
        <div class="form-group clearfix" v-if="global_editing_data && global_editing_data.id">
            <div class="col-8 offset-md-2">
                <mapFeaturesEditor model="site" :id="global_editing_data.id" />
            </div>
        </div>

    </form>
</template>
    
<script>
    import { defineAsyncComponent } from 'vue'
    // Leaflet is big — own chunk
    const mapFeaturesEditor = defineAsyncComponent(() => import('../../../../items/maps/MapFeaturesEditorComponent.vue'))
    export default {
        components: { mapFeaturesEditor },
        props: {
            global_data_prop: null,
            // validation messages from the save request, by field
            errors: { type: Object, default: () => ({}) },
        },

        data(){
            return {
                global_editing_data: {
                    email: '',
                    number: '',
                    map: ''
                },
                // the Georgia-wide map + Site::SERVICE_MAPS
                map_fields: ['map', 'guide_map', 'shop_map', 'blog_map', 'summit_map', 'films_map'],
                data: []
            }
        },

        methods: {
            has_map(value) {
                return !!value && /<(iframe|img)\b/i.test(String(value))
            },
        },

        watch: {
            global_data_prop: function(newVal, oldVal) { 
                // console.log('Prop changed: ', newVal, ' | was: ', oldVal)
                this.global_editing_data = this.global_data_prop
            },
        },
    
        mounted() {
            // console.log(this.global_data_prop);
            // this.data = JSON.parse(this.global_data_prop)
        },
    }
</script>

<style scoped>
    .map_edit_preview { margin-top: .5rem; width: 320px; max-width: 100%; height: 180px; overflow: hidden; border: 1px solid var(--cg-line); border-radius: 8px; background: var(--cg-chalk-2); }
    .map_edit_preview :deep(iframe) { display: block; width: 100% !important; height: 100% !important; border: 0; }
</style>
    