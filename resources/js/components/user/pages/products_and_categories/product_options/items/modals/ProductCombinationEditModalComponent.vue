<template>
<div>
    <stack-modal
        :show="is_edit_modal"
        size="xxl"
        :title="$t('admin.shop.edit_combination_title')"
        @close="close"
        @save="save"
        :saveButton="{ visible: true, title: $t('common.save'), btnClass: { 'btn btn-primary': true } }"
        :cancelButton="{ visible: false }"
    >
        <div v-show="is_loading || is_loading_modal" class="row justify-content-center">
            <div class="col-md-4">
                <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" alt="loading">
            </div>
        </div>

        <div v-show="!is_loading && !is_loading_modal" class="row g-3">

            <!-- Col 1: fields -->
            <div class="col-md-4">
                <label class="form-label">{{ $t('common.name') }}</label>
                <input type="text" v-model="local_data.name" class="form-control mb-3" :placeholder="$t('common.name')">

                <label class="form-label">{{ $t('admin.shop.price_label') }}</label>
                <input type="number" v-model="local_data.price" class="form-control mb-3" :placeholder="$t('admin.shop.price_label')">

                <label class="form-label">{{ $t('admin.shop.currency_label') }}</label>
                <select class="form-control mb-3" v-model="local_data.currency">
                    <option value="₾">₾</option>
                    <option value="$" disabled>$</option>
                    <option value="€" disabled>€</option>
                </select>

                <label class="form-label">{{ $t('admin.shop.discount_percent_label') }}</label>
                <input type="number" min="0" max="100" v-model="local_data.discount" class="form-control mb-3" :placeholder="$t('admin.shop.discount_col')">

                <label class="form-label">{{ $t('admin.shop.barcode_label') }}</label>
                <div v-if="!local_data.barcode" class="mb-3">
                    <div class="d-flex gap-2">
                        <input type="text" v-model="barcode_input" class="form-control"
                               :placeholder="$t('admin.shop.scan_or_type_placeholder')" @keydown.enter.prevent="set_barcode_from_input">
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="set_barcode_from_input" :disabled="!barcode_input">{{ $t('admin.shop.set_btn') }}</button>
                        <button type="button" class="btn btn-outline-primary btn-sm" @click="generate_barcode">{{ $t('admin.shop.gen_btn') }}</button>
                    </div>
                </div>
                <div v-else class="mb-3">
                    <div class="d-flex align-items-center gap-2 bg-light border rounded p-2">
                        <code class="flex-grow-1 fw-bold text-primary">{{ local_data.barcode }}</code>
                        <button type="button" class="btn btn-sm btn-outline-danger" @click="local_data.barcode = ''">✕</button>
                    </div>
                </div>

                <!-- Selected tags -->
                <div v-if="local_data.selected_options && local_data.selected_options.length > 0">
                    <label class="form-label">{{ $t('admin.shop.selected_options_count', { count: local_data.selected_options.length }) }}</label>
                    <div class="d-flex flex-wrap gap-1">
                        <span v-for="opt in local_data.selected_options" :key="opt.id" class="opt-tag"
                              :class="{ 'opt-tag-short': is_short(opt) }"
                              :title="is_short(opt) ? $t('admin.shop.combination_option_short', { stock: opt.stock, qty: opt.quantity || 1 }) : null">
                            {{ opt.name }}
                            <span class="opt-tag-x-sign">×</span>
                            <input type="number" min="1" step="1" class="opt-tag-qty" v-model.number="opt.quantity"
                                   :title="$t('admin.shop.combination_option_quantity')" :aria-label="$t('admin.shop.combination_option_quantity')"
                                   @change="opt.quantity = Math.max(1, parseInt(opt.quantity) || 1)">
                            <span v-if="is_short(opt)" class="opt-tag-short-label">{{ $t('admin.shop.out_of_stock') }}</span>
                            <span class="opt-tag-x" @click="remove_option(opt.id)">✕</span>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Col 2: product select + options -->
            <div class="col-md-4">
                <label class="form-label">{{ $t('admin.shop.select_product_label') }}</label>
                <select class="form-control mb-3" v-model="selected_product_id"
                        @change="on_product_change" :disabled="is_loading_products">
                    <option value="">{{ $t('admin.shop.choose_product_placeholder') }}</option>
                    <option v-for="p in products_list" :key="p.id" :value="p.id">{{ p.title }}</option>
                </select>

                <div v-if="is_loading_options" class="text-center py-3">
                    <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" style="width:28px;" alt="">
                </div>
                <div v-else-if="selected_product_id && product_options.length === 0" class="text-muted py-2">
                    {{ $t('admin.shop.no_options_for_product') }}
                </div>
                <div v-else-if="product_options.length > 0" class="options-list border rounded">
                    <div v-for="opt in product_options" :key="opt.id"
                         class="opt-row d-flex align-items-center gap-2 p-2 border-bottom"
                         :class="{ 'opt-selected': is_selected(opt.id) }"
                         @click="toggle_option(opt)">
                        <input type="checkbox" :checked="is_selected(opt.id)" @click.stop="toggle_option(opt)">
                        <div>
                            <div class="fw-bold" style="font-size:13px;">{{ opt.name }}</div>
                            <div class="text-muted" style="font-size:11px;">{{ opt.price }} {{ opt.currency }}
                                <template v-if="opt.stock !== undefined"> · <span :class="{ 'text-danger': opt.stock <= 0 }">{{ $t('admin.shop.in_stock_count', { n: opt.stock }) }}</span></template>
                            </div>
                        </div>
                    </div>
                </div>
                <small class="text-muted">{{ $t('admin.shop.select_product_hint') }}</small>
            </div>

            <!-- Col 3: images -->
            <div class="col-md-4">
                <div v-if="editing_images.length > 0" class="mb-3">
                    <label class="form-label">{{ $t('admin.shop.saved_images_count', { count: editing_images.length }) }}</label>
                    <div class="row g-2">
                        <div class="col-6" v-for="img in editing_images" :key="img.id">
                            <div class="card h-100">
                                <div class="img-thumb" @click="open_image(editing_images.indexOf(img))">
                                    <img loading="lazy" decoding="async" :src="'../../../../images/product_option_img/' + img.image"
                                         style="width:100%; height:100%; object-fit:cover; cursor:pointer;">
                                </div>
                                <div class="card-footer p-1">
                                    <button class="btn btn-danger btn-sm w-100"
                                            @click="$emit('del_combination_image', img.id)">{{ $t('common.delete') }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <gallery_images_add
                    :crop_ratio_prop="{ width: 16, height: 9 }"
                    :title_prop="$t('admin.shop.add_new_images_title')"
                    @update_gallery_images="$emit('update_adding_images', $event)"
                />
            </div>
        </div>
    </stack-modal>

    <Teleport to="body">
        <div class="lb-overlay" v-if="open_img && editing_images.length > 0" @click.self="close_image">
            <div class="lb-close" @click="close_image">&#x2715;</div>
            <img loading="lazy" decoding="async" :src="'../../../../images/product_option_img/' + editing_images[active_index].image" class="lb-img" />
            <div class="lb-nav" v-if="editing_images.length > 1">
                <div class="lb-prev" @click="prev_image"><i class="fa fa-chevron-left"></i></div>
                <div class="lb-next" @click="next_image"><i class="fa fa-chevron-right"></i></div>
            </div>
        </div>
    </Teleport>
</div>
</template>

<script>
import axios from 'axios'
import gallery_images_add from '../../../../../items/gallery/galleryImageAddComponent.vue'

export default {
    components: { gallery_images_add },
    props: {
        is_edit_modal: { type: Boolean, required: true },
        editing_data: { type: Object, default: () => ({}) },
        editing_images: { type: Array, default: () => [] },
        is_loading: { type: Boolean, default: false },
        is_loading_modal: { type: Boolean, default: false }
    },
    data() {
        return {
            barcode_input: '',
            selected_product_id: '',
            products_list: [],
            product_options: [],
            is_loading_products: false,
            is_loading_options: false,
            open_img: false,
            active_index: 0
        }
    },
    computed: { local_data() { return this.editing_data } },
    watch: {
        is_edit_modal(val) { if (val) this.load_products() }
    },
    methods: {
        async load_products() {
            this.is_loading_products = true
            this.selected_product_id = ''; this.product_options = []
            try {
                const res = await axios.get('/set_product/set_product_combination/search_products', { params: { query: '' } })
                this.products_list = res.data.products || []
            } catch (e) { console.error(e) } finally { this.is_loading_products = false }
        },
        async on_product_change() {
            this.product_options = []
            if (this.selected_product_id) await this.load_product_options(this.selected_product_id)
        },
        async load_product_options(id) {
            this.is_loading_options = true
            try {
                const res = await axios.get('/set_product/set_product_combination/get_product_options/' + id)
                this.product_options = res.data.options || []
            } catch (e) { console.error(e) } finally { this.is_loading_options = false }
        },
        is_selected(id) { return (this.local_data.selected_options || []).some(o => o.id === id) },
        // fewer in the general warehouse than one combination needs → the combination is out of stock
        is_short(opt) { return opt.stock !== undefined && opt.stock !== null && Number(opt.stock) < Math.max(1, parseInt(opt.quantity) || 1) },
        toggle_option(opt) {
            if (!this.local_data.selected_options) this.local_data.selected_options = []
            if (this.is_selected(opt.id)) { this.remove_option(opt.id) }
            else {
                const p = this.products_list.find(p => p.id == this.selected_product_id)
                this.local_data.selected_options.push({ ...opt, quantity: 1, product_name: p?.title ?? '' })
            }
        },
        remove_option(id) {
            const i = (this.local_data.selected_options || []).findIndex(o => o.id === id)
            if (i !== -1) this.local_data.selected_options.splice(i, 1)
        },
        generate_barcode() {
            let d = ''; for (let i = 0; i < 12; i++) d += Math.floor(Math.random() * 10)
            let s = 0; for (let i = 0; i < 12; i++) s += parseInt(d[i]) * (i % 2 === 0 ? 1 : 3)
            this.local_data.barcode = d + ((10 - (s % 10)) % 10); this.barcode_input = ''
        },
        set_barcode_from_input() {
            if (this.barcode_input.trim()) { this.local_data.barcode = this.barcode_input.trim(); this.barcode_input = '' }
        },
        open_image(i) { this.active_index = i; this.open_img = true },
        close_image() { this.open_img = false },
        prev_image() { this.active_index = this.active_index === 0 ? this.editing_images.length - 1 : this.active_index - 1 },
        next_image() { this.active_index = this.active_index === this.editing_images.length - 1 ? 0 : this.active_index + 1 },
        close() {
            this.barcode_input = ''; this.selected_product_id = ''; this.product_options = []; this.products_list = []
            this.$emit('close_edit_modal')
        },
        save() { this.$emit('edit_combination') }
    }
}
</script>

<style scoped>
.form-label { font-weight: 500; margin-bottom: 4px; }
.options-list { max-height: 340px; overflow-y: auto; }
.opt-row { cursor: pointer; transition: background .12s; }
.opt-row:hover { background: var(--cg-accent-soft); }
.opt-selected { background: var(--cg-accent-soft); }
.opt-tag { display:inline-flex; align-items:center; gap:4px; background:var(--cg-accent); color:#fff; border-radius:4px; padding:3px 8px; font-size:12px; }
.opt-tag-x { cursor:pointer; opacity:.8; }
.opt-tag-x-sign { opacity:.85; }
.opt-tag-short { background:var(--bs-danger); }
.opt-tag-short-label { font-size:10px; font-weight:700; text-transform:uppercase; }
.opt-tag-qty { width:52px; padding:0 4px; border:0; border-radius:3px; font-size:12px; line-height:18px; color:var(--bs-body-color); background:#fff; }
.opt-tag-x:hover { opacity:1; }
.img-thumb { height:100px; overflow:hidden; display:flex; align-items:center; justify-content:center; background:var(--cg-chalk); }
.lb-overlay { position:fixed; top:0; right:0; bottom:0; left:0; z-index:999999; background:#000000d9; display:flex; align-items:center; justify-content:center; }
.lb-img { max-width:92%; max-height:85%; position:absolute; top:50%; left:50%; transform:translate(-50%,-50%); }
.lb-close { position:absolute; top:14px; right:18px; color:#ccc; font-size:2em; cursor:pointer; z-index:1000000; }
.lb-close:hover { color:#fff; }
.lb-nav { position:absolute; top:50%; left:0; right:0; transform:translateY(-50%); display:flex; justify-content:space-between; }
.lb-prev, .lb-next { cursor:pointer; font-size:3em; color:#ccc; padding:0 14px; }
.lb-prev:hover, .lb-next:hover { color:#fff; }
</style>
