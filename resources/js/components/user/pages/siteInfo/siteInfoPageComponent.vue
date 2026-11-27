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
            <div class="row">
                <div class="col-md-12">
                    <div class="tabs">

                        <div class="row">
                            <div class="col-md-12">
                                <div class="row">
                                    <!-- <div class="col-md-12"> -->
                                        <div class="col-md-3">
                                            <input type="radio" :id="1" :value="1" v-model="action_tab" />

                                            <label :for="1">{{ $t('admin.site_info.global_data_tab') }}</label>
                                        </div>
                                        <div class="col-md-3">
                                            <input type="radio" :id="3" :value="3" v-model="action_tab" />

                                            <label :for="3">{{ $t('admin.site_info.georgian_data_tab') }}</label>
                                        </div>
                                        <div class="col-md-3">
                                            <input type="radio" :id="2" :value="2" v-model="action_tab" />

                                            <label :for="2">{{ $t('admin.site_info.english_data_tab') }}</label>
                                        </div>
                                        <div class="col-md-3">
                                            <!-- <div class="col"> -->
                                            <input type="radio" :id="5" :value="5" v-model="action_tab" />

                                            <label :for="5">{{ $t('admin.site_info.general_info_tab') }}</label>
                                            <!-- </div> -->
                                        </div>
                                    <!-- </div> -->
                                </div>
                            </div>
                        </div>
                        
                        <!-- <input type="radio" name="tabs" id="1" checked="checked">
                        <label for="1">Global Data</label> -->
                        <span v-if="action_tab == 1">
                            <div class="row edit_buttom">
                                <div class="col-md-6">
                                    <router-link class="btn btn-primary" :to="{ name: 'siteGlobalDataEdit' }">{{ $t('admin.site_info.edit_global_data') }}</router-link>
                                </div>
                                <div class="col-md-6">
                                    <button class="btn btn-success float-end" @click="get_site_data" >{{ $t('admin.site_info.update_btn') }}</button>
                                </div>
                            </div>
                            <table class="table table-hover" id="dev-table" >
                                <thead>
                                    <tr>
                                        <th>{{ $t('admin.site_info.value_name_col') }}</th>
                                        <th>#</th>
                                        <th>{{ $t('admin.site_info.data_col') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>{{ $t('common.email') }}</td>
                                        <td>|</td>
                                        <td>{{ site_info && site_info.email ? site_info.email : '' }}</td>
                                    </tr>
                                    <tr>
                                        <td>{{ $t('admin.site_info.phone_row') }}</td>
                                        <td>|</td>
                                        <td>{{ site_info && site_info.number ? site_info.number : '' }}</td>
                                    </tr>

                                    <!-- map = Georgia-wide climbing sectors / regions map; *_map = each service's About us map.
                                         Small preview here, "Open bigger" shows it in a modal. -->
                                    <tr v-for="m in map_fields" :key="m">
                                        <td>{{ m === 'map' ? $t('admin.site_info.map_row') : $t('admin.site_info.service_maps.' + m) }}</td>
                                        <td>|</td>
                                        <td>
                                            <div v-if="has_map(site_info && site_info[m])" class="site_info_map">
                                                <div class="site_info_map__frame" v-html="site_info[m]"></div>
                                                <button type="button" class="btn btn-sm btn-outline-primary site_info_map__open" @click="open_map(m)">
                                                    <i class="fa fa-expand" aria-hidden="true"></i> {{ $t('admin.site_info.open_map_bigger') }}
                                                </button>
                                            </div>
                                            <span v-else-if="site_info && site_info[m]" class="text-muted small">{{ site_info[m] }}</span>
                                            <span v-else class="text-muted small">—</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>

                            <p>{{ $t('admin.site_info.social_networks_title') }}</p>

                            <div class="row edit_buttom">
                                <div class="col-md-6">
                                    <a class="btn btn-primary float-start" @click="open_add_link_modal()">{{ $t('admin.site_info.add_social_link') }}</a>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <button @click="get_social_links()" class="btn btn-success float-end" v-if="!is_social_links_refresh">{{ $t('common.refresh') }}</button>
                                        <span class="badge text-bg-primary mb-1 float-end" v-if="is_social_links_refresh">{{ $t('admin.site_info.updating_ellipsis') }}</span>
                                    </div>
                                </div>
                            </div>

                            <table class="table table-hover" id="dev-table">
                                <thead>
                                    <tr>
                                        <th>{{ $t('admin.site_info.link_col') }}</th>
                                        <th>#</th>
                                        <th>{{ $t('common.delete') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="link in site_social_links" :key="link.id || link.url">
                                        <td v-if="link && link.title"><a :href="link && link.url ? link.url : '#'" target="_blank">{{ link.title }}</a></td>
                                        <td v-else><a :href="link && link.url ? link.url : '#'" target="_blank">{{ from_user_site_url_get_domen(link && link.url ? link.url : '') }}</a></td>
                                        <td>|</td>
                                        <td>
                                        <button class="btn btn-danger" @click="del_social_link(link.id)">{{ $t('common.delete') }}</button></td>
                                    </tr>
                                </tbody>
                            </table>

                            <p>{{ $t('admin.site_info.apps_links_title') }}</p>

                            <div class="row edit_buttom">
                                <div class="col-md-6">
                                    <a class="btn btn-primary float-start" @click="open_add_apps_link_modal()">{{ $t('admin.site_info.add_apps_link') }}</a>
                                </div>
                                <div class="col-md-6">
                                    <button @click="get_apps_links()" class="btn btn-success float-end">{{ $t('common.refresh') }}</button>
                                </div>
                            </div>

                            <table class="table table-hover" id="dev-table">
                                <thead>
                                    <tr>
                                        <th>{{ $t('admin.site_info.keyword_col') }}</th>
                                        <th>{{ $t('admin.site_info.link_col') }}</th>
                                        <th>{{ $t('common.edit') }}</th>
                                        <th>{{ $t('common.delete') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-if="!apps_links.length">
                                        <td colspan="4">{{ $t('admin.site_info.no_apps_links') }}</td>
                                    </tr>
                                    <tr v-for="apps_link in apps_links" :key="apps_link.id">
                                        <td>{{ apps_link.keyword }}</td>
                                        <td><a :href="apps_link.link" target="_blank">{{ apps_link.link }}</a></td>
                                        <td><button class="btn btn-primary" @click="open_edit_apps_link_modal(apps_link)">{{ $t('common.edit') }}</button></td>
                                        <td><button class="btn btn-danger" @click="del_apps_link(apps_link.id)">{{ $t('common.delete') }}</button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </span>

                        <!-- <input type="radio" name="tabs" id="2">
                        <label for="2">English Data</label> -->
                        <span v-else-if="action_tab == 2">
                            <div class="row edit_buttom">
                                <div class="col-md-6">
                                    <button class="btn btn-primary" @click="open_add_site_local_data_modal()">{{ $t('admin.site_info.add_new_slug_item') }}</button>
                                </div>
                                <div class="col-md-6">
                                    <button class="btn btn-success float-end" @click="get_site_data" >{{ $t('admin.site_info.update_btn') }}</button>
                                </div>
                            </div>

                            <table class="table table-hover" id="dev-table" >
                                <thead>
                                    <tr>
                                        <th>{{ $t('admin.site_info.value_name_col') }}</th>
                                        <th>{{ $t('admin.site_info.data_col') }}</th>
                                        <th>{{ $t('common.edit') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="info in site_us_info" :key="info.id || info.slug">
                                        <td>{{ info && info.slug ? info.slug : '' }}</td>
                                        <td class="long_text_cell">
                                            <div :class="{ 'long_text_collapsed': is_long_text(info && info.us_data ? info.us_data : '') && !expanded_texts['us_' + (info.id || info.slug)] }" v-html="info && info.us_data ? info.us_data : ''"></div>
                                            <button v-if="is_long_text(info && info.us_data ? info.us_data : '')" type="button" class="btn btn-link btn-sm p-0" @click="toggle_text('us_' + (info.id || info.slug))">{{ expanded_texts['us_' + (info.id || info.slug)] ? $t('admin.site_info.show_less') : $t('admin.site_info.show_more') }}</button>
                                        </td>
                                        <td><button class="btn btn-primary float-end" @click="open_edit_modal(info, 'us')">{{ $t('common.edit') }}</button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </span>

                        <span v-else-if="action_tab == 3">
                            <div class="row edit_buttom">
                                <div class="col-md-6">
                                    <button class="btn btn-primary" @click="open_add_site_local_data_modal()">{{ $t('admin.site_info.add_new_slug_item') }}</button>
                                </div>
                                <div class="col-md-6">
                                    <button class="btn btn-success float-end" @click="get_site_data" >{{ $t('admin.site_info.update_btn') }}</button>
                                </div>
                            </div>

                            <table class="table table-hover" id="dev-table" >
                                <thead>
                                    <tr>
                                        <th>{{ $t('admin.site_info.value_name_col') }}</th>
                                        <th>{{ $t('admin.site_info.data_col') }}</th>
                                        <th>{{ $t('common.edit') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="info in site_ka_info" :key="info.id || info.slug">
                                        <td>{{ info && info.slug ? info.slug : '' }}</td>
                                        <td class="long_text_cell">
                                            <div :class="{ 'long_text_collapsed': is_long_text(info && info.ka_data ? info.ka_data : '') && !expanded_texts['ka_' + (info.id || info.slug)] }" v-html="info && info.ka_data ? info.ka_data : ''"></div>
                                            <button v-if="is_long_text(info && info.ka_data ? info.ka_data : '')" type="button" class="btn btn-link btn-sm p-0" @click="toggle_text('ka_' + (info.id || info.slug))">{{ expanded_texts['ka_' + (info.id || info.slug)] ? $t('admin.site_info.show_less') : $t('admin.site_info.show_more') }}</button>
                                        </td>
                                        <td><button class="btn btn-primary float-end" @click="open_edit_modal(info, 'ka')">{{ $t('common.edit') }}</button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </span>

                        <span v-else-if="action_tab == 5">
                            <div class="row edit_buttom">
                                <div class="col-md-6">
                                    <router-link class="btn btn-primary float-start" :to="{ name: 'GlobalInfoAdd' }">{{ $t('admin.site_info.add_general_info') }}</router-link>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group">
                                        <button @click="get_general_info()" class="btn btn-success float-end" v-if="!is_general_info_refresh">{{ $t('admin.site_info.refresh_with_count', { count: general_info_reset_id }) }}</button>
                                        <span class="badge text-bg-primary mb-1 float-end" v-if="is_general_info_refresh">{{ $t('admin.site_info.updating_ellipsis') }}</span>
                                    </div>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-12">
<table class="table table-hover" id="dev-table" >
                                        <thead>
                                            <tr>
                                                <th>{{ $t('common.id') }}</th>
                                                <th>{{ $t('admin.site_info.demo_title_col') }}</th>
                                                <th>{{ $t('admin.site_info.is_show_col') }}</th>
                                                <th>{{ $t('common.edit') }}</th>
                                                <th>{{ $t('common.delete') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="general_info in general_infos" :key="general_info.id">
                                                <th>{{general_info && general_info.id ? general_info.id : ''}}</th>
                                                <td>{{general_info && general_info.title ? general_info.title : ''}}</td>

<td>
                                                    <button v-if="general_info && general_info.is_show" type="button" class="btn btn-danger" @click="open_statistic_modal(general_info.id)">{{ $t('admin.site_info.statistic_btn') }}</button>
                                                    <span v-else>{{ $t('admin.site_info.no_label') }}</span>
                                                </td>

                                                <td>
                                                    <router-link class="btn btn-primary" :to="{ name: 'GlobalInfoEdit', params: { id: general_info && general_info.id ? general_info.id : 0 } }" >{{ $t('common.edit') }}</router-link>
                                                </td>

                                                <td>
                                                    <button type="buttom" class="btn btn-danger" @click="del_general_info(general_info && general_info.id ? general_info.id : 0)">{{ $t('common.delete') }}</button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <add_site_local_data_modal
            ref="add_site_local_data_modal"

            @update="get_site_data"
        />
        <edit_site_local_data_modal
            ref="edit_site_local_data_modal"

            @update="get_site_data"
        />

<add_link_modal
            ref="add_link_modal"

            @update="get_social_links"
        />

<add_apps_link_modal
            ref="add_apps_link_modal"

            @update="get_apps_links"
        />
        <edit_apps_link_modal
            ref="edit_apps_link_modal"

            @update="get_apps_links"
        />

        <statistic_modal
            ref="statistic_modal"

            @update="get_general_info"
        />

        <!-- one map, big -->
        <StackModal
            v-model="map_modal_open"
            :title="map_modal_field === 'map' ? $t('admin.site_info.map_row') : (map_modal_field ? $t('admin.site_info.service_maps.' + map_modal_field) : '')"
            :size="'xxxl'"
            :save-button="false"
            @close="map_modal_open = false"
        >
            <div class="site_info_map_big" v-if="map_modal_field && site_info" v-html="site_info[map_modal_field]"></div>
        </StackModal>
        
    </div>
</template>

<script>
    // import localeInfoForm from './SiteData/tabs/LocaleDataTabComponent.vue'

    // import { SlickList, SlickItem } from 'vue-slicksort'; //https://github.com/Jexordexan/vue-slicksort
    // import StackModal from '@innologica/vue-stackable-modal'  //https://innologica.github.io/vue-stackable-modal/#sample-css
    import breadcrumb from '../../items/BreadcrumbComponent.vue'

    // import validator_alerts_component from '../../items/validator_alerts_component.vue'
// import { info } from 'cli';

import add_link_modal from './SiteData/Modals/SiteSocialLinks/AddLinkModal.vue'
    import add_apps_link_modal from './SiteData/Modals/AppsLinks/AddAppsLinkModal.vue'
    import edit_apps_link_modal from './SiteData/Modals/AppsLinks/EditAppsLinkModal.vue'
    import add_site_local_data_modal from './SiteData/Modals/SiteLocaleInfo/AddSiteLocaleInfoComponent.vue'
    import edit_site_local_data_modal from './SiteData/Modals/SiteLocaleInfo/EditSiteLocaleInfoComponent.vue'
    import statistic_modal from './GeneralInfo/modals/StatisticModalComponent.vue'

    export default {
components: {
            // localeInfoForm,
            // StackModal,
            // SlickItem,
            // SlickList,
            breadcrumb,

            // validator_alerts_component

            add_link_modal,
            add_apps_link_modal,
            edit_apps_link_modal,
            add_site_local_data_modal,
            edit_site_local_data_modal,
            statistic_modal,
        },
        // inject:[siteData],
        props: [
            //
        ],
        data() {
            return {
                site_info: [],
                site_ka_info: [],
                // site_ru_info: [],
                site_us_info: [],

                general_infos: [],
                is_general_info_refresh: false,
                general_info_reset_id: 0,

                site_social_links: [],
                is_social_links_refresh: false,

                apps_links: [],

                showAddLinkModal: false,

                expanded_texts: {},
                // Site::SERVICE_MAPS + the Georgia-wide map
                map_fields: ['map', 'guide_map', 'shop_map', 'blog_map', 'summit_map', 'films_map'],
                map_modal_open: false,
                map_modal_field: null,

                action_tab: 1
            }
        },
        mounted() {
            const saved = parseInt(localStorage.getItem(this._getStorageKey()));
            if ([1, 2, 3, 5].includes(saved)) {
                this.action_tab = saved;
            }

            this.get_site_data()
            this.get_general_info()
            this.get_social_links()
            this.get_apps_links()
        },
        watch: {
            action_tab(newTab) {
                localStorage.setItem(this._getStorageKey(), newTab);
            }
        },
        methods: {
            // embeds are tag-only (<iframe>), so check for the element, not for text
            has_map(value) {
                return !!value && /<(iframe|img)\b/i.test(String(value))
            },
            open_map(field) {
                this.map_modal_field = field
                this.map_modal_open = true
            },
            _getStorageKey(){
                return `tab_num_${this.$route.name}`;
            },
            is_long_text(html){
                if (!html) return false
                const text = String(html).replace(/<[^>]*>/g, '').trim()
                return text.length > 300 || (String(html).match(/<(p|br|li)\b/gi) || []).length > 6
            },
            toggle_text(key){
                this.expanded_texts[key] = !this.expanded_texts[key]
            },
            from_user_site_url_get_domen(url){
                return new URL(url).hostname;
            },

            get_site_data: function(){
                this.get_site_global_data()
                this.get_site_ka_data()
                this.get_site_us_data()
                // this.get_site_ru_data()
            },

            get_site_global_data(){
                axios
                .get('/get_site_data/get_site_global_data')
                .then(response => {
                    this.site_info = response.data
                })
                .catch(
                    error => console.log(error)
                );
            },
            get_site_ka_data(){
                axios
                .get('/get_site_data/get_site_locale_data/ka')
                .then(response => {
                    this.site_ka_info = response.data
                })
                .catch(
                    error => console.log(error)
                );
            },
            get_site_us_data(){
                axios
                .get('/get_site_data/get_site_locale_data/us')
                .then(response => {
                    this.site_us_info = response.data
                })
                .catch(
                    error => console.log(error)
                );
            },


            get_social_links(){
                axios
                .get('/get_site_social_links/get_site_social_links')
                .then(response => {
                    this.site_social_links = response.data
                })
                .catch(
                    error => console.log(error)
                );
            },
            del_social_link(link_id){
                if(confirm(this.$t('admin.common.confirm_delete'))){
                    axios
                    .post('/set_site_social_links/del_site_social_links/'+link_id, {
                        _method: 'DELETE'
                    })
                    .then(Response => {
                        this.get_social_links()
                    })
                    .catch(error => console.log(error))
                }
            },

            get_apps_links(){
                axios
                .get('/set_apps_links/get_all')
                .then(response => {
                    this.apps_links = response.data
                })
                .catch(
                    error => console.log(error)
                );
            },
            del_apps_link(id){
                if(confirm(this.$t('admin.common.confirm_delete'))){
                    axios
                    .delete('/set_apps_links/del/'+id)
                    .then(response => {
                        this.get_apps_links()
                    })
                    .catch(error => console.log(error))
                }
            },

            get_general_info: function(){
                axios
                .get('/get_general_info/get_all_general_infos')
                .then(response => {
                    this.general_infos = response.data
                    this.general_info_reset_id++
                })
                .catch(
                    error => console.log(error)
                );
            },
            del_general_info(id){
                if(confirm(this.$t('admin.common.confirm_delete'))){
                    axios
                    .post('/set_general_info/del_general_info/'+id, {
                        _method: 'DELETE'
                    })
                    .then(Response => {
                        this.get_general_info()
                    })
                    .catch(error => console.log(error))
                }
            },

            // Method to open edit modal with specific data
            open_edit_modal(item, language){
                this.$refs.edit_site_local_data_modal.show_modal_with_data(item, language)
            },

            // Method to open add link modal
            open_add_link_modal(){
                if (this.$refs.add_link_modal) {
                    this.$refs.add_link_modal.show_modal()
                }
            },

            // Method to open add apps link modal
            open_add_apps_link_modal(){
                if (this.$refs.add_apps_link_modal) {
                    this.$refs.add_apps_link_modal.show_modal()
                }
            },

            // Method to open edit apps link modal with specific data
            open_edit_apps_link_modal(item){
                if (this.$refs.edit_apps_link_modal) {
                    this.$refs.edit_apps_link_modal.show_modal_with_data(item)
                }
            },

// Method to open add site local data modal
            open_add_site_local_data_modal(){
                if (this.$refs.add_site_local_data_modal) {
                    this.$refs.add_site_local_data_modal.show_modal()
                }
            },

            // Method to open statistic modal
            open_statistic_modal(id){
                if (this.$refs.statistic_modal) {
                    this.$refs.statistic_modal.show_modal(id)
                }
            }
        }
    }
</script>

<style scoped>
    /* small preview of a service map embed */
    .site_info_map { display: flex; align-items: flex-end; gap: .75rem; flex-wrap: wrap; }
    .site_info_map__frame { width: 220px; height: 130px; overflow: hidden; border: 1px solid var(--cg-line); border-radius: 8px; background: var(--cg-chalk-2); }
    /* preview only — the frame is too small to use, so clicks go to "Open bigger" */
    .site_info_map__frame :deep(iframe) { display: block; width: 100% !important; height: 100% !important; border: 0; pointer-events: none; }
    .site_info_map_big :deep(iframe) { display: block; width: 100% !important; height: 70vh !important; min-height: 400px; border: 0; border-radius: 8px; }

    .long_text_cell {
        max-width: 700px;
        overflow-wrap: anywhere;
    }
    .long_text_collapsed {
        max-height: 120px;
        overflow: hidden;
        position: relative;
    }
    .long_text_collapsed::after {
        content: '';
        position: absolute;
        left: 0;
        right: 0;
        bottom: 0;
        height: 40px;
        background: linear-gradient(to bottom, rgba(255, 255, 255, 0), var(--bs-body-bg, #fff));
    }
</style>
