<template>
    <div class="tabs"> 
        <div class="col_md_12">
            <div class="row">
                <div class="form-group">  
                    <button type="submit" class="btn btn-primary"  form="edi_product_category" >{{ $t('common.save') }}</button>
                    <button type="submit" class="btn btn-primary" v-on:click="go_back()" >{{ $t('admin.shop.go_back') }}</button>
                </div>
            </div>
            <div class="row">
                <div class="col-md-12">
        
                    <input type="radio" name="tabs" id="1" checked="checked">
                    <label for="1" >{{ $t('common.global_info') }}</label>
                    <div class="tab" >
                        <div class="jumbotron jumbotron-fluid">
                            <div class="container">
                                <h2 class="display-4">{{ $t('admin.shop.edit_category_title') }}</h2>
                                <!-- <p class="lead">Article global information.</p> -->
                            </div>
                        </div>

                        <form v-on:submit.prevent="edit_category" id="edi_product_category" class="form">
                            <div class="form-group clearfix">
                                <label for="name" class='col-xs-2 control-label'> {{ $t('admin.shop.en_name_label') }} </label>
                                <div class="col-10">
                                    <input type="text" v-model="data.us_name" name="us_name" class="form-control" required>
                                    <div class="alert alert-danger" role="alert" v-if="errors.us_name">
                                        {{ errors.us_name[0] }}
                                    </div>
                                </div>
                            </div>
                            <div class="form-group clearfix">
                                <label for="name" class='col-xs-2 control-label'> {{ $t('admin.shop.ka_name_label') }} </label>
                                <div class="col-10">
                                    <input type="text" v-model="data.ka_name" name="ka_name" class="form-control" required>
                                    <div class="alert alert-danger" role="alert" v-if="errors.ka_name">
                                        {{ errors.ka_name[0] }}
                                    </div>
                                </div>
                            </div>
                            <!-- size guide: one row per line, cells split by "|", first line = header (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#size-guides) -->
                            <div class="form-group clearfix">
                                <label class='col-xs-2 control-label'>{{ $t('admin.size_guide.label') }} (EN)</label>
                                <div class="col-10">
                                    <textarea v-model="data.us_size_guide" rows="5" maxlength="5000" class="form-control font-monospace" :placeholder="$t('admin.size_guide.placeholder')"></textarea>
                                </div>
                            </div>
                            <div class="form-group clearfix">
                                <label class='col-xs-2 control-label'>{{ $t('admin.size_guide.label') }} (KA)</label>
                                <div class="col-10">
                                    <textarea v-model="data.ka_size_guide" rows="5" maxlength="5000" class="form-control font-monospace" :placeholder="$t('admin.size_guide.placeholder')"></textarea>
                                    <small class="text-muted">{{ $t('admin.size_guide.help') }}</small>
                                </div>
                            </div>
                        </form>
        
                        <subcategoryControl :category_id_prop="data.id"/>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import subcategoryControl from './subcategories/subcategoryControlComponent.vue'

    export default {
        components: {
            subcategoryControl,
        },
        data(){
            return {
                data: {
                    us_name: '',
                    // ru_name: '',
                    ka_name: '',
                    us_size_guide: '',
                    ka_size_guide: '',
                },

                is_back_action_query: true,

                errors: [],

                editing_category_id: this.$route.params.id,
            }
        },
        mounted() {
            this.get_editing_category_data()
        
            document.querySelector('body').style.marginLeft = '0';
            document.querySelector('.admin_page_header_navbar').style.marginLeft = '0';
        },
        beforeRouteLeave (to, from, next) {
            if(this.is_back_action_query == true){
                if (window.confirm(this.$t('common.confirm_leave_unsaved'))) {
                    this.is_back_action_query = false;
                    next()
                } else {
                    next(false)
                }
            }else {
                next()
            }
        },
        methods: {
            get_editing_category_data() {
                axios
                .get('/set_product/set_product_category/get_editing_product_category/' + this.editing_category_id)
                .then(response => {
                    this.data = response.data
                })
                .catch(error => console.log(error))
            },
            edit_category() {
                axios
                .post('/set_product/set_product_category/edit_product_category/' + this.editing_category_id, {        
                    data: this.data,
                    _method: 'POST'
                })
                .then((response)=> { 
                    this.go_back(true)
                })
                .catch(error =>{
                    if (error.response.status == 422) {
                        this.errors = error.response.data.errors
                    }
                })
            },

            go_back: function(action = false) {
                this.is_back_action_query = this.$going.back(this, action)
            },
        }
    }
</script>
