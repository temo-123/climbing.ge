<template>
    <div class="tabs"> 

        <div  v-if="general_infos.length">
            <div class="row">
                <div class="col-md-3 genera_block_action_but">
                    <input type="radio" :id="locale+'_'+value_name+'_new_info'" :name="locale+'_'+value_name+'_block_action'" v-model="global_blocks.block_action" value="new_info" @click="block_action('new_info')">
                    <label :for="locale+'_'+value_name+'_new_info'">{{ $t('common.new_info') }}</label><br>
                </div>
                <div class="col-md-3 genera_block_action_but">
                    <input type="radio" :id="locale+'_'+value_name+'_befor'" :name="locale+'_'+value_name+'_block_action'" v-model="global_blocks.block_action" value="befor" @click="block_action('befor')">
                    <label :for="locale+'_'+value_name+'_befor'">{{ $t('common.before') }}</label><br>
                </div>
                <div class="col-md-3 genera_block_action_but">
                    <input type="radio" :id="locale+'_'+value_name+'_after'" :name="locale+'_'+value_name+'_block_action'" v-model="global_blocks.block_action" value="after" @click="block_action('after')">
                    <label :for="locale+'_'+value_name+'_after'">{{ $t('common.after') }}</label><br>
                </div>
                <div class="col-md-3 genera_block_action_but">
                    <input type="radio" :id="locale+'_'+value_name+'_instead'" :name="locale+'_'+value_name+'_block_action'" v-model="global_blocks.block_action" value="instead" @click="block_action('instead')">
                    <label :for="locale+'_'+value_name+'_instead'">{{ $t('common.instead') }}</label>
                </div>
            </div>
        </div>

        <div class="form-group clearfix row">
            <label for="name" class='col-md-2 control-label'> {{ title_prop }} </label>
            <div class="col-md-10">
                <div class="col-md-12" v-if="global_blocks.block_action == 'befor'">
                    <select @change="block_id()" v-model="global_blocks.block_id"  class="form-control"> 
                        <option v-for="general_info in general_infos" :key="general_info.id" :value="general_info.id">{{ general_info.title }}</option>
                    </select> 
                </div>
            
                <div class="col-md-12" v-if="global_blocks.block_action == 'befor' || global_blocks.block_action == 'after' || global_blocks.block_action == 'new_info'">
                    <big_editor v-model="form_data" />
                </div>

                <div class="col-md-12" v-if="global_blocks.block_action == 'after' || global_blocks.block_action == 'instead'">
                    <select @change="block_id()" v-model="global_blocks.block_id"  class="form-control"> 
                        <option v-for="general_info in general_infos" :key="general_info.id" :value="general_info.id">{{ general_info.title }}</option>
                    </select> 
                </div>
            </div>
        </div>

    </div>
</template>

<script>
    export default {


        props: {
            title_prop: {
                type: String,
                default: "Title error"
            },

            value_name_prop: {
                type: String,
                default: ""
            },

            form_data_prop: {
                type: String,
                default: ""
            },
            form_value_name_prop: {
                type: String,
                default: ""
            },

            block_action_prop: {
                type: String,
                default: "new_info"
            },
            block_id_prop: {
                type: Number,
                default: 0
            },

            locale_prop: {
                type: String,
            },

            get_data_in_component_prop: {
                type: Boolean,
                default: true
            },
            global_data_array_prop: {
                type: Array,
                default: []
            },
        },
            computed: {
            },
            data(){
                return {
                    general_infos: [],

                form_data: this.form_data_prop,
                locale: this.locale_prop,
                form_value_name: this.form_value_name_prop,
                value_name: this.value_name_prop,

                global_blocks: {
                    block_action: 'new_info',
                    block_id: 0,
                }
            }
        },
        mounted() {
            if(this.get_data_in_component_prop == true){
                this.get_general_info()
            }
            
            this.global_blocks.block_action = this.block_action_prop
            this.global_blocks.block_id = this.block_id_prop
            this.general_infos = this.global_data_array_prop
        },
        watch: {
            form_data: function() {
                this.input_event()
            },
            // edit forms mount before the article loads — pick up the saved text when it arrives
            form_data_prop: function(value) {
                if (value !== this.form_data) this.form_data = value
            },
            block_action_prop: function(){
                this.global_blocks.block_action = this.block_action_prop
            },
            block_id_prop: function(){
                this.global_blocks.block_id = this.block_id_prop
            },
            global_data_array_prop: function(){
                if(this.get_data_in_component_prop == false){
                    this.general_infos = this.global_data_array_prop
                }
            },
        },
        methods: {
            get_general_info(){
                if(this.get_data_in_component_prop == true){
                    axios
                    .get('/get_general_info/get_all_general_infos')
                    .then(response => {
                        this.general_infos = response.data                
                    })
                    .catch(
                        errors => console.log(errors)
                    );
                }
            },

            input_event(){
                this.$emit('get_form_data', {
                    locale: this.locale,
                    form_data: this.form_data,
                    form_value_name: this.form_value_name
                } )
            },

            block_action(status){
                this.global_blocks.block_action = status
                this.$emit('get_global_blocks_status', {
                    value_name: this.value_name,
                    block_action: this.global_blocks.block_action,
                })
            },

            block_id(){
                this.$emit('get_global_blocks_id', {
                    value_name: this.value_name,
                    block_id: this.global_blocks.block_id
                })
            },
        }
    }
</script>

<style>
.genera_block_action_but label{
    background-color: #ffc9c9;
    border: 1px solid #424242 !important;
}
</style>