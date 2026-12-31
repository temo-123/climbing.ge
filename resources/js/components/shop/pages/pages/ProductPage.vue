<template>
    <div>
        <div class="row" v-if="is_loading">
            <div class="col-md-4">
                <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" alt="loading" class="article_loader">
            </div>
        </div>
        <div class="product-detail" v-if="!is_loading">
            <!-- phones: once the buy box scrolls away, keep price + CTA at the bottom -->
            <transition name="cg-buybar">
                <div v-if="isOnlineOrderCartFlow && show_buy_bar" class="cg-buybar d-md-none d-print-none">
                    <div class="cg-buybar__info">
                        <strong>{{ product.locale_product.title }}</strong>
                        <span class="cg-buybar__price">₾ {{ actyve_price.new_price || actyve_price.price || (product.new_min_price || product.min_price) }}</span>
                    </div>
                    <button
                        v-if="user.length != 0 && product_modification_for_cart != 'All' && select_product_max_quantyty > 0"
                        type="button" class="btn btn-hold" :disabled="addingToCart" @click="add_to_cart()"
                    >
                        <i class="fa" :class="addingToCart ? 'fa-spinner fa-spin' : 'fa-cart-plus'" aria-hidden="true"></i> {{ $t('shop.add to cart') }}
                    </button>
                    <button v-else type="button" class="btn btn-hold" @click="scroll_to_buy_box">
                        {{ isOutOfStock ? $t('shop.back_in_stock.notify') : $t('shop.product.select_variant') }}
                    </button>
                </div>
            </transition>
            <div class="container">
                <div class="_cont detail-top">
                    <div class="cols">
                        <div class="col-md-6">
                            <div class="big">
                                <ProductImageZoom
                                    v-if="items.length"
                                    :items="items"
                                    :alt-base="product.locale_product.title"
                                />
                                <div class="container" v-else>
                                    <shop-img :src="'/public/images/site_img/demo_imgs/shop_demo.jpg'" :alt="product.locale_product.title" />
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6 product-info-panel">
                            <div class="product-header">
                                <div class="product-title-section">
                                    <!-- Home › Category › Subcategory — each opens the catalog filtered to it -->
                                    <nav v-if="product.category && product.category.subcategory" class="pd-category" :aria-label="$t('shop.product_page.category_label')">
                                        <ol class="breadcrumb">
                                            <li class="breadcrumb-item">
                                                <router-link :to="{ name: 'catalog', params: { locale: $locale_param() } }"><i class="fa fa-home" aria-hidden="true"></i> {{ $t('guide.breadcrumb home') }}</router-link>
                                            </li>
                                            <li class="breadcrumb-item" v-if="product.category.category">
                                                <router-link :to="{ name: 'catalog', params: { locale: $locale_param() }, query: { category_id: product.category.category.id } }">{{ product.category.category.name }}</router-link>
                                            </li>
                                            <li class="breadcrumb-item">
                                                <router-link :to="{ name: 'catalog', params: { locale: $locale_param() }, query: { category_id: product.category.category ? product.category.category.id : undefined, subcategory_id: product.category.subcategory.id } }">{{ product.category.subcategory.name }}</router-link>
                                            </li>
                                        </ol>
                                    </nav>
                                    <breadcrumb v-else />
                                    <span v-if="isDonation" class="cg-donate-badge mb-2"><cg-bolt-icon /> {{ $t('shop.donation.badge') }}</span>
                                    <h1 class="product-page-title">{{ product.locale_product.title }}</h1>
                                </div>
                                <div class="action-icons">
                                    <share-button
                                        :title="product.locale_product.title"
                                        :text="product.locale_product.short_description"
                                    />
                                    <favoriteProductButton :product_id="product.global_product.id" />
                                </div>
                            </div>

                            <!-- Price block -->
                            <div class="price-block">
                                <template v-if="product_modification_for_cart == 'All'">
                                    <template v-if="product.has_discount">
                                        <span class="price-current">
                                            ₾ {{ product.new_min_price != product.new_max_price ? product.new_min_price + ' – ' + product.new_max_price : product.new_min_price }}
                                        </span>
                                        <span class="price-old">
                                            ₾ {{ product.min_price != product.max_price ? product.min_price + ' – ' + product.max_price : product.min_price }}
                                        </span>
                                        <span class="price-discount-tag">-{{ product.max_discount }}%</span>
                                    </template>
                                    <template v-else>
                                        <span class="price-current">
                                            ₾ {{ product.min_price != product.max_price ? product.min_price + ' – ' + product.max_price : product.max_price }}
                                        </span>
                                    </template>
                                </template>
                                <template v-else>
                                    <template v-if="selectedOptionHasDiscount">
                                        <span class="price-current">₾ {{ actyve_price.new_price }}</span>
                                        <span class="price-old">₾ {{ actyve_price.price }}</span>
                                        <span class="price-save">{{ $t('shop.product_page.you_save', { amount: savedAmount }) }}</span>
                                    </template>
                                    <template v-else>
                                        <span class="price-current">₾ {{ actyve_price.price }}</span>
                                    </template>
                                </template>
                            </div>
                            <!-- big sale behind the discount (docs/FUNCTIONS_DOCS/shop/sale_campaigns.md) -->
                            <router-link
                                v-if="product.sale_campaign"
                                :to="{ name: 'sale_products', params: { locale: $locale_param() }, query: { campaign: product.sale_campaign.id } }"
                                class="cg-pp-sale no-vue-link"
                                :style="product.sale_campaign.color ? { '--sale-c': product.sale_campaign.color } : null"
                            >
                                <i class="fa fa-bolt" aria-hidden="true"></i>
                                <strong>{{ product.sale_campaign.title }}</strong>
                                <span>· {{ $t('shop.sale_banner.until', { date: sale_end_date }) }}</span>
                            </router-link>

                            <!-- donation product: the bolter drilling a new route = what the money does
                                 (public/images/scenes/bolter.svg, components/_donation.scss) -->
                            <section v-if="isDonation" class="cg-donate-panel pd-donate" :aria-label="$t('shop.donation.panel_title')">
                                <div class="pd-donate__scene"><cg-scene name="bolter" wide /></div>
                                <div class="pd-donate__text">
                                    <h2 class="pd-donate__title"><cg-bolt-icon class="cg-donate-ink" /> {{ $t('shop.donation.panel_title') }}</h2>
                                    <p class="mb-2">{{ $t('shop.donation.panel_text') }}</p>
                                    <ul class="pd-donate__list">
                                        <li><i class="fa fa-check" aria-hidden="true"></i> {{ $t('shop.donation.point_bolts') }}</li>
                                        <li><i class="fa fa-check" aria-hidden="true"></i> {{ $t('shop.donation.point_made') }}</li>
                                        <li><i class="fa fa-check" aria-hidden="true"></i> {{ $t('shop.donation.point_details') }}</li>
                                    </ul>
                                </div>
                            </section>

                            <!-- Delivery badge -->
                            <div class="delivery-badge" v-if="isOnlineOrderCartFlow && !isMadeToOrderPending">
                                <i class="fa fa-truck" aria-hidden="true"></i> {{ $t('shop.product.delivery_online_order', { days: deliveryDays(false) }) }}
                            </div>
                            <div class="delivery-badge delivery-badge--warning" v-if="isMadeToOrderPending">
                                <i class="fa fa-clock-o" aria-hidden="true"></i> {{ $t('shop.product.delivery_produced_by_order', { days: deliveryDays(true) }) }}
                            </div>
                            <ul class="trust-row">
                                <li><i class="fa fa-lock" aria-hidden="true"></i> {{ $t('shop.product_page.secure_payment') }}</li>
                                <li v-if="product.global_product.made_in_georgia || product.global_product.mead_in_georgia"><span class="geo-flag" aria-hidden="true"></span> {{ $t('shop.product.made_in_georgia') }}</li>
                                <li v-if="product.reviews && product.reviews.count"><i class="fa fa-star" aria-hidden="true"></i> {{ product.reviews.stars }} · <a href="#reviews" @click.prevent="jump('reviews')">{{ $t('shop.product_page.reviews_n', { n: product.reviews.count }) }}</a></li>
                            </ul>

                            <div class="product-divider"></div>

                            <!-- online_order / donation / outlet controls -->
                            <div v-if="isOnlineOrderCartFlow" ref="buy_box">
                                <div v-if="isOutOfStock" class="alert alert-danger alert-with-icon" role="alert">
                                    <i class="fa fa-times-circle" aria-hidden="true"></i>
                                    {{ $t('shop.product.out_of_stock') }}
                                </div>
                                <BackInStockButton
                                    v-if="isOutOfStock && !isCombinationSelected"
                                    :product_id="product.global_product.id"
                                    :option_id="product_modification_for_cart != 'All' ? product_modification_for_cart : null"
                                />
                                <div v-if="products_quantity >= select_product_max_quantyty && select_product_max_quantyty > 0 && showMaxProductsAlert" class="alert alert-warning alert-dismissible alert-with-icon" role="alert">
                                    <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                                    {{ $t('shop.max products') }}
                                    <button type="button" class="close" @click="hideAlert('maxProducts')" :aria-label="$t('shop.product.close_alert')"><span>&times;</span></button>
                                </div>
                                <div v-if="select_product_max_quantyty > 0 && select_product_max_quantyty <= 5 && product_modification_for_cart != 'All'" class="alert alert-warning alert-with-icon" role="alert">
                                    <i class="fa fa-exclamation-circle" aria-hidden="true"></i>
                                    {{ $t('shop.product.only_left', { quantity: select_product_max_quantyty }) }}
                                </div>
                                <div v-if="cart_error" class="alert alert-danger alert-with-icon" role="alert">
                                    <i class="fa fa-exclamation-circle" aria-hidden="true"></i>
                                    {{ cart_error }}
                                    <a :href="cart_url" class="alert-link ms-1">{{ $t('shop.quick_view.go_to_cart') }}</a>
                                </div>
                                <div v-if="is_adding_in_cart_socsesful && showAddSuccessAlert" class="alert alert-success alert-dismissible alert-with-icon" role="alert">
                                    <i class="fa fa-check-circle" aria-hidden="true"></i>
                                    {{ $t('shop.add successful') }}
                                    <button type="button" class="close" @click="hideAlert('addSuccess')" :aria-label="$t('shop.product.close_alert')"><span>&times;</span></button>
                                </div>

                                <div class="option-row">
                                    <!-- variants as chips: name, price, stock state (still selectable
                                         when out of stock, so "notify me" can be offered) -->
                                    <div class="option-select-wrap">
                                        <label class="option-label">{{ $t('shop.product.select_variant') }}<span v-if="selectedOptionName">: <strong>{{ selectedOptionName }}</strong></span></label>
                                        <!-- category size guide (docs/FUNCTIONS_DOCS/shop/shop_stock_and_orders_tools.md#size-guides) -->
                                        <sizeGuide v-if="product.size_guide" :text="product.size_guide" class="ms-2" />
                                        <div class="variant-chips" role="radiogroup" :aria-label="$t('shop.product.select_variant')">
                                            <button
                                                v-for="option in product.product_option"
                                                :key="option.option.id"
                                                type="button"
                                                role="radio"
                                                class="variant-chip"
                                                :class="{ 'is-active': product_modification_for_cart == option.option.id, 'is-out': option.is_out_of_stock }"
                                                :aria-checked="product_modification_for_cart == option.option.id"
                                                @click="product_modification_for_cart = option.option.id; select_option()"
                                            >
                                                <img loading="lazy" decoding="async" v-if="option.images && option.images.length" :src="publicPath + '/public/images/product_option_img/' + option.images[0].image" alt="" aria-hidden="true">
                                                <span class="variant-chip__text">
                                                    <span class="variant-chip__name">{{ option.option.name }}</span>
                                                    <small>
                                                        ₾ {{ option.option.discount > 0 ? colculate_discount_actyve_price(option.option.price, option.option.discount) : option.option.price }}
                                                        <template v-if="option.is_out_of_stock"> · {{ $t('shop.product_page.sold_out') }}</template>
                                                        <template v-else-if="option.stock_quantity > 0 && option.stock_quantity <= 3"> · {{ $t('shop.product_page.left', { n: option.stock_quantity }) }}</template>
                                                    </small>
                                                </span>
                                            </button>
                                        </div>
                                    </div>

                                    <template v-if="product_modification_for_cart != 'All'">
                                        <div v-if="select_product_max_quantyty > 0" class="quantity-controls">
                                            <button @click="decreaseQuantity" class="quantity-btn" :disabled="products_quantity <= 1" :aria-label="$t('shop.product.decrease_quantity')">−</button>
                                            <input type="number" class="quantity-input" min="1" :max="select_product_max_quantyty" v-model="products_quantity" :aria-label="$t('shop.product.quantity')" />
                                            <button @click="increaseQuantity" class="quantity-btn" :disabled="products_quantity >= select_product_max_quantyty" :aria-label="$t('shop.product.increase_quantity')">+</button>
                                        </div>
                                    </template>
                                </div>

                                <div v-if="product_modification_for_cart != 'All' && select_product_max_quantyty == 0 && !isOutOfStock" class="alert alert-danger alert-with-icon" role="alert">
                                    <i class="fa fa-times-circle" aria-hidden="true"></i>
                                    {{ $t('shop.product.out_of_stock') }}
                                </div>
                                <BackInStockButton
                                    v-if="product_modification_for_cart != 'All' && select_product_max_quantyty == 0 && !isOutOfStock && !isCombinationSelected"
                                    :product_id="product.global_product.id"
                                    :option_id="product_modification_for_cart"
                                />

                                <div v-if="user.length != 0 && product_modification_for_cart != 'All' && select_product_max_quantyty > 0" class="add-to-cart-row">
                                    <button @click="add_to_cart()" class="add-to-cart-btn-full" :class="{ disabled: addingToCart }">
                                        <i v-if="addingToCart" class="fa fa-spinner fa-spin" aria-hidden="true"></i>
                                        <i v-else class="fa fa-cart-plus" aria-hidden="true"></i>
                                        {{ addingToCart ? $t('shop.adding') : $t('shop.add to cart') }}
                                    </button>
                                </div>
                            </div>

                            <!-- custom_production controls -->
                            <div v-if="product.global_product.sale_type == 'custom_production'">
                                <div class="alert alert-success alert-with-icon" role="alert">
                                    <i class="fa fa-info-circle" aria-hidden="true"></i>
                                    <span>{{ $t('shop.product.castom_prodaction') }}</span>
                                </div>

                                <label class="option-label">{{ $t('shop.product.select_variant') }}</label>
                                <div class="custom-option-grid">
                                    <div
                                        v-for="opt in product.product_option"
                                        :key="opt.option.id"
                                        class="custom-option-card"
                                        :class="{ 'custom-option-card--selected': product_modification_for_cart == opt.option.id }"
                                        @click="product_modification_for_cart = opt.option.id; select_option()"
                                    >
                                        <div class="custom-option-card-img">
                                            <img loading="lazy" decoding="async" v-if="opt.images && opt.images.length" :src="publicPath + '/public/images/product_option_img/' + opt.images[0].image" :alt="opt.option.name">
                                            <i v-else class="fa fa-picture-o" aria-hidden="true"></i>
                                        </div>
                                        <div class="custom-option-card-name">{{ opt.option.name }}</div>
                                        <div class="custom-option-card-price">₾ {{ opt.option.price }}</div>
                                    </div>
                                </div>
                                <div v-if="product_modification_for_cart == 'All'" class="text-muted small mb-3">{{ $t('shop.product.select_variant_placeholder') }}</div>

                                <div v-if="product_modification_for_cart != 'All' && user.length != 0 && (user.name == null || user.surname == null || user.country == null || user.city == null || user.phone_number == null || user.email == null)">
                                    <div class="alert alert-warning alert-with-icon cursor-pointer" @click="goTo('/options')" role="alert">
                                        <i class="fa fa-exclamation-triangle" aria-hidden="true"></i>
                                        <div>
                                            <strong>{{ $t('common.warning') }}</strong>
                                            <p class="mb-0">{{ $t('shop.product.enter_full_information') }}</p>
                                        </div>
                                    </div>
                                </div>

                                <ProductProdaction
                                    v-if="product_modification_for_cart != 'All' && user.length != 0 && user.name != null && user.surname != null && user.country != null && user.city != null && user.phone_number != null && user.email != null"
                                    :product_id_prop="product.global_product.id"
                                    :option_id_prop="product_modification_for_cart"
                                    :option_name_prop="selectedCustomOptionName"
                                />
                            </div>

                            <!-- Login prompt -->
                            <div v-if="user.length == 0 && (isOnlineOrderCartFlow || product.global_product.sale_type == 'custom_production')" class="login-prompt" @click="open_login_modal">
                                <i class="fa fa-sign-in" aria-hidden="true"></i>
                                <span v-if="product.global_product.sale_type == 'custom_production'">{{ $t('shop.product.castom_prodaction_login') }}</span>
                                <span v-else>{{ $t('shop.product.online_order_login') }}</span>
                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
        <!-- jump to the parts of the page below -->
        <nav class="container product-jump" v-if="!is_loading" :aria-label="$t('global.on_this_page')">
            <a v-if="product.locale_product && product.locale_product.text" href="#description" @click.prevent="jump('description')">{{ $t('common.description') }}</a>
            <a v-if="product.global_product.material || product.global_product.weight || product.global_product.condition" href="#details" @click.prevent="jump('details')">{{ $t('shop.product_page.details') }}</a>
            <a href="#reviews" @click.prevent="jump('reviews')">{{ $t('shop.product_page.reviews') }}<template v-if="product.reviews && product.reviews.count"> ({{ product.reviews.count }})</template></a>
            <a href="#similar" @click.prevent="jump('similar')">{{ $t('shop.product_page.similar') }}</a>
        </nav>

        <div class="container product-description-section" v-if="product.locale_product && !is_loading">
            <div class="row" v-if="product.locale_product.text">
                <div class="col-md-12">
                    <h2 class="section-title" id="description">{{ $t('common.description') }}</h2>
                    <div class="description-content" v-html="product.locale_product.text"></div>
                </div>
            </div>

            <div class="product-specs" id="details" v-if="product.global_product.material || product.global_product.weight || product.global_product.condition">
                <div class="spec-item" v-if="product.global_product.condition">
                    <span class="spec-label">{{ $t('shop.product.product_desc.condition') }}</span>
                    <span class="spec-value">{{ $t('shop.product.product_desc.condition_' + product.global_product.condition) }}</span>
                </div>
                <div class="spec-item" v-if="product.global_product.material">
                    <span class="spec-label">{{ $t('shop.product.product_desc.material') }}</span>
                    <span class="spec-value">{{ product.global_product.material }}</span>
                </div>
                <div class="spec-item" v-if="product.global_product.weight">
                    <span class="spec-label">{{ $t('shop.product.product_desc.weight') }}</span>
                    <span class="spec-value">{{ product.global_product.weight }}</span>
                </div>
            </div>

            <div class="row" v-if="product.global_product.mead_in_georgia">
                <div class="col-md-12 text-center">
                    <img loading="lazy" decoding="async" class="mead_in_geo_img" :src="this.publicPath + '/public/images/site_img/mead in georgia.png'" :alt="'Mead in Georgia (' + product.locale_product.title + ')'"/>
                </div>
            </div>
        </div>

        <GalleryComponent
            v-if="product.gallery_images && product.gallery_images.length"
            :images_prop="product.gallery_images"
            :folder_path_prop="'/public/images/product_img/'"
        />

        <div class="container reviews-section" id="reviews" v-if="!is_loading">
            <div class="row">
                <feedbackForm
                    :product_id_prop="product.global_product.id"
                    :reviews_count_prop="product.reviews ? product.reviews.count : 0"
                    :reviews_stars_prop="product.reviews ? product.reviews.stars : 0"
                />
            </div>
        </div>

        <div class="container similar-products-section" id="similar" v-if="!is_loading">
            <similarProduct :activ_product_id_prop="product.global_product.id" />
        </div>

        <!-- products this browser looked at before (localStorage) -->
        <div class="container" v-if="!is_loading">
            <recentlyViewed :exclude_id="product.global_product.id" />
        </div>

        <div class="container all-products-section">
            <router-link :to="{name: 'catalog'}" exact class="all-products-link">
                <i class="fa fa-arrow-left" aria-hidden="true"></i>
                {{ $t('shop.all products') }}
            </router-link>
        </div>

        <metaData
            v-if="!is_loading"
            :title="product.locale_product.title"
            :description="product.locale_product.short_description"
            :image="items.length ? items[0].src : '/public/images/meta_img/shop.jpg'"
        />

    </div>
</template>

<script>
import { is_made_to_order } from '../../../../services/shop/saleTypes.js'
import { stock_message } from '../../../../services/shop/cartStock.js'
    import metaData from '../../items/MetaDataComponent'
    import breadcrumb from '../../items/BreadcrumbComponent.vue'
    import { deliveryDays } from '../../../../services/coefficients.js'
    import similarProduct from '../../items/SimilarProductComponent.vue'
    import feedbackForm from '../../items/FeedbacksComponent.vue'
    import ProductProdaction from '../../items/reservation_forms/ProductProdactionFormComponent.vue'
    import GalleryComponent from '../../items/GalleryComponent.vue'
    import ProductImageZoom from '../../items/ProductImageZoomComponent.vue'
    import BackInStockButton from '../../items/BackInStockButtonComponent.vue'
    import favoriteProductButton from '../../items/FavoriteProductButtonComponent.vue'
    import sizeGuide from '../../items/SizeGuideComponent.vue'
    import recentlyViewed from '../../items/RecentlyViewedComponent.vue'
    import { remember_viewed } from '../../../../services/shop/recentlyViewed.js'
    export default {
        components: {
            metaData,
            breadcrumb,
            ProductImageZoom,
            similarProduct,
            sizeGuide,
            recentlyViewed,
            feedbackForm,
            ProductProdaction,
            GalleryComponent,
            BackInStockButton,
            favoriteProductButton,
        },
        data () {
            return {
                // Made-to-order options with no premade warehouse stock are produced
                // on demand rather than pulled from stock, so the quantity selector
                // isn't capped at the (zero) warehouse quantity — this is just a
                // sane upper bound for the input, not a real stock limit.
                MADE_TO_ORDER_MAX_QTY: 99,
                is_adding_in_cart_socsesful: false,
                // Starts true (unlike is_loading in most sibling pages) because
                // get_product() only runs in mounted(), not created() — without
                // this, the very first render happens before that fetch even
                // starts, with product.locale_product still {}. That one frame
                // was enough for the <metaData> title below to be tracked as
                // "undefined - shop.climbing.ge" in Analytics.
                is_loading: true,
                addingToCart: false,
                showMaxProductsAlert: true,
                showAddSuccessAlert: true,
                show_buy_bar: false,
                buy_box_observer: null,

                select_product_max_quantyty: 0,
                product_modification_for_cart: 'All',
                products_quantity: 1,
                add_to_cart_message: '',
                cart_error: '',
                items: [],
                actyve_price: {
                    price: '',
                    new_price: ''
                },
                prices: [],

                user: [],

                product: {
                    global_product: {},
                    locale_product: {},
                    max_price: 0,
                    min_price: 0,
                    product_option: []
                },

                // products: [],

                publicPath: window.location.protocol + '//' + window.location.hostname
            }
        },
        watch: {
            '$route' (to, from) {
                this.clear_product_data()
                this.get_product()
                this.get_user_info()
                window.scrollTo(0,0)
            },
            products_quantity(val) {
                if (this.select_product_max_quantyty > 0 && val > this.select_product_max_quantyty) {
                    this.products_quantity = this.select_product_max_quantyty;
                }
                if (val < 1) {
                    this.products_quantity = 1;
                }
            }
        },
        mounted() {
            this.get_product()
            this.get_user_info()
            this.off_logged_in = this.$bus.$on('logged-in', () => this.get_user_info())
        },
        computed: {
            selectedOptionName() {
                const o = (this.product.product_option || []).find(x => x.option && x.option.id == this.product_modification_for_cart)
                return o ? o.option.name : ''
            },
            cart_url() {
                return (process.env.MIX_APP_SSH || '') + (process.env.MIX_USER_PAGE_URL || '') + '/cart'
            },
            sale_end_date() {
                const c = this.product && this.product.sale_campaign;
                return c && c.end_at ? new Date(c.end_at).toLocaleDateString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { day: 'numeric', month: 'long' }) : '';
            },
            savedAmount() {
                const v = Number(this.actyve_price.price) - Number(this.actyve_price.new_price)
                return v > 0 ? (Math.round(v * 100) / 100) : 0
            },
            // Donation and outlet products are sold the same way as regular
            // online-order products (same 2-4 day delivery, same cart flow)
            // — they only differ in what shelf they're listed on. Made-to-order
            // products use this same cart flow too: when the general warehouse
            // holds stock they behave exactly like online_order, and when it
            // doesn't they're still purchasable (produced on demand) instead of
            // being blocked as out of stock.
            // option combinations have ids like "c12" (ProductService::COMBINATION_PREFIX);
            // back-in-stock alerts exist only for single options
            isCombinationSelected() {
                return /^c\d+$/.test(String(this.product_modification_for_cart))
            },
            isDonation() {
                return this.product.global_product.sale_type === 'donation'
            },
            isOnlineOrderCartFlow() {
                return ['online_order', 'donation', 'outlet', 'produced_by_order'].includes(this.product.global_product.sale_type);
            },
            // True once we know a made-to-order product actually has to be
            // produced (no premade stock for the relevant option) — used to
            // pick between the "2-4 days" and "made to order, 5-9 days"
            // delivery badges, since a made-to-order item WITH warehouse
            // stock ships immediately just like a normal online_order item.
            isMadeToOrderPending() {
                if (!is_made_to_order(this.product.global_product.sale_type)) {
                    return false;
                }
                if (this.product_modification_for_cart !== 'All' && this.product.product_option) {
                    const selectedOption = this.product.product_option.find(
                        option => option.option && option.option.id == this.product_modification_for_cart
                    );
                    return !selectedOption || (selectedOption.stock_quantity || 0) <= 0;
                }
                // No variant picked yet — pending unless at least one option already has stock.
                return !this.product.product_option || !this.product.product_option.some(
                    option => (option.stock_quantity || 0) > 0
                );
            },
            isOutOfStock() {
                // If product data is not loaded yet, return false
                if (!this.product || !this.product.global_product) {
                    return false;
                }
                
                // Use out_of_stock from backend for global product status
                // This is true only when ALL options are out of stock
                if (this.product.out_of_stock === true) {
                    return true;
                }
                
                // If a specific option is selected, check if that option is out of stock
                if (this.product_modification_for_cart != 'All' && this.product.product_option) {
                    const selectedOption = this.product.product_option.find(
                        option => option.option && option.option.id == this.product_modification_for_cart
                    );
                    if (selectedOption && selectedOption.is_out_of_stock === true) {
                        return true;
                    }
                }
                
                return false;
            },
            selectedOptionHasDiscount() {
                if (this.product_modification_for_cart == 'All') {
                    return this.product.has_discount;
                }
                const selectedOption = this.product.product_option.find(
                    option => option.option.id == this.product_modification_for_cart
                );
                return selectedOption && selectedOption.option.discount > 0;
            },
            selectedCustomOptionName() {
                if (this.product_modification_for_cart == 'All' || !this.product.product_option) {
                    return '';
                }
                const selectedOption = this.product.product_option.find(
                    option => option.option && option.option.id == this.product_modification_for_cart
                );
                return selectedOption ? selectedOption.option.name : '';
            },
        },
        beforeUnmount() {
            if (this.buy_box_observer) this.buy_box_observer.disconnect()
            if (this.off_logged_in) this.off_logged_in()
        },
        methods: {
            // sticky mobile buy bar shows once the buy box has scrolled above the viewport
            watch_buy_box() {
                if (this.buy_box_observer) this.buy_box_observer.disconnect()
                const box = this.$refs.buy_box
                if (!box || !('IntersectionObserver' in window)) return
                this.buy_box_observer = new IntersectionObserver(([entry]) => {
                    this.show_buy_bar = !entry.isIntersecting && entry.boundingClientRect.top < 0
                })
                this.buy_box_observer.observe(box)
            },
            jump(id) {
                const el = document.getElementById(id)
                if (el) window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY - 90, behavior: window.cgReducedMotion() ? 'auto' : 'smooth' })
            },
            scroll_to_buy_box() {
                const box = this.$refs.buy_box
                if (!box) return
                const reduce = window.cgReducedMotion()
                window.scrollTo({ top: box.getBoundingClientRect().top + window.scrollY - 90, behavior: reduce ? 'auto' : 'smooth' })
            },
            deliveryDays,
            get_user_info() {
                axios
                .get('auth_user')
                .then(response => {
                    this.user = []
                    this.user = response.data
                })
                .catch(() => {})
            },
            goTo(page = '/'){
                window.open(process.env.MIX_APP_SSH + 'user.' + process.env.MIX_SITE_URL + page) ;
            },
            clear_product_data(){
                this.select_product_max_quantyty = 0,
                this.product_modification_for_cart = 'All',
                this.products_quantity = 1,
                this.add_to_cart_message = '',
                this.items = [],
                this.actyve_price = {
                    price: '',
                    new_price: ''
                },
                this.prices = [],

                this.product = {
                    global_product: {},
                    locale_product: {},
                    max_price: 0,
                    min_price: 0,
                    product_option: []
                }

                // this.products = []
            },
            get_product(){
                this.clear_product_data()
                this.is_loading = true
                axios
                .get('/get_product/get_local_product_in_page/'+localStorage.getItem('lang')+'/'+this.$route.params.url_title)
                .then(response => {
                    this.product = response.data
                    if (this.product.global_product && this.product.global_product.id) remember_viewed(this.product.global_product.id)

                    this.get_product_options_images()

                    // ?option=<id> (quick view "open this variant") → preselect it
                    const wanted = this.$route.query.option
                    if (wanted && (this.product.product_option || []).some(o => String(o.option.id) === String(wanted))) {
                        const hit = this.product.product_option.find(o => String(o.option.id) === String(wanted))
                        this.product_modification_for_cart = hit.option.id
                        this.select_option()
                    }

                    if (this.$gtag) {
                        this.$gtag.event('view_item', {
                            currency: 'GEL',
                            value: this.product.min_price,
                            items: [{
                                item_id: String(this.product.global_product.id),
                                item_name: this.product.locale_product.title,
                                price: this.product.min_price,
                            }],
                        })
                    }
                })
                .catch(error =>{
                })
                .finally( () => {
                    this.is_loading = false
                    this.$nextTick(this.watch_buy_box)
                })
            },

            get_product_options_images(){
                // Option images only — gallery images shown separately below
                this.product.product_option.forEach(option => {
                    this.prices.push(option.option.price)
                    option.images.forEach(image => {
                        this.items.push({
                            src: this.publicPath + '/public/images/product_option_img/' + image.image,
                            thumbnail: this.publicPath + '/public/images/product_option_img/' + image.image,
                            caption: option.option.title,
                            id: option.option.id
                        })
                    })
                })
            },

            select_option(){
                this.cart_error = ''
                this.items = []
                this.is_adding_in_cart_socsesful = false
                this.select_product_max_quantyty = 0
                if (this.product_modification_for_cart == "All") {
                    this.get_product_options_images()
                }
                else if (this.product && this.product.product_option) {
                    this.product.product_option.forEach(option => {
                        if (option.option && this.product_modification_for_cart == option.option.id) {
                            // Made-to-order + no warehouse stock: it's produced on demand,
                            // so don't cap the selector at 0 (which would block purchase).
                            this.select_product_max_quantyty = this.isMadeToOrderPending
                                ? this.MADE_TO_ORDER_MAX_QTY
                                : (option.stock_quantity || 0)
                            this.actyve_price.price = option.option.price
                            if (option.option.discount > 0) {
                                this.actyve_price.new_price = this.colculate_discount_actyve_price(option.option.price, option.option.discount)
                            } else {
                                this.actyve_price.new_price = option.option.price
                            }
                            option.images.forEach(image => {
                                this.items.push({
                                    src: this.publicPath + '/public/images/product_option_img/' + image.image,
                                    thumbnail: this.publicPath + '/public/images/product_option_img/' + image.image,
                                    caption: option.option.title,
                                    id: option.option.id
                                })
                            })
                        }
                    })
                }
            },

            colculate_discount_actyve_price(price, discount){
                let price_x_sale = discount * price;
                let var_1 = price_x_sale / 100;
                let result = price - var_1;
                return result
            },

            add_to_cart(){
                if(this.product_modification_for_cart == "All"){
                    alert(this.$t('global.ui.select_option'))
                }
                else{
                    const qty = Math.min(this.products_quantity, this.select_product_max_quantyty)
                    if (qty < 1) return
                    this.products_quantity = qty
                    this.is_adding_in_cart_socsesful = false
                    this.addingToCart = true
                    this.showAddSuccessAlert = true
                    this.showMaxProductsAlert = true
                    this.cart_error = ''
                    axios
                    .put('/cart/'+this.product_modification_for_cart, {
                        modification_id: this.product_modification_for_cart,
                        quantity: qty
                    }, { _silent: true })   // our own message below instead of the generic "Error 400" toast
                    .then(response => {
                        this.add_to_cart_message = response
                        this.is_adding_in_cart_socsesful = true
                        this.$bus.$emit('cart-updated')

                        if (this.$gtag) {
                            this.$gtag.event('add_to_cart', {
                                currency: 'GEL',
                                value: this.actyve_price.new_price * qty,
                                items: [{
                                    item_id: String(this.product.global_product.id),
                                    item_name: this.product.locale_product.title,
                                    item_variant: String(this.product_modification_for_cart),
                                    price: this.actyve_price.new_price,
                                    quantity: qty,
                                }],
                            })
                        }
                    })
                    .catch(error =>{
                        const d = error.response && error.response.data
                        if (d && d.available !== undefined) {
                            // can_add = how many MORE fit next to what's already in the cart
                            const can_add = d.can_add !== undefined ? d.can_add : d.available
                            this.select_product_max_quantyty = can_add
                            this.products_quantity = Math.max(1, Math.min(this.products_quantity, can_add))
                            this.cart_error = stock_message(this.$t, d)
                        } else if (error.response && error.response.status === 401) {
                            this.cart_error = this.$t('shop.cart_stock.login')
                        } else {
                            this.cart_error = (d && d.error) || this.$t('shop.quick_view.cart_error')
                        }
                        this.add_to_cart_message = this.cart_error
                    })
                    .finally(() => {
                        this.addingToCart = false
                    })
                }
            },

            increaseQuantity() {
                if (this.products_quantity < this.select_product_max_quantyty) {
                    this.products_quantity++;
                }
            },
            decreaseQuantity() {
                if (this.products_quantity > 1) {
                    this.products_quantity--;
                }
            },
            hideAlert(type) {
                if (type === 'maxProducts') {
                    this.showMaxProductsAlert = false;
                } else if (type === 'addSuccess') {
                    this.showAddSuccessAlert = false;
                }
            },
            open_login_modal() {
                const callback = this.isOnlineOrderCartFlow && this.product_modification_for_cart !== 'All'
                    ? () => this.add_to_cart()
                    : null
                this.$bus.$emit('open-login-modal', callback)
            },
        }
    }
</script>

<style>
    /* ── Info panel ── */
    .product-info-panel { padding: 0 0 0 20px; }

    .product-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: 12px;
    }
    .product-title-section { flex: 1; }

    /* category › subcategory breadcrumb above the title */
    .pd-category .breadcrumb { margin-bottom: 4px; font-size: .9rem; flex-wrap: wrap; }
    .pd-category .breadcrumb-item a { color: var(--cg-accent); font-weight: 600; text-decoration: none; }
    .pd-category .breadcrumb-item a:hover { text-decoration: underline; }

    .product-page-title {
        font-size: 1.75em;
        font-weight: 700;
        margin: 6px 0 0;
        line-height: 1.25;
        color: var(--cg-ink-2);
    }

    .action-icons { display: flex; gap: 6px; flex-shrink: 0; }

    .icon-btn {
        border: none;
        background: none;
        font-size: 1.4em;
        cursor: pointer;
        padding: 8px;
        border-radius: 50%;
        color: var(--cg-stone);
        transition: background-color 0.2s, color 0.2s;
    }
    .icon-btn:hover { background-color: var(--cg-chalk); color: var(--cg-ink-2); }
    .favorite-btn:hover { color: #f54d5c; }

    /* ── Price block ── */
    .price-block {
        display: flex;
        align-items: baseline;
        gap: 10px;
        flex-wrap: wrap;
        margin: 8px 0 12px;
    }
    .price-current {
        font-family: var(--cg-font-display);
        font-size: 2.4em;
        font-weight: 700;
        line-height: 1;
        color: var(--cg-ink);
    }
    .price-old {
        font-size: 1.1em;
        color: var(--cg-muted);
        text-decoration: line-through;
    }
    .price-discount-tag {
        background: #f54d5c;
        color: #fff;
        font-size: 0.85em;
        font-weight: 700;
        padding: 3px 9px;
        border-radius: 12px;
    }

    /* ── Delivery badge ── */
    .delivery-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.85em;
        color: #0c7cd5;
        background: #e8f4fd;
        border-radius: 6px;
        padding: 5px 11px;
        margin-bottom: 14px;
        font-weight: 500;
    }
    .delivery-badge--warning { color: #856404; background: #fff3cd; }

    /* ── Divider ── */
    .product-divider {
        border: none;
        border-top: 1px solid #ebebeb;
        margin: 14px 0;
    }

    /* ── Option select ── */
    .option-label {
        font-size: 0.85em;
        font-weight: 600;
        color: var(--cg-stone);
        text-transform: uppercase;
        letter-spacing: 0.04em;
        margin-bottom: 5px;
        display: block;
    }
    .option-select { border-radius: 6px; }

    .option-row {
        display: flex;
        align-items: flex-end;
        gap: 12px;
        flex-wrap: wrap;
        margin-bottom: 14px;
    }
    .option-select-wrap { flex: 1; min-width: 160px; }

    /* ── Quantity controls ── */
    .quantity-controls {
        display: flex;
        align-items: center;
        gap: 4px;
        flex-shrink: 0;
    }
    .quantity-btn {
        width: 38px;
        height: 38px;
        border: 1px solid #d0d0d0;
        background: var(--cg-chalk);
        font-size: 1.2em;
        cursor: pointer;
        border-radius: 6px;
        transition: background-color 0.2s;
        display: flex;
        align-items: center;
        justify-content: center;
    }
    .quantity-btn:hover:not(:disabled) { background-color: #e2e2e2; }
    .quantity-btn:disabled { opacity: 0.4; cursor: not-allowed; }
    .quantity-input {
        text-align: center;
        width: 54px;
        height: 38px;
        border: 1px solid #d0d0d0;
        border-radius: 6px;
        font-size: 1em;
    }

    /* ── Add to cart ── */
    .add-to-cart-row { margin-top: 6px; }
    .add-to-cart-btn-full {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: var(--cg-accent);
        color: #fff;
        border: none;
        border-radius: 8px;
        padding: 11px 26px;
        font-size: 1em;
        font-weight: 600;
        cursor: pointer;
        transition: background 0.2s, transform 0.15s;
        width: 100%;
        justify-content: center;
    }
    .add-to-cart-btn-full:hover:not(.disabled) { background: #1fa36b; transform: translateY(-1px); }
    .add-to-cart-btn-full.disabled { opacity: 0.6; pointer-events: none; }

    /* ── Login prompt ── */
    .login-prompt {
        display: flex;
        align-items: center;
        gap: 10px;
        background: #f0f7ff;
        border: 1px solid #b8d9f8;
        color: #0c6fb5;
        border-radius: 8px;
        padding: 12px 16px;
        cursor: pointer;
        font-weight: 500;
        margin-top: 10px;
        transition: background 0.2s;
    }
    .login-prompt:hover { background: #daeeff; }

    /* ── Alerts ── */
    .alert-with-icon {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 12px 15px;
        border-radius: 6px;
        margin-bottom: 12px;
    }
    .alert-with-icon i { font-size: 1.1em; flex-shrink: 0; }
    .cursor-pointer { cursor: pointer; }

    /* ── Section divider ── */
    .section-divider {
        border: none;
        border-top: 1px solid #ebebeb;
        margin: 10px 0 0;
    }

    /* ── Description section ── */
    .section-title {
        font-size: 1.4em;
        font-weight: 700;
        margin-bottom: 16px;
        color: var(--cg-ink-2);
        padding-bottom: 8px;
        border-bottom: 2px solid var(--cg-accent);
        display: inline-block;
    }
    .description-content {
        line-height: 1.7;
        font-size: 1.05em;
        color: #444;
        margin-bottom: 20px;
    }

    /* ── Specs ── */
    .product-specs {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        margin: 16px 0 20px;
    }
    .spec-item {
        background: #f7f7f7;
        border-radius: 6px;
        padding: 8px 14px;
        display: flex;
        flex-direction: column;
        gap: 2px;
        min-width: 120px;
    }
    .spec-label {
        font-size: 0.75em;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--cg-muted);
        font-weight: 600;
    }
    .spec-value { font-size: 0.95em; color: var(--cg-ink-2); font-weight: 500; }

    .mead_in_geo_img { width: 18%; height: auto; margin: 10px auto; display: block; }

    /* ── Custom production option picker ── */
    .custom-option-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
        gap: 10px;
        margin-bottom: 6px;
    }
    .custom-option-card {
        border: 2px solid #e5e5e5;
        border-radius: 8px;
        padding: 10px;
        cursor: pointer;
        text-align: center;
        background: #fff;
        transition: border-color 0.15s, box-shadow 0.15s;
    }
    .custom-option-card:hover { border-color: #bbb; }
    .custom-option-card--selected {
        border-color: #28a745;
        box-shadow: 0 0 0 1px #28a745;
    }
    .custom-option-card-img {
        width: 100%;
        aspect-ratio: 16 / 9;
        display: flex;
        align-items: center;
        justify-content: center;
        background: #f7f7f7;
        border-radius: 6px;
        overflow: hidden;
        margin-bottom: 8px;
        font-size: 1.8em;
        color: #ccc;
    }
    .custom-option-card-img img { width: 100%; height: 100%; object-fit: cover; }
    .custom-option-card-name {
        font-size: 0.9em;
        font-weight: 600;
        color: var(--cg-ink-2);
        margin-bottom: 2px;
        word-break: break-word;
    }
    .custom-option-card-price { font-size: 0.85em; color: var(--cg-stone); }

    /* ── All products link ── */
    .all-products-section { padding: 30px 0; }
    .all-products-link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 20px;
        background: var(--cg-chalk);
        border: 1px solid var(--cg-line);
        border-radius: 6px;
        text-decoration: none;
        color: #444;
        font-weight: 600;
        font-size: 0.95em;
        transition: background 0.2s, color 0.2s;
    }
    .all-products-link:hover { background: #e8e8e8; color: var(--cg-ink-2); text-decoration: none; }

    .disabled { pointer-events: none; opacity: 0.6; }

    /* ── Desktop ── */
    @media (min-width: 769px) {
        .product-detail .container { padding: 24px; }
        .product-description-section,
        .reviews-section,
        .similar-products-section,
        .all-products-section { padding: 40px 0; }
    }

    /* ── Mobile ── */
    @media (max-width: 768px) {
        .product-detail .cols { flex-direction: column; }
        .product-info-panel { padding: 16px 0 0; }

        .product-header { flex-direction: column; }
        .action-icons { margin-top: 10px; }
        .product-page-title { font-size: 1.4em; }
        .price-current { font-size: 1.5em; }

        .option-row { flex-direction: column; align-items: stretch; }
        .quantity-controls { justify-content: flex-start; }

        .add-to-cart-btn-full { padding: 13px; font-size: 1em; }

        .alert-with-icon { font-size: 14px; padding: 10px; }
        .section-title { font-size: 1.2em; }
        .description-content { font-size: 1em; }
        .mead_in_geo_img { width: 45%; }

        .product-description-section,
        .reviews-section,
        .similar-products-section { padding: 20px 0; }

        .quantity-input { font-size: 16px; }
        .quantity-btn { min-width: 42px; min-height: 42px; }
    }
</style>

<style scoped>
    .cg-buybar {
        position: fixed; left: 0; right: 0; bottom: 0; z-index: 1031;
        display: flex; align-items: center; gap: .75rem;
        padding: .65rem 16px calc(.65rem + env(safe-area-inset-bottom, 0px));
        background: #fff; border-top: 1px solid var(--cg-line); box-shadow: 0 -6px 20px rgba(0, 0, 0, .12);
    }
    .cg-buybar__info { display: flex; flex-direction: column; min-width: 0; flex: 1; line-height: 1.2; }
    .cg-buybar__info strong { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; font-size: .88rem; }
    .cg-buybar__price { font-family: var(--cg-font-display); font-size: 1.25rem; font-weight: 700; color: var(--cg-accent-dark); }
    .cg-buybar .btn { flex: 0 0 auto; white-space: nowrap; }
    .cg-buybar-enter-active, .cg-buybar-leave-active { transition: transform .25s var(--cg-ease, ease); }
    .cg-buybar-enter-from, .cg-buybar-leave-to { transform: translateY(110%); }
    @media (prefers-reduced-motion: reduce) { .cg-buybar-enter-active, .cg-buybar-leave-active { transition: none; } }
</style>

<style scoped>
    /* chips get the whole row, the quantity goes underneath */
    .option-row { flex-wrap: wrap; }
    .option-row .option-select-wrap { flex: 1 1 100%; }
    .variant-chips { display: flex; flex-wrap: wrap; gap: .5rem; }
    .variant-chip { display: inline-flex; align-items: center; gap: .55rem; min-width: 7.5rem; padding: .4rem .7rem .4rem .45rem; border: 2px solid var(--cg-line); border-radius: var(--cg-r); background: #fff; text-align: left; transition: border-color .15s, background .15s; }
    .variant-chip img { width: 2.4rem; height: 2.4rem; object-fit: cover; border-radius: .35rem; background: var(--cg-chalk); }
    .variant-chip__text { display: flex; flex-direction: column; line-height: 1.2; min-width: 0; }
    .variant-chip__name { font-weight: 800; color: var(--cg-ink); overflow-wrap: anywhere; }
    .variant-chip small { color: var(--cg-stone); font-weight: 700; }
    .variant-chip:hover { border-color: rgba(var(--cg-accent-rgb), .5); }
    .variant-chip.is-active { border-color: var(--cg-accent); background: var(--cg-accent-soft); }
    .variant-chip.is-out { opacity: .6; }
    .variant-chip.is-out .variant-chip__name { text-decoration: line-through; }
    .variant-chip:focus-visible { outline: 3px solid rgba(var(--cg-accent-rgb), .4); outline-offset: 2px; }
    .cg-pp-sale {
        display: inline-flex; align-items: center; gap: .4rem; margin: .1rem 0 .6rem;
        padding: .3rem .8rem; border-radius: 2rem; font-size: .88rem; text-decoration: none;
        background: var(--sale-c, var(--cg-accent)); color: #fff;
    }
    .cg-pp-sale:hover { color: #fff; filter: brightness(1.05); }
    .price-save { padding: .15rem .6rem; border-radius: 2rem; background: #e3f6ec; color: #13865d; font-weight: 800; font-size: .85rem; }
    .trust-row { display: flex; flex-wrap: wrap; gap: .4rem 1rem; margin: .75rem 0 0; padding: 0; list-style: none; color: var(--cg-stone); font-size: .85rem; font-weight: 700; }
    .trust-row li { display: inline-flex; align-items: center; gap: .35rem; }
    .trust-row .fa-lock { color: #13865d; }
    .trust-row .fa-star { color: #e0a800; }
    .geo-flag { display: inline-block; width: 1.05rem; height: .72rem; border: 1px solid var(--cg-line); background: linear-gradient(#e0262b, #e0262b) center / 100% 2px no-repeat, linear-gradient(#e0262b, #e0262b) center / 2px 100% no-repeat, #fff; }
    .product-jump { position: sticky; top: var(--cg-nav-h, 64px); z-index: 20; display: flex; gap: .25rem; margin-top: 1.5rem; padding: .35rem; overflow-x: auto; border-radius: 2rem; background: rgba(255, 255, 255, .94); border: 1px solid var(--cg-line); box-shadow: var(--cg-shadow-sm); scrollbar-width: none; }
    .product-jump a { flex: 0 0 auto; padding: .4rem .9rem; border-radius: 2rem; color: var(--cg-ink-2); font-weight: 800; font-size: .88rem; text-decoration: none; }
    .product-jump a:hover { background: var(--cg-accent-soft); color: var(--cg-accent-dark); }
    @media (prefers-reduced-motion: reduce) { .variant-chip { transition: none; } }
</style>

<style scoped>
/* donation panel (colours: components/_donation.scss) */
.pd-donate {
    display: flex;
    align-items: center;
    gap: 1rem;
    padding: .9rem 1rem;
    margin: 1rem 0;
}
.pd-donate__scene { flex: 0 0 42%; max-width: 220px; }
.pd-donate__scene :deep(.cg-scene-img) { margin: 0; max-width: 100%; filter: none; border-radius: var(--cg-r-sm); }
.pd-donate__title {
    font-size: 1.05rem;
    font-weight: 700;
    margin: 0 0 .35rem;
    display: flex;
    align-items: center;
    gap: .4rem;
}
.pd-donate__list { list-style: none; padding: 0; margin: 0; font-size: .9rem; }
.pd-donate__list li { display: flex; gap: .45rem; align-items: baseline; }
.pd-donate__list .fa { color: var(--cg-donate-dark); }
@media (max-width: 575.98px) {
    .pd-donate { flex-direction: column; align-items: stretch; }
    .pd-donate__scene { max-width: none; }
}
</style>
