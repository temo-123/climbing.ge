<template>
    <div class="tabs"> 
        <div class="row">
            <div class="form-group">
                <button type="submit" class="btn btn-primary" @click="go_back()">{{ $t('common.back') }}</button>
            </div>
        </div>
        <div class="row">
            <div class="form-group">  
                <button type="submit" class="btn btn-primary" v-on:click="edit_spot_region()" >{{ $t('common.save') }}</button>
            </div>
        </div>
        <div class="row" v-if="errors.length != 0">
            <div class="col-md-12">
                <div class="alert alert-danger" role="alert" v-if="errors.us_name">
                    {{ $t('admin.regions.error_prefix_en_name') }} {{ errors.us_name[0] }}
                </div>

                <div class="alert alert-danger" role="alert" v-if="errors.ka_name">
                    {{ $t('admin.regions.error_prefix_ka_name') }} {{ errors.ka_name[0] }}
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12">
                <div class="row">
                    <div class="col" >
                        <input type="radio" id="1" :value="1" v-model="tab_num">
                        
                        <label for="1" >{{ $t('common.global_info') }}</label>
                    </div>
                    <div class="col" >
                        <input type="radio" id="2" :value="2" v-model="tab_num">
                        
                        <label for="2" >{{ $t('common.english_text') }}</label>
                    </div>
                    <div class="col" >
                        <input type="radio" id="3" :value="3" v-model="tab_num">
                        
                        <label for="3" >{{ $t('common.georgian_text') }}</label>
                    </div>
                </div>
            </div>
            <div class="row" v-show="tab_num == 1">
                <div class="jumbotron width_100">
                    <div class="container">
                        <h2 class="display-4"><span style="text-transform: capitalize">{{ $t('admin.regions.global_info_title') }}</span></h2>
                        <p class="lead">{{ $t('admin.regions.global_info_subtitle') }}</p>
                    </div>
                </div>
                <form >
                    <div class="form-group clearfix row" >
                        <label for="name" class='col-xs-2 control-label'> {{ $t('admin.regions.map_label') }} </label>
                        <div class="col-8">
                            <input type="text" v-model="data.map" name="map" class="form-control"> 
                        </div>
                    </div>
                </form>

                    <!-- own map geometry: main pin + points / lines / areas (saved on its own, map_geometry.md) -->
                    <div class="mt-3" v-if="$route.params.id">
                        <mapFeaturesEditor model="region" :id="$route.params.id" />
                    </div>
            </div>
            <div class="row" v-show="tab_num == 2">
                <div class="jumbotron width_100">
                    <div class="container">
                        <h2 class="display-4"><span style="text-transform: capitalize">{{ $t('admin.regions.en_info_title') }}</span></h2>
                        <p class="lead">{{ $t('admin.regions.en_info_subtitle') }}</p>
                    </div>
                </div>
                <form >
                    <div class="form-group clearfix">
                        <label for="name" class='col-xs-2 control-label'> {{ $t('admin.regions.en_name_label') }} </label>
                        <div class="col-8">
                            <input type="text" v-model="data.us_name" name="us_name" class="form-control"> 
                        </div>
                    </div>

                    <div class="form-group clearfix row">
                        <label for="region" class='col-md-2 control-label '> {{ $t('admin.regions.en_text_label') }} </label>
                        
                        <big_editor v-model="data.us_text" />
                    </div>
                </form>
            </div>
            <div class="row" v-show="tab_num == 3">
                <div class="jumbotron width_100">
                    <div class="container">
                        <h2 class="display-4"><span style="text-transform: capitalize">{{ $t('admin.regions.ka_info_title') }}</span></h2>
                        <p class="lead">{{ $t('admin.regions.ka_info_subtitle') }}</p>
                    </div>
                </div>
                <form >
                    <div class="form-group clearfix">
                        <label for="name" class='col-xs-2 control-label'> {{ $t('admin.regions.ka_name_label') }} </label>
                        <div class="col-8">
                            <input type="text" v-model="data.ka_name" name="ka_name" class="form-control"> 
                        </div>
                    </div>

                    <div class="form-group clearfix row">
                        <label for="region" class='col-md-2 control-label '> {{ $t('admin.regions.ka_text_label') }} </label>
                        
                        <big_editor v-model="data.ka_text" />
                    </div>
                </form>
            </div>
        </div>

    </div>
</template>

<script>
    import { defineAsyncComponent } from 'vue'
    // Leaflet is big — own chunk
    const mapFeaturesEditor = defineAsyncComponent(() => import('../../items/maps/MapFeaturesEditorComponent.vue'))
    // import { editor_config } from '../../../../mixins/editor/editor_config_mixin.js'

    // import { going } from '../../../../mixins/easy_navigation_mixin.js'
    export default {
        // mixins: [
        //     going,
        //     editor_config
        // ],
        components: {
            mapFeaturesEditor,
            // StackModal,
        },
        props: [
            // 'back_url',
            // 'category'
        ],
        data(){
            return {
                data: {
                    us_name: '',
                    // ru_name: '',
                    ka_name: '',

                    us_text: '',
                    // ru_text: '',
                    ka_text: '',

                    map: '',
                },

                us_text_editor_config: {},
                // ru_text_editor_config: {},
                ka_text_editor_config: {},

                tab_num: 1,

                errors: [],

                is_back_action: true,

            }
        },
        mounted() {
            this.get_editing_region_data()
        
            document.querySelector('body').style.marginLeft = '0';

            document.querySelector('.admin_page_header_navbar').style.marginLeft = '0';
        },
        beforeRouteLeave (to, from, next) {
            if(this.is_back_action == true){
                if (window.confirm(this.$t('common.confirm_leave_unsaved'))) {
                    this.is_back_action = false;
                    next()
                } else {
                    next(false)
                }
            } else {
                next()
            }
        },
        methods: {
            get_editing_region_data(){
                axios
                .get('/set_region/get_editing_region_data/'+this.$route.params.id, {
                    _method: 'GET'
                })
                .then(response => {
                    this.data = response.data
                })
                // .catch(err => {
                //     alert("get_editing_region_data error => "+err)
                // })
            },

            edit_spot_region() {
                axios
                .post('/set_region/edit_region/'+this.$route.params.id, {        
                    data: this.data,

                    _method: 'POST'
                })
                .then(response => {
                    this.go_back(true)
                })
                .catch(err => {
                    if (err.response.status == 422) {
                        this.errors = err.response.data.validation
                    }
                    // else{
                    //     alert("edit_spot_region error => "+err)
                    // }
                })
            },

            go_back: function(action = false) {
                this.is_back_action = this.$going.back(this, action)
            },
        }
    }
</script>

<style scoped>
    .tabs {
        /* display: flex; */
        flex-wrap: wrap;
    }
    .tabs label {
        order: 1;
        display: block;
        padding: 1rem 2rem;
        margin-right: 0.2rem;
        cursor: pointer;
        background: #ccced0;
        font-weight: bold;
        transition: background ease 0.2s;
    }
    .tabs .tab {
        order: 99;
        flex-grow: 1;
        width: 100%;
        display: none;
        padding: 1rem;
        background: #fff;
        /* border: 1px solid #ccc!important; */
    }
    .tabs input[type="radio"] {
        display: none;
    }
    .tabs input[type="radio"]:checked + label {
        background: #fff;
        border: 1px solid #ccc !important;
    }
    .tabs input[type="radio"]:checked + label + .tab {
        display: block;
    }

    @media (max-width: 45em) {
        .tabs .tab,
        .tabs label {
            order: initial;
        }
        .tabs label {
            width: 100%;
            margin-right: 0;
            margin-top: 0.2rem;
        }
    }
</style>