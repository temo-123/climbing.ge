<template>
  <StackModal
    v-model="is_show_modal"
    :title="modalTitle"
    size="xl"
    :modal-class="{ 'quick-view-modal': true }"
    :saveButton="{ visible: false }"
    :cancelButton="{ visible: true, title: $t('common.close'), btnClass: { 'btn btn-secondary': true } }"
    @close="close_modal"
  >
    <div v-if="loading" class="qv-state">
      <div class="qv-spinner" aria-hidden="true"></div>
      <p>{{ $t('common.loading') }}</p>
    </div>
    <div v-else-if="error" class="qv-state">
      <p class="text-danger">{{ $t('common.error_loading_product') }}</p>
      <button class="btn btn-primary" @click="retry_load">{{ $t('common.retry') }}</button>
    </div>

    <div v-else class="qv">
      <!-- gallery -->
      <div class="qv__media">
        <div class="qv__stage cg-wm">
          <div class="qv__badges">
            <span v-if="shown_discount > 0" class="qv__badge is-sale">−{{ shown_discount }}%</span>
            <span v-if="g.sale_type === 'outlet'" class="qv__badge is-outlet">{{ $t('shop.product_card.outlet') }}</span>
            <span v-if="p.out_of_stock" class="qv__badge is-out">{{ $t('shop.quick_view.out_of_stock') }}</span>
          </div>
          <button v-if="images.length > 1" type="button" class="qv__nav is-prev" :aria-label="$t('shop.product.previous_image_aria')" @click="step(-1)">‹</button>
          <site-img
            :key="currentImage"
            :src="currentImage ? '/public/images/product_option_img/' + currentImage : '/public/images/site_img/shop_demo.jpg'"
            :alt="title"
            class="qv__img"
          />
          <button v-if="images.length > 1" type="button" class="qv__nav is-next" :aria-label="$t('shop.product.next_image_aria')" @click="step(1)">›</button>
        </div>
        <div v-if="images.length > 1" class="qv__thumbs">
          <button
            v-for="(img, i) in images.slice(0, 8)" :key="img + i" type="button"
            class="qv__thumb" :class="{ 'is-on': i === image_index }"
            :aria-label="$t('shop.product.go_to_image_aria', { n: i + 1 })"
            @click="image_index = i"
          >
            <img :src="'/public/images/product_option_img/' + img" alt="" loading="lazy">
          </button>
        </div>
      </div>

      <!-- info -->
      <div class="qv__info">
        <div class="qv__crumbs" v-if="p.category && (p.category.category || p.category.subcategory)">
          <span v-if="p.category.category">{{ p.category.category.name }}</span>
          <span v-if="p.category.subcategory"> › {{ p.category.subcategory.name }}</span>
        </div>
        <h2 class="qv__title">{{ title }}</h2>
        <div class="qv__meta">
          <span v-if="p.brand" class="qv__brand"><i class="fa fa-certificate" aria-hidden="true"></i> {{ p.brand }}</span>
          <span v-if="p.reviews && p.reviews.count" class="qv__stars" :aria-label="p.reviews.stars.toFixed(1) + ' / 5'">
            <i v-for="n in 5" :key="n" class="fa" :class="n <= Math.round(p.reviews.stars) ? 'fa-star' : 'fa-star-o'" aria-hidden="true"></i>
            <small>{{ $t('shop.product_page.reviews_n', { n: p.reviews.count }) }}</small>
          </span>
        </div>

        <!-- price -->
        <div class="qv__price">
          <template v-if="selected">
            <span class="qv__now">{{ fmt(sale_price(selected.option)) }} ₾</span>
            <span v-if="selected.option.discount > 0" class="qv__old">{{ fmt(selected.option.price) }} ₾</span>
            <span v-if="selected.option.discount > 0" class="qv__save">{{ $t('shop.product_page.you_save', { amount: fmt(selected.option.price - sale_price(selected.option)) }) }}</span>
          </template>
          <template v-else-if="p.has_discount">
            <span class="qv__now">{{ range(p.new_min_price, p.new_max_price) }} ₾</span>
            <span class="qv__old">{{ range(p.min_price, p.max_price) }} ₾</span>
          </template>
          <span v-else class="qv__now">{{ range(p.min_price, p.max_price) }} ₾</span>
        </div>

        <!-- big sale strip -->
        <div v-if="campaign" class="qv__sale" :style="campaign.color ? { '--sale-c': campaign.color } : null">
          <i class="fa fa-bolt" aria-hidden="true"></i>
          <strong>{{ campaign.title }}</strong>
          <span v-if="campaign_left">· {{ $t('shop.quick_view.sale_ends_in', { time: campaign_left }) }}</span>
        </div>

        <!-- variants -->
        <div v-if="variants.length" class="qv__variants">
          <div class="qv__label">
            {{ $t('shop.quick_view.variants') }}
            <small v-if="!selected" class="text-muted">· {{ $t('shop.quick_view.pick_variant') }}</small>
          </div>
          <div class="qv__chips" role="radiogroup" :aria-label="$t('shop.quick_view.variants')">
            <button
              v-for="v in variants" :key="v.option.id" type="button" role="radio"
              class="qv__chip" :class="{ 'is-on': selected_id === v.option.id, 'is-out': v.is_out_of_stock }"
              :aria-checked="selected_id === v.option.id"
              @click="select(v)"
            >
              <span class="qv__chip-name">{{ v.option.name || ('#' + v.option.id) }}</span>
              <span class="qv__chip-price">
                {{ fmt(sale_price(v.option)) }} ₾
                <s v-if="v.option.discount > 0">{{ fmt(v.option.price) }}</s>
              </span>
              <span v-if="v.is_out_of_stock" class="qv__chip-stock is-out">{{ $t('shop.product_page.sold_out') }}</span>
              <span v-else-if="v.stock_quantity > 0 && v.stock_quantity <= 3" class="qv__chip-stock">{{ $t('shop.product_page.left', { n: v.stock_quantity }) }}</span>
            </button>
          </div>
        </div>

        <!-- facts -->
        <ul class="qv__facts">
          <li v-if="g.made_in_georgia"><span class="qv__flag" aria-hidden="true"></span> {{ $t('shop.product.made_in_georgia') }}</li>
          <li v-if="g.condition && g.condition !== 'new'"><i class="fa fa-recycle" aria-hidden="true"></i> {{ $t('shop.product.product_desc.condition') }}: {{ $t('shop.product.product_desc.condition_' + g.condition) }}</li>
          <li v-if="!p.out_of_stock"><i class="fa fa-truck" aria-hidden="true"></i> {{ delivery_text }}</li>
          <li><i class="fa fa-lock" aria-hidden="true"></i> {{ $t('shop.product_page.secure_payment') }}</li>
          <li v-if="total_stock > 0 && total_stock <= 5"><i class="fa fa-fire" aria-hidden="true"></i> {{ $t('shop.product_page.left', { n: total_stock }) }}</li>
        </ul>

        <!-- short description -->
        <p v-if="short_text" class="qv__text">{{ short_text }}</p>

        <!-- add to cart (same API as the product page: PUT /cart/{option id | c<id>}) -->
        <div v-if="can_use_cart" class="qv__buy">
          <template v-if="added">
            <div class="qv__added" role="status">
              <i class="fa fa-check-circle" aria-hidden="true"></i> {{ $t('shop.quick_view.added', { n: added }) }}
            </div>
            <div class="qv__actions">
              <a :href="cart_url" class="btn btn-primary qv__open">
                <i class="fa fa-shopping-cart" aria-hidden="true"></i> {{ $t('shop.quick_view.go_to_cart') }}
              </a>
              <button type="button" class="btn btn-outline-secondary qv__open" @click="close_modal">{{ $t('shop.quick_view.continue') }}</button>
            </div>
          </template>
          <template v-else>
            <div v-if="selected && max_qty > 0" class="qv__qty">
              <span class="qv__label mb-0">{{ $t('shop.quick_view.quantity') }}</span>
              <div class="qv__stepper">
                <button type="button" :aria-label="$t('shop.quick_view.less')" :disabled="qty <= 1" @click="qty--">−</button>
                <input v-model.number="qty" type="number" min="1" :max="max_qty" :aria-label="$t('shop.quick_view.quantity')" @change="clamp_qty">
                <button type="button" :aria-label="$t('shop.quick_view.more')" :disabled="qty >= max_qty" @click="qty++">+</button>
              </div>
              <small v-if="made_to_order_pending" class="text-info"><i class="fa fa-wrench" aria-hidden="true"></i> {{ $t('shop.quick_view.made_to_order') }}</small>
            </div>
            <button
              type="button" class="btn btn-hold qv__cart"
              :disabled="adding || !selected || max_qty < 1"
              @click="add_to_cart"
            >
              <i class="fa" :class="adding ? 'fa-spinner fa-spin' : 'fa-cart-plus'" aria-hidden="true"></i>
              <template v-if="!selected">{{ $t('shop.quick_view.pick_first') }}</template>
              <template v-else-if="max_qty < 1 && can_add === 0">{{ $t('shop.cart_stock.all_in_cart_short') }}</template>
              <template v-else-if="max_qty < 1">{{ $t('shop.product_page.sold_out') }}</template>
              <template v-else-if="adding">{{ $t('shop.adding') }}</template>
              <template v-else>{{ $t('shop.add to cart') }} · {{ fmt(sale_price(selected.option) * qty) }} ₾</template>
            </button>
            <p v-if="!user" class="qv__hint"><i class="fa fa-sign-in" aria-hidden="true"></i> {{ $t('shop.quick_view.login_hint') }}</p>
            <p v-if="cart_error" class="qv__err" role="alert">
              {{ cart_error }} <a :href="cart_url">{{ $t('shop.quick_view.go_to_cart') }}</a>
            </p>
          </template>
        </div>

        <div class="qv__actions" v-if="!added">
          <router-link
            v-if="g.url_title"
            :to="product_link"
            class="btn qv__open"
            :class="can_use_cart ? 'btn-outline-primary' : 'btn-primary'"
            @click="close_modal"
          >
            {{ selected ? $t('shop.quick_view.open_variant') : $t('shop.product.open_product') }}
            <i class="fa fa-arrow-right" aria-hidden="true"></i>
          </router-link>
        </div>
      </div>
    </div>
  </StackModal>
</template>

<script>
import { deliveryDays } from '../../../services/coefficients.js'
import { get_auth_user } from '../../../services/authUser.js'
import { stock_message } from '../../../services/shop/cartStock.js'

// sale types bought through the cart (custom_production is a request form on the product page)
const CART_SALE_TYPES = ['online_order', 'donation', 'outlet', 'produced_by_order']
const MADE_TO_ORDER = ['produced_by_order', 'donation']
const MADE_TO_ORDER_MAX_QTY = 99

export default {
  emits: ['close'],
  data() {
    return {
      p: {},
      is_show_modal: false,
      loading: false,
      error: false,
      current_product_id: null,
      image_index: 0,
      selected_id: null,
      now: Date.now(),
      timer: null,
      user: null,        // null = guest
      qty: 1,
      adding: false,
      added: 0,          // quantity just added (shows the "added" state)
      cart_error: '',
      can_add: null,     // set by a "not enough stock" answer: how many more fit in the cart
    };
  },
  computed: {
    g() { return this.p.global_product || {} },
    title() { return (this.p.locale_product && this.p.locale_product.title) || '' },
    modalTitle() { return this.title || this.$t('shop.product.quick_view') },
    variants() { return this.p.product_option || [] },
    selected() { return this.variants.find(v => v.option.id === this.selected_id) || null },
    // photos of the chosen variant first, then the rest
    images() {
      const all = this.p.product_images || []
      if (!this.selected || !this.selected.images || !this.selected.images.length) return all
      const own = this.selected.images.map(i => i.image)
      return [...own, ...all.filter(i => !own.includes(i))]
    },
    currentImage() { return this.images[this.image_index] || '' },
    shown_discount() { return this.selected ? Number(this.selected.option.discount) || 0 : (this.p.max_discount || 0) },
    campaign() {
      return (this.selected && this.selected.option.sale_campaign) || this.p.sale_campaign || null
    },
    campaign_left() {
      if (!this.campaign || !this.campaign.end_at) return ''
      let s = Math.max(0, Math.floor((new Date(this.campaign.end_at).getTime() - this.now) / 1000))
      const d = Math.floor(s / 86400); s -= d * 86400
      const h = Math.floor(s / 3600); s -= h * 3600
      const m = Math.floor(s / 60)
      const u = k => this.$t('shop.sale_banner.' + k)
      return d ? `${d}${u('d')} ${h}${u('h')}` : `${h}${u('h')} ${m}${u('m')}`
    },
    total_stock() {
      return this.variants.reduce((n, v) => n + (Number(v.stock_quantity) || 0), 0)
    },
    delivery_text() {
      const made = ['produced_by_order', 'donation'].includes(this.g.sale_type) && this.total_stock <= 0
      return this.$t(made ? 'shop.quick_view.delivery_made' : 'shop.quick_view.delivery', { days: deliveryDays(made) })
    },
    short_text() {
      const html = (this.p.locale_product && (this.p.locale_product.short_description || this.p.locale_product.text)) || ''
      const div = document.createElement('div')
      div.innerHTML = html
      const t = (div.textContent || '').replace(/\s+/g, ' ').trim()
      return t.length > 280 ? t.slice(0, 277).trimEnd() + '…' : t
    },
    can_use_cart() { return CART_SALE_TYPES.includes(this.g.sale_type) },
    // made to order + no stock for the chosen option → produced on demand, not capped by stock
    made_to_order_pending() {
      return !!this.selected && MADE_TO_ORDER.includes(this.g.sale_type) && (Number(this.selected.stock_quantity) || 0) <= 0
    },
    max_qty() {
      if (!this.selected) return 0
      if (this.made_to_order_pending) return MADE_TO_ORDER_MAX_QTY
      const stock = this.selected.is_out_of_stock ? 0 : (Number(this.selected.stock_quantity) || 0)
      return this.can_add !== null ? Math.min(stock, this.can_add) : stock
    },
    cart_url() {
      return (process.env.MIX_APP_SSH || '') + (process.env.MIX_USER_PAGE_URL || '') + '/cart'
    },
    product_link() {
      const query = this.selected ? { option: this.selected.option.id } : {}
      return { name: 'product', params: { locale: this.$locale_param(), url_title: this.g.url_title }, query }
    },
  },
  beforeUnmount() { clearInterval(this.timer) },
  methods: {
    show_modal(product_id) {
      this.current_product_id = product_id;
      this.loading = true;
      this.error = false;
      this.p = {};
      this.selected_id = null;
      this.image_index = 0;
      this.reset_cart_state();
      this.is_show_modal = true;
      get_auth_user().then(r => { this.user = r.data && r.data.id ? r.data : null }).catch(() => { this.user = null });

      axios
        .get('/get_product/get_quick_product/' + (localStorage.getItem('lang') || 'en') + '/' + product_id)
        .then(response => {
          this.p = response.data[0] || {};
          // one variant → pick it right away
          if (this.variants.length === 1) this.selected_id = this.variants[0].option.id;
          clearInterval(this.timer);
          this.timer = setInterval(() => { this.now = Date.now() }, 30000);
        })
        .catch(() => { this.error = true; })
        .finally(() => { this.loading = false; });
    },
    retry_load() {
      if (this.current_product_id) this.show_modal(this.current_product_id);
    },
    close_modal() {
      this.is_show_modal = false;
      clearInterval(this.timer);
      this.$emit('close');
    },
    select(v) {
      this.selected_id = this.selected_id === v.option.id ? null : v.option.id;
      this.image_index = 0;
      this.reset_cart_state();
    },
    reset_cart_state() {
      this.qty = 1;
      this.added = 0;
      this.cart_error = '';
      this.can_add = null;
    },
    clamp_qty() {
      this.qty = Math.max(1, Math.min(this.max_qty || 1, Math.floor(Number(this.qty) || 1)));
    },
    add_to_cart() {
      if (!this.selected || this.max_qty < 1 || this.adding) return;
      this.clamp_qty();
      const option_id = this.selected.option.id;
      const qty = this.qty;

      // guest: close (no modal on top of a modal), log in, then add and confirm with a toast
      if (!this.user) {
        const title = this.title;
        this.close_modal();
        this.$bus.$emit('open-login-modal', () => this.put_cart(option_id, qty, title, true));
        return;
      }
      this.put_cart(option_id, qty, this.title, false);
    },
    put_cart(option_id, qty, title, after_login) {
      this.adding = true;
      this.cart_error = '';
      const price = this.selected ? this.sale_price(this.selected.option) : null;
      return axios
        .put('/cart/' + option_id, { modification_id: option_id, quantity: qty }, { _silent: true })
        .then(() => {
          this.$bus.$emit('cart-updated');
          if (after_login) {
            this.$bus.$emit('toast', { type: 'success', message: this.$t('shop.quick_view.added_named', { title, n: qty }) });
          } else {
            this.added = qty;
          }
          if (this.$gtag) {
            this.$gtag.event('add_to_cart', {
              currency: 'GEL',
              value: price !== null ? price * qty : undefined,
              items: [{ item_id: String(this.g.id || ''), item_name: title, item_variant: String(option_id), price, quantity: qty }],
            });
          }
        })
        .catch(error => {
          const d = error.response && error.response.data;
          let msg = (d && d.error) || this.$t('shop.quick_view.cart_error');
          if (d && d.available !== undefined) {
            msg = stock_message(this.$t, d);
            // how many more fit next to what's already in the cart
            this.can_add = d.can_add !== undefined ? d.can_add : d.available;
            this.qty = Math.max(1, Math.min(this.qty, this.can_add || 1));
          } else if (error.response && error.response.status === 401) {
            msg = this.$t('shop.cart_stock.login');
          }
          if (after_login) this.$bus.$emit('toast', { type: 'danger', message: msg });
          else this.cart_error = msg;
        })
        .finally(() => { this.adding = false; });
    },
    step(d) {
      const n = this.images.length;
      if (n > 1) this.image_index = (this.image_index + d + n) % n;
    },
    // option.discount is already the effective one (own or big sale) — same formula as the product page
    sale_price(o) {
      const price = Number(o.price) || 0, d = Number(o.discount) || 0;
      return Math.round((price - price * d / 100) * 100) / 100;
    },
    fmt(n) { return Number(n).toFixed(2).replace(/\.00$/, '') },
    range(a, b) { return a != b ? `${this.fmt(a)} – ${this.fmt(b)}` : this.fmt(a) },
  },
}
</script>

<style scoped>
.qv-state { text-align: center; padding: 40px; }
.qv-spinner {
  border: 4px solid var(--cg-chalk); border-top-color: var(--cg-accent); border-radius: 50%;
  width: 40px; height: 40px; animation: qv-spin 1s linear infinite; margin: 0 auto 16px;
}
@keyframes qv-spin { to { transform: rotate(360deg); } }

.qv { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 2rem; align-items: start; }

.qv__stage { position: relative; aspect-ratio: 4 / 3; border-radius: .9rem; overflow: hidden; background: var(--cg-chalk, #f4f4f2); }
.qv__stage :deep(img), .qv__img { width: 100%; height: 100%; object-fit: cover; display: block; }
.qv__badges { position: absolute; top: .7rem; left: .7rem; z-index: 2; display: flex; flex-direction: column; gap: .3rem; align-items: flex-start; }
.qv__badge { padding: .2rem .6rem; border-radius: .4rem; font-weight: 800; font-size: .8rem; }
.qv__badge.is-sale { background: var(--cg-rope, #e0632a); color: #fff; }
.qv__badge.is-outlet { background: var(--cg-ink); color: #fff; }
.qv__badge.is-out { background: rgba(0,0,0,.65); color: #fff; }
.qv__nav {
  position: absolute; top: 50%; transform: translateY(-50%); z-index: 2;
  width: 38px; height: 38px; border-radius: 50%; border: 0; background: rgba(0,0,0,.45); color: #fff; font-size: 1.3rem; line-height: 1;
}
.qv__nav:hover { background: rgba(0,0,0,.7); }
.qv__nav.is-prev { left: .6rem; }
.qv__nav.is-next { right: .6rem; }
.qv__thumbs { display: flex; gap: .4rem; margin-top: .6rem; overflow-x: auto; }
.qv__thumb { flex: none; width: 64px; height: 64px; padding: 0; border: 2px solid transparent; border-radius: .5rem; overflow: hidden; background: none; }
.qv__thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
.qv__thumb.is-on { border-color: var(--cg-accent); }

.qv__crumbs { font-size: .8rem; color: var(--cg-stone); text-transform: uppercase; letter-spacing: .04em; margin-bottom: .2rem; }
.qv__title { font-size: 1.6rem; font-weight: 800; line-height: 1.2; color: var(--cg-ink-2); margin: 0 0 .4rem; }
.qv__meta { display: flex; flex-wrap: wrap; gap: .9rem; align-items: center; font-size: .9rem; color: var(--cg-stone); margin-bottom: .8rem; }
.qv__stars { color: #f5a623; display: inline-flex; align-items: center; gap: .1rem; }
.qv__stars small { color: var(--cg-stone); margin-left: .35rem; }

.qv__price { display: flex; flex-wrap: wrap; align-items: baseline; gap: .6rem; margin-bottom: .6rem; }
.qv__now { font-size: 1.7rem; font-weight: 800; color: var(--cg-accent); }
.qv__old { font-size: 1.05rem; color: var(--cg-stone); text-decoration: line-through; }
.qv__save { padding: .15rem .6rem; border-radius: 2rem; background: #e3f6ec; color: #13865d; font-weight: 800; font-size: .82rem; }

.qv__sale {
  display: inline-flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin-bottom: .9rem;
  padding: .3rem .8rem; border-radius: 2rem; font-size: .88rem; background: var(--sale-c, var(--cg-accent)); color: #fff;
}

.qv__label { font-weight: 700; font-size: .9rem; margin-bottom: .4rem; }
.qv__chips { display: flex; flex-wrap: wrap; gap: .45rem; margin-bottom: 1rem; }
.qv__chip {
  display: flex; flex-direction: column; align-items: flex-start; gap: .05rem; text-align: left;
  border: 1px solid var(--cg-line, #ddd); border-radius: .6rem; background: #fff; padding: .4rem .7rem; min-width: 7rem;
}
.qv__chip.is-on { border-color: var(--cg-accent); box-shadow: inset 0 0 0 1px var(--cg-accent); }
.qv__chip.is-out { opacity: .6; }
.qv__chip-name { font-weight: 600; font-size: .88rem; }
.qv__chip-price { font-size: .82rem; }
.qv__chip-price s { color: var(--cg-stone); margin-left: .25rem; }
.qv__chip-stock { font-size: .72rem; color: #b45309; font-weight: 600; }
.qv__chip-stock.is-out { color: var(--cg-stone); }

.qv__facts { list-style: none; padding: 0; margin: 0 0 1rem; display: grid; gap: .35rem; font-size: .9rem; color: var(--cg-ink-2); }
.qv__facts i { width: 1.1rem; color: var(--cg-accent); text-align: center; margin-right: .3rem; }
.qv__flag {
  display: inline-block; width: 1.1rem; height: .75rem; margin-right: .3rem; vertical-align: -1px; border-radius: 2px;
  background: linear-gradient(#e8112d, #e8112d) center / 100% 20% no-repeat, linear-gradient(90deg, transparent 40%, #e8112d 40%, #e8112d 60%, transparent 60%), #fff;
  box-shadow: 0 0 0 1px rgba(0,0,0,.15);
}
.qv__text { color: var(--cg-stone); line-height: 1.6; margin-bottom: 1.1rem; }
.qv__actions { display: flex; gap: .6rem; flex-wrap: wrap; }
.qv__buy { border-top: 1px solid var(--cg-line, #e5e5e5); padding-top: 1rem; margin-bottom: .75rem; }
.qv__qty { display: flex; align-items: center; gap: .75rem; flex-wrap: wrap; margin-bottom: .75rem; }
.qv__stepper { display: inline-flex; border: 1px solid var(--cg-line, #ddd); border-radius: .6rem; overflow: hidden; }
.qv__stepper button { width: 2.4rem; border: 0; background: var(--cg-chalk, #f4f4f2); font-size: 1.1rem; font-weight: 700; }
.qv__stepper button:disabled { opacity: .4; }
.qv__stepper input { width: 3.4rem; border: 0; text-align: center; font-weight: 700; -moz-appearance: textfield; }
.qv__stepper input::-webkit-outer-spin-button, .qv__stepper input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
.qv__cart { width: 100%; padding: .75rem 1rem; font-weight: 800; border-radius: .6rem; font-size: 1.02rem; }
.qv__hint { font-size: .82rem; color: var(--cg-stone); margin: .5rem 0 0; }
.qv__err { font-size: .85rem; color: #c0392b; margin: .5rem 0 0; }
.qv__added { background: #e3f6ec; color: #13865d; font-weight: 700; border-radius: .6rem; padding: .6rem .8rem; margin-bottom: .75rem; }
.qv__open { padding: .65rem 1.4rem; font-weight: 700; border-radius: .6rem; }

@media (max-width: 768px) {
  .qv { grid-template-columns: 1fr; gap: 1.2rem; }
  .qv__title { font-size: 1.3rem; }
  .qv__open { width: 100%; text-align: center; }
}
</style>
