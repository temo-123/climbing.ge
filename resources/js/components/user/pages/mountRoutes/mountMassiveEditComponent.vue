<template>
    <div class="tabs"> 
        <div class="row justify-content-center" v-if="is_loading">
            <div class="col-md-4">
                <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" alt="loading">
            </div>
        </div>
        <div class="row" v-if="!is_loading">
            <div class="form-group">
                <button type="submit" class="btn btn-primary" @click="go_back()">{{ $t('common.back') }}</button>
            </div>
        </div>
        <div class="row" v-if="!is_loading">
            <div class="form-group col-md-12">
                <notify_subscribers :notify_mode_prop="notify_mode" @item_data="notify_mode = $event" />
            </div>
        </div>
        <div class="row" v-if="!is_loading">
            <div class="form-group">
                <button type="submit" class="btn btn-primary" v-on:click="edit_mount()" >{{ $t('common.save') }}</button>
            </div>
        </div>
        <div class="row"  v-if="error.length != 0">
            <validator_alerts_component
                :errors_prop="error"
            />
        </div>
        <div class="row" v-if="!is_loading">
            <!-- <div class="col-12"> -->
                <div class="row width_100">
                    <div class="col-md-3" >
                        <input type="radio" id="1" :value="1" v-model="tab_num">
                        
                        <label for="1" >{{ $t('common.global_info') }}</label>
                    </div>
                    <div class="col-md-3" >
                        <input type="radio" id="2" :value="2" v-model="tab_num">
                        
                        <label for="2" >{{ $t('common.english_text') }}</label>
                    </div>
                    <div class="col-md-3" >
                        <input type="radio" id="3" :value="3" v-model="tab_num">
                        
                        <label for="3" >{{ $t('common.georgian_text') }}</label>
                    </div>
                <!-- </div> -->
            </div>
            <!-- <div class="col-12"> -->
                <div class="row width_100" v-show="tab_num == 1">
                    <div class="jumbotron width_100">
                        <div class="row">
                            <div class="col-12">
                                <h2 class="display-4"><span>{{ $t('admin.mount_routes.mount_massive_global_info_title') }}</span></h2>
                                <p class="lead">{{ $t('admin.mount_routes.mount_massive_global_info_subtitle') }}</p>
                            </div>
                        </div>
                    </div>
                    <form class="width_100">
                        <published_item
                            :published_prop="data.global_data.published ?? 0"
                            @item_data="data.global_data.published = $event"
                        />

                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.demo_name_label') }} </label>
                            <div class="col-md-10">
                                <input type="text" v-model="data.global_data.name" name="demo name" class="form-control">
                            </div>
                        </div>

                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.regions.map_label') }} </label>
                            <div class="col-md-10">
                                <input type="text" v-model="data.global_data.map" name="map" class="form-control">
                                <!-- <div class="alert alert-danger" role="alert" v-if="errors.map">
                                    {{ errors.map[0] }}
                                </div> -->
                            </div>
                        </div>

                    <!-- own map geometry: main pin + points / lines / areas (saved on its own, map_geometry.md) -->
                    <div class="mt-3" v-if="$route.params.id">
                        <mapFeaturesEditor model="mount" :id="$route.params.id" />
                    </div>

                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.weather_label') }} </label>
                            <div class="col-md-10">
                                <input type="text" v-model="data.global_data.weather" name="weather" class="form-control">
                                <!-- <div class="alert alert-danger" role="alert" v-if="errors.weather">
                                    {{ errors.weather[0] }}
                                </div> -->
                            </div>
                        </div>
                    </form>

                </div>
                <div class="row" v-show="tab_num == 2">
                    <div class="jumbotron width_100">
                        <div class="container">
                            <h2 class="display-4"><span>{{ $t('admin.mount_routes.mount_massive_en_info_title') }}</span></h2>
                            <p class="lead">{{ $t('admin.mount_routes.mount_massive_en_info_subtitle') }}</p>
                        </div>
                    </div>
                    <form  class="width_100">

                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.title_english_label') }} </label>
                            <div class="col-md-10">
                                <input type="text" name="name" v-model="data.us_data.title" class="form-control">
                                <!-- <div class="alert alert-danger" role="alert" v-if="errors.name">
                                    {{ errors.name[0] }}
                                </div> -->
                            </div>
                        </div>
                        <hr>
                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.english_text_label') }} </label>
                            <div class="col-md-10">
                                    <!-- <textarea type="text"  name="text" rows="15" class="form-cotrol xs-textarea form-control"></textarea> -->
                                <big_editor v-model="data.us_data.text" />
                            </div>
                        </div>
                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.english_description_label') }} </label>
                            <div class="col-md-10">
                                <!-- <textarea type="text"  name="description" rows="15" class="form-cotrol xs-textarea form-control"></textarea> -->
                                <small_editor v-model="data.us_data.short_description" />
                            </div>
                        </div>
                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.english_how_get_label') }} </label>
                            <div class="col-md-10">
                                <!-- <textarea type="text"  name="how_get" rows="15" class="form-cotrol xs-textarea form-control"></textarea> -->
                                <big_editor v-model="data.us_data.how_get" />
                            </div>
                        </div>
                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.english_best_time_label') }} </label>
                            <div class="col-md-10">
                                <!-- <textarea type="text" name="best_time" rows="15" class="form-cotrol xs-textarea form-control"></textarea> -->
                                <big_editor v-model="data.us_data.best_time" />
                            </div>
                        </div>
                    </form>
                </div>
                <div class="row" v-show="tab_num == 3">
                    <div class="jumbotron width_100">
                        <div class="container">
                            <h2 class="display-4"><span>{{ $t('admin.mount_routes.mount_massive_ka_info_title') }}</span></h2>
                            <p class="lead">{{ $t('admin.mount_routes.mount_massive_ka_info_subtitle') }}</p>
                        </div>
                    </div>
                    <form  class="width_100">
                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.title_georgian_label') }} </label>
                            <div class="col-md-10">
                                <input type="text" name="name_ru" v-model="data.ka_data.title" class="form-control">
                            </div>
                        </div>
                        <hr>
                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.georgian_text_label') }} </label>
                            <div class="col-md-10">
                                <!-- <textarea type="text"  name="text_ru" rows="15" class="form-cotrol xs-textarea form-control"></textarea> -->
                                <big_editor v-model="data.ka_data.text" />
                            </div>
                        </div>
                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.georgian_description_label') }} </label>
                            <div class="col-md-10">
                                <!-- <textarea type="text"  name="description" rows="15" class="form-cotrol xs-textarea form-control"></textarea> -->
                                <small_editor v-model="data.ka_data.short_description" />
                            </div>
                        </div>
                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.georgian_how_get_label') }} </label>
                            <div class="col-md-10">
                                <!-- <textarea type="text"  name="how_get" rows="15" class="form-cotrol xs-textarea form-control"></textarea> -->
                                <big_editor v-model="data.ka_data.how_get" />
                            </div>
                        </div>
                        <div class="form-group row">
                            <label for="name" class='col-md-2 control-label'> {{ $t('admin.mount_routes.georgian_best_time_label') }} </label>
                            <div class="col-md-10">
                                <!-- <textarea type="text"  name="best_time_ru" rows="15" class="form-cotrol xs-textarea form-control"></textarea> -->
                                <big_editor v-model="data.ka_data.best_time" />
                            </div>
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
    // import validator_alerts_component from '../../items/validator_alerts_component.vue'
    import notify_subscribers from '../../items/form/parts/NotifySubscribersComponent.vue'
    import published_item from '../../items/form/parts/PublishedValueComponent.vue'
    export default {
        mixins: [
            ],
        props: [
            //
        ],
        components: {
            mapFeaturesEditor,
            notify_subscribers,
            published_item,
            // validator_alerts_component
        },
        data(){
            return {
                notify_mode: 'none',
                data: {
                    us_data: {
                        title: '',
                        short_description: '',
                        text: '',
                        route: '',
                        how_get: '',
                        best_time: '',
                    },
                    ka_data: {
                        title: '',
                        short_description: '',
                        text: '',
                        route: '',
                        how_get: '',
                        best_time: '',
                    },
                    // ka_data: {
                    //     title: '',
                    //     short_description: '',
                    //     text: '',
                    //     route: '',
                    //     how_get: '',
                    //     best_time: '',
                    // },
                    global_data: {
                        demo_image: "",
                        map: "",
                        weather: "",
                        published: 0,
                    },
                },
                editor_config: {
                    us_short_description_text_editor: {},
                    us_text_editor_config: {},
                    us_info_editor_config: {},
                    us_how_get_editor_config: {},
                    us_best_time_editor_config: {},

                    ka_short_description_text_editor: {},
                    ka_text_editor_config: {},
                    ka_info_editor_config: {},
                    ka_how_get_editor_config: {},
                    ka_best_time_editor_config: {},
                },

                is_loading: false,

                tab_num: 1,

                error: [],

                is_back_action: false,
            }
        },
        mounted() {
            this.get_editing_data()
            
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
            }else {
                next()
            }
        },
        // created() {
        //     // so nice
        //     // console.log(`${this.$going.back(this.is_back_action, this, true)} is currently logged in.`);
        //     this.$test()
        // },
        methods: {
            edit_mount: function () {
                axios
                .post('/set_mount/edit_mount_massive/' + this.$route.params.id, {
                    data: this.data,
                    notify_mode: this.notify_mode,
                })
                .then(Response => { 
                    this.go_back(true)
                })
                .catch(error =>{
                    if (error.response.status == 422) {
                        this.error = error.response.data.validation
                    }
                    // else {
                    //     alert(error)
                    // }
                })
            },

            get_editing_data: function() {
                axios
                .get('/set_mount/get_editing_mount_massive_data/'+this.$route.params.id)
                .then(response => {
                    this.data = response.data
                })
                // .catch(
                //     error => alert(error)
                // );
            },

            go_back: function(action = false) {
                this.is_back_action = this.$going.back(this, action)
            },
        }
    }
</script>
