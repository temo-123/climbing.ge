<template>
    <div class="container">
        <div class="row">
            <div class="col-md-12">

                <div class="error-template" v-if="loading">
                    <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" alt="">
                </div>

                <div class="error-template" v-if="!loading">
                    <h1> {{ $t("unfollow.title") }} </h1>
                    <div class="error-details">
                        {{ $t("unfollow.description") }}
                    </div>
                    <div class="error-actions">
                        <router-link :to="'/'" exact class="btn btn-primary btn-lg">
                            <span class="glyphicon glyphicon-home"></span>
                            {{ $t("unfollow.go_home") }}
                        </router-link>
                    </div>
                    <h2>{{ $t('global.ui.by_climbing_ge') }}</h2>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
    import servicesListComponent from '../../global_components/ServicesListComponent.vue'
    import messageComponent from '../../global_components/MessageComponent'
    // import metaData from '../items/MetaDataComponent'
    export default {
        components: {
            // metaData,
            messageComponent,
            servicesListComponent
        },
        data() {
            return {
                message: [],
                loading: false,
            }
        },
        mounted() { 
            this.unfollow()
        },
        methods: {
            unfollow(){
                this.loading = true
                if(confirm(this.$t('unfollow.confirm_unfollow'))){
                    axios
                    // the link from the follow mail: /unfollow/{id}?t={signature}
                    .post('/set_follow/del_follower/'+this.$route.params.id, {
                        _method: 'DELETE',
                        t: this.$route.query.t || '',
                    })
                    .then(Response => {
                        alert(Response.data)
                    })
                    .catch((error) => {
                        alert(error.response?.data || this.$t('common.error'))
                    })
                    .finally(() => (this.loading = false));
                }
                else{
                    this.loading = false
                    this.$router.push({ name: 'index' });
                }
            }
        }
    }
</script>

<style>
/*  */
</style>