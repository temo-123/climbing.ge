<template>
    <div>
        <button @click="show_modal()" class="btn btn-success" >{{ $t('shop.product.message.title') }}</button>

        <StackModal
            :show="is_product_order_message_form_model"
            :title="$t('shop.product.message.form_title')"
            @close="is_product_order_message_form_model=false"
            :saveButton="{ visible: false }"
            :cancelButton="{ visible: false }"
        >
            <div class="d-flex justify-content-center p-4" v-if="is_loader">
                <div class="spinner-border" role="status">
                    <span class="visually-hidden">{{ $t('blog.loading.loading') }}</span>
                </div>
            </div>

            <div v-if="!is_loader">
                <div class="alert alert-warning" role="alert">
                    <p>{{ $t('shop.product.message.form_alert') }}</p>
                </div>

                <div v-if="option_name_prop" class="alert alert-info" role="alert">
                    <strong>{{ $t('shop.product.message.selected_variant_label') }}:</strong> {{ option_name_prop }}
                </div>

                <form v-on:submit.prevent="send_message" id="send_order_message">
                    <p>{{ $t('shop.product.message.form_number_area') }}</p>
                    <input type="text" name="name" v-model="form_data.number" class="form-control mb-3">

                    <p>{{ $t('shop.product.message.form_text_area') }}</p>
                    <textarea v-model="form_data.text" class="form-control mb-3" rows="10" minlength="50" :placeholder="$t('shop.production.requirements_ph')" required></textarea>

                    <button type="submit" class="btn btn-primary">
                        {{ $t('common.send_email') }}
                    </button>
                </form>
            </div>
        </StackModal>
    </div>
</template>
<script>
    export default {
        components: {},
        props: [
            "product_id_prop",
            "option_id_prop",
            "option_name_prop",
        ],
        data() {
            return {
                is_verify_isset: false,
                is_loader: false,
                is_product_order_message_form_model: false,

                loadRecaptchaScript: false,

                form_data: {
                    text: '',
                    number: '',
                },

                MIX_GOOGLE_CAPTCHA_SITE_KEY: process.env.MIX_GOOGLE_CAPTCHA_SITE_KEY,
            }
        },
        watch: {
            // product_id: function(){
                // this.get_feedbacks()
            // },
        },
        mounted() {
            // this.get_user_info()
        },
        methods: {
            onCaptchaVerified() {
                this.is_verify_isset = true
            },
            onCaptchaExpired(){
                this.is_verify_isset = false
            },

            show_modal(feedback_id){
                this.complaint_feedback_id = feedback_id
                this.is_product_order_message_form_model = true
            },

            close_modal(){
                this.is_product_order_message_form_model = false
                this.form_data = {
                    text: '',
                    number: ''
                }
            },

            send_message(){
                this.is_loader = true
                axios
                .post('/set_order/castam_prodaction_message/'+this.product_id_prop,{
                    form_data: this.form_data,
                    option_id: this.option_id_prop,
                })
                .then(response => {
                    alert(response.data)
                    this.close_modal()
                })
                .catch()
                .finally(() => this.is_loader = false);
            },
        }
    }
</script>