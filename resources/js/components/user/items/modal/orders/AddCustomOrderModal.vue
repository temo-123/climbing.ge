<template>
    <!-- Staff order creation (orders page, shop dashboard, Quick Sale).
         Full screen: product catalog left, the order right.
         docs/FUNCTIONS_DOCS/shop/custom_order_modal.md -->
    <StackModal
        v-model="showModal"
        :title="$t('admin.orders.add_custom_order_title')"
        size="fullscreen"
        @close="closeModal"
    >
        <div v-if="!submitted" ref="orderForm" class="co" @keydown.ctrl.enter.prevent="submitOrder" @keydown.meta.enter.prevent="submitOrder">

            <!-- ───────── Catalog ───────── -->
            <section class="co__pane co__catalog" :aria-label="$t('admin.orders.co.catalog_title')">
                <OrderProductPicker
                    ref="picker"
                    :products="products"
                    :loading="productsLoading"
                    :cart-counts="cartCounts"
                    :scan-loading="scanLoading"
                    :message="pickerMessage"
                    @add="addOption"
                    @scan="scanProduct"
                />
            </section>

            <!-- ───────── Order ───────── -->
            <section class="co__pane co__order">

                <div v-if="formErrors.length > 0" class="alert alert-danger co-errors py-2" role="alert">
                    <strong>{{ $t('admin.orders.fix_problems_title', { count: formErrors.length }) }}</strong>
                    <ul class="mb-0 ps-3 mt-1">
                        <li v-for="e in errorList" :key="e.key">
                            <a v-if="e.field" href="#" class="alert-link" @click.prevent="focusField(e.key)">{{ e.msg }}</a>
                            <template v-else>{{ e.msg }}</template>
                        </li>
                    </ul>
                </div>

                <!-- Cart -->
                <div class="co__card" data-field="products" :class="{ 'is-invalid': err('products') }">
                    <div class="co__card-head">
                        <h6 class="co__card-title">
                            <i class="fa fa-shopping-basket"></i> {{ $t('admin.orders.products_title') }}
                            <span v-if="lines.length" class="badge rounded-pill text-bg-secondary">{{ itemsCount }}</span>
                        </h6>
                        <span v-if="shortLines.length" class="badge text-bg-warning" :title="$t('admin.orders.co.oos_tile_hint')">
                            <i class="fa fa-exclamation-triangle"></i> {{ $t('admin.orders.co.short_lines', { count: shortLines.length }) }}
                        </span>
                    </div>

                    <div v-if="!lines.length" class="co__empty" :class="{ 'text-danger': err('products') }">
                        <i class="fa fa-hand-o-left"></i>
                        <div>{{ $t('admin.orders.co.empty_cart') }}</div>
                    </div>

                    <div v-for="(line, index) in lines" :key="line.uid"
                         class="co-line"
                         :class="{ 'is-invalid': rowHasError(line.uid), 'is-flash': flashUid === line.uid, 'is-short': isShort(line) }"
                         :data-uid="line.uid">
                        <div class="co-line__main">
                            <div class="co-line__img">
                                <img v-if="lineImage(line)" :src="img(lineImage(line))" alt="" loading="lazy" decoding="async">
                                <i v-else class="fa fa-cube" aria-hidden="true"></i>
                            </div>
                            <div class="co-line__info">
                                <div class="co-line__title">{{ productTitle(line) }}</div>
                                <button type="button"
                                        class="co-line__option"
                                        :class="{ 'is-empty': !line.product_option_id, 'is-invalid': err('item.' + line.uid + '.option') }"
                                        :data-field="'item.' + line.uid + '.option'"
                                        @click="line.picking = !line.picking">
                                    <template v-if="lineOption(line)">{{ lineOption(line).name }}</template>
                                    <template v-else>{{ $t('admin.orders.select_option_placeholder') }}</template>
                                    <i class="fa" :class="line.picking ? 'fa-chevron-up' : 'fa-chevron-down'"></i>
                                </button>
                                <span v-if="lineOption(line)" class="co-line__stock" :class="stockClass(lineOption(line).quantity)">
                                    {{ stockText(lineOption(line).quantity) }}
                                </span>
                            </div>
                            <div class="co-line__actions">
                                <button type="button" class="btn btn-sm btn-light" :title="$t('admin.orders.co.add_other_option')" @click="duplicateLine(index)">
                                    <i class="fa fa-clone"></i>
                                </button>
                                <button type="button" class="btn btn-sm btn-light text-danger" :title="$t('admin.orders.co.remove_line')" @click="removeLine(index)">
                                    <i class="fa fa-trash"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Option strip: pick / change this line's option visually -->
                        <div v-if="line.picking" class="co-line__options">
                            <button
                                v-for="o in productOptions(line)" :key="o.id"
                                type="button"
                                class="co-opt"
                                :class="{ 'is-active': o.id === line.product_option_id, 'is-out': o.quantity <= 0 }"
                                @click="chooseOption(line, o)"
                            >
                                <span class="co-opt__img">
                                    <img v-if="o.image" :src="img(o.image)" alt="" loading="lazy" decoding="async">
                                    <i v-else class="fa fa-cube"></i>
                                </span>
                                <span class="co-opt__name">{{ o.name }}</span>
                                <span class="co-opt__price">{{ money(o.price) }}</span>
                                <span class="co-opt__stock" :class="stockClass(o.quantity)">{{ stockText(o.quantity) }}</span>
                                <span v-if="cartCounts[o.id] && o.id !== line.product_option_id" class="co-opt__badge">{{ $t('admin.orders.co.in_order_badge', { count: cartCounts[o.id] }) }}</span>
                            </button>
                        </div>

                        <!-- Qty / price / % / line total -->
                        <div v-if="line.product_option_id" class="co-line__price">
                            <div class="co-field">
                                <label class="co-field__label">{{ $t('admin.orders.qty_label') }}</label>
                                <div class="input-group input-group-sm co-qty">
                                    <button type="button" class="btn btn-outline-secondary" :disabled="line.quantity <= 1" @click="line.quantity = Math.max(1, (line.quantity || 1) - 1)" :aria-label="$t('admin.orders.co.decrease')">−</button>
                                    <input type="number" class="form-control text-center" :class="fieldClass('item.' + line.uid + '.qty')" :data-field="'item.' + line.uid + '.qty'"
                                           v-model.number="line.quantity" min="1">
                                    <button type="button" class="btn btn-outline-secondary" @click="line.quantity = (line.quantity || 0) + 1" :aria-label="$t('admin.orders.co.increase')">+</button>
                                </div>
                            </div>
                            <div class="co-field">
                                <label class="co-field__label">{{ $t('admin.orders.co.unit_price') }}</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" class="form-control" :class="[fieldClass('item.' + line.uid + '.price'), { 'is-custom': hasCustomPrice(line) }]"
                                           :data-field="'item.' + line.uid + '.price'"
                                           :value="line.price_input !== null ? line.price_input : unitPrice(line).toFixed(2)"
                                           @input="onLinePriceInput(line, $event.target.value)"
                                           @blur="line.price_input = null"
                                           min="0" step="0.01">
                                    <span class="input-group-text">₾</span>
                                </div>
                            </div>
                            <div class="co-field co-field--pct">
                                <label class="co-field__label">{{ $t('admin.orders.co.off_regular') }}</label>
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text">−</span>
                                    <input type="number" class="form-control"
                                           :value="line.pct_input !== null ? line.pct_input : fmtPct(linePct(line))"
                                           @input="onLinePctInput(line, $event.target.value)"
                                           @blur="line.pct_input = null"
                                           min="0" max="100" step="0.5"
                                           :disabled="!(listPrice(line) > 0)">
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                            <div class="co-line__total">
                                <span class="co-field__label">{{ $t('admin.orders.co.line_total') }}</span>
                                <strong>{{ money(lineTotal(line)) }}</strong>
                            </div>
                        </div>
                        <div v-if="line.product_option_id" class="co-line__hint">
                            <span>{{ $t('admin.orders.co.regular_price', { price: money(listPrice(line)) }) }}</span>
                            <span v-if="lineOption(line).discount > 0"> · {{ $t('admin.orders.co.sale_price', { price: money(lineOption(line).price), pct: +lineOption(line).discount }) }}</span>
                            <template v-if="hasCustomPrice(line)">
                                · <span class="text-primary fw-semibold">{{ $t('admin.orders.co.custom_price') }}</span>
                                <button type="button" class="btn btn-link btn-sm p-0 align-baseline ms-1" @click="resetLinePrice(line)">{{ $t('admin.orders.co.reset') }}</button>
                            </template>
                            <span v-if="err('item.' + line.uid + '.qty')" class="text-danger d-block">{{ err('item.' + line.uid + '.qty') }}</span>
                            <span v-if="err('item.' + line.uid + '.price')" class="text-danger d-block">{{ err('item.' + line.uid + '.price') }}</span>
                        </div>
                        <div v-if="isShort(line)" class="co-line__short">
                            <i class="fa fa-exclamation-triangle"></i>
                            {{ available(line) > 0
                                ? $t('admin.orders.co.no_stock_line', { available: available(line) })
                                : $t('admin.orders.co.no_stock_line_none') }}
                        </div>
                        <div v-if="err('item.' + line.uid + '.option')" class="text-danger small mt-1">{{ err('item.' + line.uid + '.option') }}</div>
                    </div>
                </div>

                <!-- Buyer -->
                <div class="co__card">
                    <div class="co__card-head">
                        <h6 class="co__card-title"><i class="fa fa-user"></i> {{ $t('admin.orders.buyer_information_title') }}</h6>
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn" :class="!form.is_organization ? 'btn-primary' : 'btn-outline-secondary'" @click="form.is_organization = false">
                                <i class="fa fa-user"></i> {{ $t('admin.orders.co.buyer_person') }}
                            </button>
                            <button type="button" class="btn" :class="form.is_organization ? 'btn-primary' : 'btn-outline-secondary'" @click="setOrganization(true)">
                                <i class="fa fa-building"></i> {{ $t('admin.orders.co.buyer_organization') }}
                            </button>
                        </div>
                    </div>

                    <!-- Organization: any company (LLC …) — its own details; a partner link is optional -->
                    <div v-if="form.is_organization" class="co__org">
                        <div class="row g-2">
                            <div class="col-md-7 position-relative">
                                <label class="co-field__label">{{ $t('admin.orders.co.org_name_label') }} <span v-if="!form.partner_organization_id" class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-sm" :class="fieldClass('organization_name')" data-field="organization_name"
                                       v-model="form.organization_name" :placeholder="selectedOrg ? selectedOrg.name : $t('admin.orders.co.org_name_placeholder')"
                                       autocomplete="off" @input="queueOrgSearch(form.organization_name)" @focus="orgSuggestOpen = orgSuggestions.length > 0" @blur="closeOrgSuggest"
                                       @keydown.esc="orgSuggestOpen = false">
                                <div class="invalid-feedback">{{ err('organization_name') }}</div>
                                <div v-if="orgSuggestOpen && orgSuggestions.length" class="co-suggest" role="listbox">
                                    <div class="co-suggest__head">{{ $t('admin.orders.co.org_ordered_before') }}</div>
                                    <button v-for="(o, i) in orgSuggestions" :key="i" type="button" class="co-suggest__item" role="option" @mousedown.prevent="pickOrgSuggestion(o)">
                                        <strong>{{ o.organization_name }}</strong>
                                        <span v-if="o.organization_code" class="text-muted"> · {{ $t('admin.orders.org_code_short') }} {{ o.organization_code }}</span>
                                        <span v-if="o.name || o.surname" class="d-block small text-muted">{{ $t('admin.orders.co.contact_person') }}: {{ o.name }} {{ o.surname }}<template v-if="o.phone"> · {{ o.phone }}</template></span>
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-5">
                                <label class="co-field__label">{{ $t('admin.orders.co.org_code_label') }}</label>
                                <input type="text" class="form-control form-control-sm" v-model.trim="form.organization_code" :placeholder="$t('admin.orders.co.org_code_placeholder')" maxlength="50"
                                       autocomplete="off" @input="queueOrgSearch(form.organization_code)" @blur="closeOrgSuggest">
                            </div>
                            <div class="col-12">
                                <label class="co-field__label">{{ $t('admin.orders.co.org_address_label') }}</label>
                                <input type="text" class="form-control form-control-sm" v-model="form.organization_address" :placeholder="$t('admin.orders.co.org_address_placeholder')" maxlength="255">
                            </div>
                            <div class="col-md-7">
                                <label class="co-field__label">{{ $t('admin.orders.co.org_bank_label') }}</label>
                                <input type="text" class="form-control form-control-sm" v-model.trim="form.organization_bank_account" :placeholder="$t('admin.orders.co.org_bank_placeholder')" maxlength="64">
                            </div>
                            <div class="col-md-5">
                                <label class="co-field__label">{{ $t('admin.orders.co.partner_org_label') }} <small class="text-muted">{{ $t('admin.orders.co.optional') }}</small></label>
                                <select class="form-select form-select-sm" v-model="form.partner_organization_id" @change="onPartnerOrgChange">
                                    <option value="">{{ $t('admin.orders.co.not_partner_org') }}</option>
                                    <option v-for="o in organizations" :key="o.id" :value="o.id">
                                        {{ o.name }}<template v-if="+o.discount > 0"> (−{{ +o.discount }}%)</template>
                                    </option>
                                </select>
                            </div>
                        </div>
                        <div class="co__sub-title">{{ $t('admin.orders.co.contact_person') }}</div>
                    </div>

                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="co-field__label">{{ $t('admin.orders.name_label') }} <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" :class="fieldClass('name')" data-field="name" v-model="form.name" :placeholder="$t('admin.orders.first_name_placeholder')">
                            <div class="invalid-feedback">{{ err('name') }}</div>
                        </div>
                        <div class="col-sm-6">
                            <label class="co-field__label">{{ $t('admin.orders.surname_label') }} <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" :class="fieldClass('surname')" data-field="surname" v-model="form.surname" :placeholder="$t('admin.orders.last_name_placeholder')">
                            <div class="invalid-feedback">{{ err('surname') }}</div>
                        </div>
                        <div class="col-sm-6">
                            <label class="co-field__label">{{ $t('common.email') }} <small class="text-muted">{{ $t('admin.orders.email_optional_hint') }}</small></label>
                            <input type="email" class="form-control form-control-sm" :class="fieldClass('email', true)" data-field="email" v-model.trim="form.email" :placeholder="$t('admin.orders.buyer_email_placeholder')">
                            <div class="invalid-feedback">{{ err('email') }}</div>
                        </div>
                        <div class="col-sm-6">
                            <label class="co-field__label">{{ $t('admin.orders.phone_label') }} <small class="text-muted">{{ $t('admin.orders.phone_optional_hint') }}</small></label>
                            <input type="tel" class="form-control form-control-sm" v-model="form.phone" :placeholder="$t('admin.orders.phone_placeholder')">
                        </div>
                    </div>

                    <BuyerAccountSearch
                        class="mt-2"
                        :name="form.name"
                        :surname="form.surname"
                        :email="form.email"
                        :phone="form.phone"
                        :linked="linkedUser"
                        @link="linkUser"
                        @unlink="unlinkUser"
                    />

                    <div v-if="partnerPct > 0" class="alert alert-success py-2 mb-0 mt-2 small">
                        <i class="fa fa-handshake-o"></i>
                        {{ $t('admin.orders.partner_discount_detected', { org: partnerName, discount: partnerPct }) }}
                    </div>
                </div>

                <!-- Delivery & payment -->
                <div class="co__card">
                    <div class="co__card-head">
                        <h6 class="co__card-title"><i class="fa fa-truck"></i> {{ $t('admin.orders.order_details_title') }}</h6>
                    </div>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="co-field__label">{{ $t('admin.orders.payment_method_label') }} <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm" v-model="form.payment_type">
                                <option value="deliverd_payment">{{ $t('admin.orders.payment_on_delivery_option') }}</option>
                                <option value="mony_transfer">{{ $t('admin.orders.money_transfer_option') }}</option>
                                <option value="online_payment">{{ $t('admin.orders.pay_now_option') }}</option>
                            </select>
                            <small v-if="form.payment_type === 'online_payment'" class="text-muted">{{ $t('admin.orders.pay_now_hint') }}</small>
                        </div>
                        <div class="col-sm-6">
                            <label class="co-field__label">{{ $t('admin.orders.shipping_method_label') }} <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm" v-model="form.delivery_type" :disabled="form.payment_type === 'online_payment'">
                                <option value="self_delivery">{{ $t('admin.orders.self_delivery_option') }}</option>
                                <option value="delivery">{{ $t('admin.orders.delivery_option') }}</option>
                            </select>
                            <small v-if="form.payment_type === 'online_payment'" class="text-muted">{{ $t('admin.orders.pay_now_forces_self_delivery_hint') }}</small>
                        </div>
                        <template v-if="needsAddress">
                            <div class="col-sm-6">
                                <label class="co-field__label">{{ $t('admin.orders.region_label') }} <span class="text-danger">*</span></label>
                                <select class="form-select form-select-sm" :class="fieldClass('region')" data-field="region" v-model="form.region_id" @change="resetDeliveryPrice">
                                    <option value="">{{ $t('admin.orders.select_region_placeholder') }}</option>
                                    <option v-for="r in regions" :key="r.id" :value="r.id">{{ r.region }}</option>
                                </select>
                                <div class="invalid-feedback">{{ err('region') }}</div>
                            </div>
                            <div class="col-sm-6">
                                <label class="co-field__label">{{ $t('admin.orders.city_label') }}</label>
                                <input type="text" class="form-control form-control-sm" v-model="form.city" :placeholder="$t('admin.orders.city_placeholder')">
                            </div>
                            <div class="col-12">
                                <label class="co-field__label">{{ $t('admin.orders.address_label') }}</label>
                                <input type="text" class="form-control form-control-sm" v-model="form.address" :placeholder="$t('admin.orders.street_address_placeholder')">
                            </div>
                        </template>
                    </div>

                    <template v-if="needsAddress && selectedRegion">
                        <div v-if="regionRule.below_min" class="alert alert-danger py-2 mt-2 mb-0 small">
                            <i class="fa fa-exclamation-triangle"></i>
                            {{ $t('admin.orders.region_min_not_reached', { region: selectedRegion.region, min: regionRule.min_order.toFixed(2), missing: (regionRule.min_order - subtotal).toFixed(2) }) }}
                        </div>
                        <div v-else-if="regionRule.is_free" class="alert alert-success py-2 mt-2 mb-0 small">
                            <i class="fa fa-gift"></i>
                            {{ $t('admin.orders.region_free_applied', { amount: regionRule.free_after.toFixed(2) }) }}
                        </div>
                        <div v-else-if="regionRule.free_after && regionRule.base_price > 0" class="alert alert-info py-2 mt-2 mb-0 small">
                            <i class="fa fa-truck"></i>
                            {{ $t('admin.orders.region_free_from', { amount: regionRule.free_after.toFixed(2), missing: (regionRule.free_after - subtotal).toFixed(2) }) }}
                        </div>
                    </template>
                </div>

                <!-- Price -->
                <div class="co__card co__price">
                    <div class="co__card-head">
                        <h6 class="co__card-title"><i class="fa fa-calculator"></i> {{ $t('admin.orders.price_breakdown_title') }}</h6>
                    </div>

                    <div class="co__row">
                        <span>{{ $t('admin.orders.subtotal_label') }}</span>
                        <span>{{ money(subtotal) }}</span>
                    </div>
                    <div v-if="lineSavings > 0" class="co__row text-muted small">
                        <span>{{ $t('admin.orders.co.line_savings') }}</span>
                        <span>−{{ money(lineSavings) }}</span>
                    </div>

                    <!-- Order discount: % ⇄ offer price, each recalculates the other -->
                    <div class="co__discount" data-field="discount">
                        <div class="co__discount-head">
                            <span class="fw-semibold">{{ $t('admin.orders.co.order_discount') }}</span>
                            <span v-if="discount.mode === 'auto' && partnerPct > 0" class="badge text-bg-success">{{ $t('admin.orders.co.auto_partner', { org: partnerName }) }}</span>
                            <button v-if="discount.mode !== 'auto'" type="button" class="btn btn-link btn-sm p-0 ms-auto" @click="resetDiscount">
                                {{ partnerPct > 0 ? $t('admin.orders.co.back_to_partner') : $t('admin.orders.co.remove_discount') }}
                            </button>
                        </div>
                        <div class="co__discount-fields">
                            <div class="co-field">
                                <label class="co-field__label">{{ $t('admin.orders.co.discount_pct') }}</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" class="form-control" :class="{ 'is-invalid': err('discount') && discount.mode === 'percent', 'is-custom': discount.mode === 'percent' }"
                                           :value="discountPctDisplay" @input="onDiscountPctInput($event.target.value)"
                                           min="0" max="100" step="0.5" :disabled="!subtotal">
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                            <i class="fa fa-exchange co__discount-swap" aria-hidden="true"></i>
                            <div class="co-field">
                                <label class="co-field__label">{{ $t('admin.orders.co.offer_price') }}</label>
                                <div class="input-group input-group-sm">
                                    <input type="number" class="form-control" :class="{ 'is-invalid': err('discount') && discount.mode === 'offer', 'is-custom': discount.mode === 'offer' }"
                                           :value="offerDisplay" @input="onOfferInput($event.target.value)"
                                           min="0" step="0.01" :disabled="!subtotal">
                                    <span class="input-group-text">₾</span>
                                </div>
                            </div>
                        </div>
                        <div class="co__quick">
                            <button v-for="p in [5, 10, 15, 20, 25]" :key="p" type="button" class="opp-chip"
                                    :class="{ 'is-active': discount.mode === 'percent' && +discount.percent === p }"
                                    :disabled="!subtotal" @click="onDiscountPctInput(String(p))">−{{ p }}%</button>
                            <button type="button" class="opp-chip" :disabled="!subtotal" @click="roundOffer" :title="$t('admin.orders.co.round_down_hint')">
                                <i class="fa fa-level-down"></i> {{ $t('admin.orders.co.round_down') }}
                            </button>
                        </div>
                        <div class="small mt-1" :class="err('discount') ? 'text-danger' : 'text-muted'">
                            <template v-if="err('discount')">{{ err('discount') }}</template>
                            <template v-else-if="discount.mode === 'offer'">{{ $t('admin.orders.co.offer_locked_hint') }}</template>
                            <template v-else>{{ $t('admin.orders.co.discount_hint') }}</template>
                        </div>
                    </div>

                    <div v-if="discountAmount > 0" class="co__row text-success">
                        <span>{{ $t('admin.orders.discount_label') }} (−{{ fmtPct(effectivePct) }}%)</span>
                        <span>−{{ money(discountAmount) }}</span>
                    </div>

                    <div v-if="needsAddress" class="co__row align-items-center">
                        <span>{{ $t('admin.orders.delivery_price_label') }}</span>
                        <div class="input-group input-group-sm co__delivery">
                            <input type="number" class="form-control text-end" :value="deliveryPriceDisplay" @input="onDeliveryPriceInput($event.target.value)" min="0" step="0.01" :disabled="!form.region_id">
                            <span class="input-group-text">₾</span>
                        </div>
                    </div>
                    <div v-if="needsAddress && form.delivery_price_manual" class="text-end small text-muted">
                        {{ $t('admin.orders.delivery_price_manual_hint', { auto: regionRule.cost.toFixed(2) }) }}
                        <button type="button" class="btn btn-link btn-sm p-0 align-baseline ms-1" @click="resetDeliveryPrice">{{ $t('admin.orders.delivery_price_reset') }}</button>
                    </div>

                    <div class="co__row co__grand">
                        <span>{{ $t('admin.orders.grand_total_label') }}</span>
                        <span>{{ money(grandTotal) }}</span>
                    </div>
                </div>
            </section>
        </div>

        <!-- Success state -->
        <div v-else class="co-done">
            <i class="fa fa-check-circle text-success co-done__icon"></i>
            <h4 class="mt-2">{{ $t('admin.orders.order_created_msg', { id: createdOrderId }) }}</h4>
            <p v-if="createdTotal !== null" class="fs-5">{{ $t('admin.orders.grand_total_label') }}: <strong>{{ money(createdTotal) }}</strong></p>
            <div v-if="withoutStock.length" class="alert alert-warning mt-3 text-start">
                <strong><i class="fa fa-exclamation-triangle"></i> {{ $t('admin.orders.co.sold_without_stock') }}</strong>
                <ul class="mb-0 mt-1">
                    <li v-for="(l, i) in withoutStock" :key="i">{{ l.product }}<template v-if="l.option"> — {{ l.option }}</template> ×{{ l.quantity }}</li>
                </ul>
            </div>
            <div v-if="matchedUsers.length > 0" class="alert alert-info mt-3 text-start">
                <strong>{{ $t('admin.orders.linked_to_existing_accounts_prefix', { plural: matchedUsers.length > 1 ? 's' : '' }) }}</strong>
                <ul class="mb-0 mt-1">
                    <li v-for="u in matchedUsers" :key="u.id">{{ u.name }} {{ u.surname }} — {{ u.email }}</li>
                </ul>
            </div>
            <div v-else class="alert alert-secondary mt-3">{{ $t('admin.orders.no_existing_account_matched') }}</div>
            <div v-if="appliedDiscount && appliedDiscount.discount > 0" class="alert alert-success mt-3">
                <i class="fa fa-check-circle"></i>
                {{ $t('admin.orders.partner_discount_applied', { org: appliedDiscount.organization_name, discount: appliedDiscount.discount }) }}
            </div>
            <button type="button" class="btn btn-primary mt-2" @click="newOrder">
                <i class="fa fa-plus"></i> {{ $t('admin.orders.co.new_order_btn') }}
            </button>
        </div>

        <template #footer>
            <div class="co-foot">
                <template v-if="!submitted">
                    <button v-if="formErrors.length" type="button" class="btn btn-link text-danger p-0" @click="focusFirstError">
                        <i class="fa fa-exclamation-circle"></i> {{ $t('admin.orders.problems_footer', { count: formErrors.length }) }}
                    </button>
                    <span v-else-if="attempted" class="text-success small">
                        <i class="fa fa-check-circle"></i> {{ $t('admin.orders.all_fields_valid') }}
                    </span>
                    <div class="co-foot__total">
                        <span class="text-muted small">{{ $t('admin.orders.co.items_count', { count: itemsCount }) }}</span>
                        <span v-if="discountAmount > 0" class="text-muted small"><s>{{ money(subtotal + deliveryPriceDisplay) }}</s></span>
                        <strong>{{ money(grandTotal) }}</strong>
                    </div>
                    <div class="co-foot__invoice">
                        <select class="form-select form-select-sm" v-model="invoiceLocale" :aria-label="$t('admin.orders.co.invoice_language')">
                            <option value="ka">ქართული</option>
                            <option value="en">English</option>
                        </select>
                        <button type="button" class="btn btn-outline-secondary btn-sm" @click="exportInvoice" :disabled="exportingInvoice || !lines.length">
                            <span v-if="exportingInvoice" class="spinner-border spinner-border-sm"></span>
                            <i v-else class="fa fa-file-pdf-o"></i> {{ $t('admin.orders.export_invoice_btn') }}
                        </button>
                    </div>
                    <span v-if="exportError" class="text-danger small">{{ exportError }}</span>
                    <button type="button" class="btn btn-primary" @click="submitOrder" :disabled="submitting" :title="$t('admin.orders.co.submit_shortcut')">
                        <span v-if="submitting" class="spinner-border spinner-border-sm"></span>
                        {{ submitting ? $t('admin.orders.saving_btn') : $t('admin.orders.create_order_btn') }}
                    </button>
                </template>
                <button type="button" class="btn btn-secondary" @click="closeModal">
                    {{ submitted ? $t('common.close') : $t('common.cancel') }}
                </button>
            </div>
        </template>
    </StackModal>
</template>

<script>
import BuyerAccountSearch from './assets/BuyerAccountSearch.vue';
import OrderProductPicker from './assets/OrderProductPicker.vue';

const round2 = v => Math.round((parseFloat(v) || 0) * 100) / 100;
const num = v => (v === null || v === undefined || v === '' ? null : parseFloat(v));
let uidSeq = 0;

// Option price after its own sale discount — mirrors ProductService::option_sale_price().
function sale_price(opt) {
    const price = parseFloat(opt.price) || 0;
    const pct = Math.min(100, Math.max(0, parseFloat(opt.discount) || 0));
    return round2(price - price * pct / 100);
}

function emptyForm() {
    return {
        name: '', surname: '', email: '', phone: '',
        address: '', city: '',
        delivery_type: 'self_delivery',
        payment_type: 'deliverd_payment',
        region_id: '',
        delivery_price: null,
        delivery_price_manual: false,
        linked_user_id: null,
        is_organization: false,
        organization_name: '',
        organization_code: '',
        organization_address: '',
        organization_bank_account: '',
        partner_organization_id: '',
    };
}

export default {
    emits: ['orderAdded'],
    components: { BuyerAccountSearch, OrderProductPicker },
    data() {
        return {
            showModal: false,
            products: [],
            productsLoading: false,
            regions: [],
            organizations: [],
            form: emptyForm(),
            // Cart lines: { uid, product_id, product_option_id, quantity, unit_price ('' = normal price),
            //               price_input / pct_input (while typing), picking (option strip open) }
            lines: [],
            // Order discount: auto (partner / none) | percent | offer (products total after discount)
            discount: { mode: 'auto', percent: '', offer: '' },
            create_production_task: false,
            submitting: false,
            submitted: false,
            createdOrderId: null,
            createdTotal: null,
            withoutStock: [],
            matchedUsers: [],
            partnerInfo: { discount: 0, organization_name: null },
            appliedDiscount: null,
            partnerCheckTimeout: null,
            attempted: false,
            validationMode: 'order',
            serverErrors: {},
            serverGeneral: [],
            scanLoading: false,
            pickerMessage: null,
            pickerMessageTimeout: null,
            flashUid: null,
            exportingInvoice: false,
            exportError: null,
            invoiceLocale: 'ka',
            linkedUser: null,
            // Companies that ordered before (search by name / ID code)
            orgSuggestions: [],
            orgSuggestOpen: false,
            orgSearchTimeout: null,
        };
    },
    computed: {
        productsById() {
            const m = {};
            this.products.forEach(p => { m[p.id] = p; });
            return m;
        },
        cartCounts() {
            const c = {};
            this.lines.forEach(l => {
                if (l.product_option_id) c[l.product_option_id] = (c[l.product_option_id] || 0) + (parseInt(l.quantity) || 0);
            });
            return c;
        },
        shortLines() {
            return this.lines.filter(l => this.isShort(l));
        },
        itemsCount() {
            return this.lines.reduce((s, l) => s + (l.product_option_id ? (parseInt(l.quantity) || 0) : 0), 0);
        },
        subtotal() {
            return round2(this.lines.reduce((s, l) => s + this.lineTotal(l), 0));
        },
        // What the lines' prices (sale + custom) took off the regular prices.
        lineSavings() {
            return round2(this.lines.reduce((s, l) => {
                if (!l.product_option_id) return s;
                return s + Math.max(0, this.listPrice(l) - this.unitPrice(l)) * (parseInt(l.quantity) || 0);
            }, 0));
        },
        selectedOrg() {
            return this.form.is_organization && this.form.partner_organization_id
                ? this.organizations.find(o => o.id == this.form.partner_organization_id) || null
                : null;
        },
        // Partner discount the server applies when the staff member sets none:
        // the picked partner organization, else the buyer's contact match.
        partnerPct() {
            if (this.selectedOrg) return parseFloat(this.selectedOrg.discount) || 0;
            return this.partnerInfo.discount > 0 ? parseFloat(this.partnerInfo.discount) : 0;
        },
        partnerName() {
            return this.selectedOrg ? this.selectedOrg.name : this.partnerInfo.organization_name;
        },
        effectivePct() {
            if (this.discount.mode === 'percent') return Math.min(100, Math.max(0, parseFloat(this.discount.percent) || 0));
            if (this.discount.mode === 'offer') {
                const offer = num(this.discount.offer);
                if (offer === null || !this.subtotal) return 0;
                return Math.max(0, (this.subtotal - offer) / this.subtotal * 100);
            }
            return this.partnerPct;
        },
        discountAmount() {
            if (this.discount.mode === 'offer') {
                const offer = num(this.discount.offer);
                return offer === null ? 0 : Math.max(0, round2(this.subtotal - offer));
            }
            return this.effectivePct > 0 ? round2(this.subtotal * this.effectivePct / 100) : 0;
        },
        discountPctDisplay() {
            if (this.discount.mode === 'percent') return this.discount.percent;
            return this.effectivePct > 0 ? this.fmtPct(this.effectivePct) : '';
        },
        offerDisplay() {
            if (this.discount.mode === 'offer') return this.discount.offer;
            return this.subtotal ? (this.subtotal - this.discountAmount).toFixed(2) : '';
        },
        needsAddress() {
            return this.form.delivery_type === 'delivery' && this.form.payment_type !== 'online_payment';
        },
        selectedRegion() {
            return this.regions.find(r => r.id == this.form.region_id) || null;
        },
        // Preview of OrderService::region_shipping() — the server re-checks it on save.
        // Subtotal is before the order discount, like website checkout.
        regionRule() {
            const r = this.selectedRegion;
            const base = r ? (num(r.shiping_price) || 0) : 0;
            const min = r ? num(r.ship_min_price) : null;
            const freeAfter = r ? num(r.free_shiping_price_after) : null;
            const isFree = base > 0 && freeAfter !== null && freeAfter > 0 && this.subtotal >= freeAfter;
            return {
                base_price: base,
                cost: isFree ? 0 : base,
                is_free: isFree,
                below_min: !!min && this.subtotal < min,
                min_order: min,
                free_after: freeAfter && freeAfter > 0 ? freeAfter : null,
            };
        },
        deliveryPriceDisplay() {
            if (!this.needsAddress) return 0;
            if (this.form.delivery_price_manual) return parseFloat(this.form.delivery_price) || 0;
            return this.regionRule.cost;
        },
        grandTotal() {
            return round2(this.subtotal - this.discountAmount + this.deliveryPriceDisplay);
        },
        hasUnsavedChanges() {
            const f = this.form;
            return !!(f.name || f.surname || f.email || f.phone || f.address || f.city || f.organization_name || f.organization_code || this.lines.length);
        },

        // ── validation ──
        validationErrors() {
            const e = {};
            const t = (k, p) => this.$t('admin.orders.' + k, p);
            if (!(this.form.name || '').trim()) e.name = t('err_name_required');
            if (!(this.form.surname || '').trim()) e.surname = t('err_surname_required');
            if (this.form.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.form.email)) e.email = t('err_email_invalid');
            if (this.form.is_organization && !this.form.partner_organization_id && !(this.form.organization_name || '').trim()) {
                e.organization_name = t('co.err_org_name');
            }
            if (!this.lines.length) e.products = t('please_add_product');
            this.lines.forEach(l => {
                const k = 'item.' + l.uid + '.';
                if (!l.product_option_id) { e[k + 'option'] = t('err_select_option'); return; }
                const q = Number(l.quantity);
                if (!Number.isInteger(q) || q < 1) e[k + 'qty'] = t('err_qty_invalid');
                if (l.unit_price !== '' && !(parseFloat(l.unit_price) >= 0)) e[k + 'price'] = t('co.err_price');
            });
            // Same option twice at different prices can't be one order line.
            const seen = {};
            this.lines.forEach(l => {
                if (!l.product_option_id) return;
                const p = this.unitPrice(l);
                if (seen[l.product_option_id] !== undefined && seen[l.product_option_id] !== p) e['item.' + l.uid + '.price'] = t('co.err_same_option_price');
                seen[l.product_option_id] = p;
            });
            if (this.discount.mode === 'percent') {
                const p = parseFloat(this.discount.percent);
                if (this.discount.percent !== '' && !(p >= 0 && p <= 100)) e.discount = t('co.err_discount_pct');
            } else if (this.discount.mode === 'offer') {
                const o = num(this.discount.offer);
                if (o === null || o < 0) e.discount = t('co.err_offer');
                else if (round2(o) > this.subtotal) e.discount = t('co.err_offer_too_high', { max: this.subtotal.toFixed(2) });
            }
            if (this.validationMode === 'order' && this.needsAddress) {
                if (!this.form.region_id) e.region = t('region_required_for_delivery');
                else if (this.regionRule.below_min) e.region = t('region_min_not_reached', {
                    region: this.selectedRegion.region,
                    min: this.regionRule.min_order.toFixed(2),
                    missing: (this.regionRule.min_order - this.subtotal).toFixed(2),
                });
            }
            return e;
        },
        errorMap() {
            return this.attempted ? { ...this.validationErrors, ...this.serverErrors } : { ...this.serverErrors };
        },
        errorList() {
            return [
                ...Object.entries(this.errorMap).map(([key, msg]) => ({ key, msg, field: true })),
                ...this.serverGeneral.map((msg, i) => ({ key: 'general.' + i, msg, field: false })),
            ];
        },
        formErrors() {
            return this.errorList.map(e => e.msg);
        },
    },
    watch: {
        form: {
            deep: true,
            handler() { if (Object.keys(this.serverErrors).length) this.serverErrors = {}; },
        },
        lines: {
            deep: true,
            handler() { if (Object.keys(this.serverErrors).length) this.serverErrors = {}; },
        },
        'form.email'() { this.queuePartnerCheck(); },
        'form.name'() { this.queuePartnerCheck(); },
        'form.surname'() { this.queuePartnerCheck(); },
        'form.phone'() { this.queuePartnerCheck(); },
        'form.payment_type'(val) {
            // Pay Now is always picked up / arranged directly with the seller.
            if (val === 'online_payment') this.form.delivery_type = 'self_delivery';
        },
        // Allowing out-of-stock lifts the qty caps; turning it off again clamps nothing
        // (validation shows the lines over stock instead).
    },
    mounted() {
        this.fetchRegions();
    },
    methods: {
        // ── data ──
        fetchProducts() {
            this.productsLoading = true;
            return axios.get('/custom_order/get_products')
                .then(r => { this.products = r.data; })
                .catch(() => {})
                .finally(() => { this.productsLoading = false; });
        },
        fetchRegions() {
            axios.get('/get_shiped_region/get_all_shiped_regions')
                .then(r => { this.regions = r.data; })
                .catch(() => {});
        },
        fetchOrganizations() {
            if (this.organizations.length) return;
            axios.get('/custom_order/get_organizations')
                .then(r => { this.organizations = r.data; })
                .catch(() => {});
        },
        queuePartnerCheck() {
            clearTimeout(this.partnerCheckTimeout);
            this.partnerCheckTimeout = setTimeout(() => this.checkPartnerDiscount(), 500);
        },
        checkPartnerDiscount() {
            if (!this.form.email && !this.form.phone && !(this.form.name && this.form.surname)) {
                this.partnerInfo = { discount: 0, organization_name: null };
                return;
            }
            axios.get('/custom_order/check_partner_discount', {
                params: {
                    email: this.form.email || null,
                    name: this.form.name || null,
                    surname: this.form.surname || null,
                    phone: this.form.phone || null,
                },
            })
                .then(r => {
                    this.partnerInfo = { discount: r.data.discount, organization_name: r.data.organization_name };
                    // Fill only what the staff member hasn't typed yet.
                    if (!this.form.email && r.data.email) this.form.email = r.data.email;
                    if (!this.form.name && r.data.name) this.form.name = r.data.name;
                    if (!this.form.surname && r.data.surname) this.form.surname = r.data.surname;
                    if (!this.form.phone && r.data.phone) this.form.phone = r.data.phone;
                })
                .catch(() => { this.partnerInfo = { discount: 0, organization_name: null }; });
        },

        // ── helpers ──
        img(file) { return '/images/product_option_img/' + encodeURIComponent(file); },
        money(v) { return (parseFloat(v) || 0).toFixed(2) + ' ₾'; },
        fmtPct(v) { return String(Math.round((parseFloat(v) || 0) * 100) / 100); },
        stockClass(q) { return q <= 0 ? 'is-none' : (q <= 3 ? 'is-low' : 'is-ok'); },
        stockText(q) { return q <= 0 ? this.$t('admin.orders.co.out_of_stock') : this.$t('admin.orders.co.in_stock', { count: q }); },
        productOf(line) { return this.productsById[line.product_id] || null; },
        productOptions(line) { const p = this.productOf(line); return p ? p.options : []; },
        productTitle(line) {
            const p = this.productOf(line);
            if (!p) return '—';
            return (this.$i18n.locale === 'ka' ? p.ka_title : p.title) || p.title || p.ka_title;
        },
        lineOption(line) {
            return line.product_option_id ? this.productOptions(line).find(o => o.id === line.product_option_id) || null : null;
        },
        lineImage(line) {
            const o = this.lineOption(line);
            if (o && o.image) return o.image;
            const p = this.productOf(line);
            return p ? p.image : null;
        },
        listPrice(line) { const o = this.lineOption(line); return o ? parseFloat(o.list_price) || 0 : 0; },
        unitPrice(line) {
            const o = this.lineOption(line);
            if (!o) return 0;
            const custom = num(line.unit_price);
            return custom !== null && custom >= 0 ? round2(custom) : round2(o.price);
        },
        hasCustomPrice(line) {
            const o = this.lineOption(line);
            return !!o && line.unit_price !== '' && round2(line.unit_price) !== round2(o.price);
        },
        linePct(line) {
            const list = this.listPrice(line);
            return list > 0 ? Math.max(0, (list - this.unitPrice(line)) / list * 100) : 0;
        },
        lineTotal(line) { return line.product_option_id ? round2(this.unitPrice(line) * (parseInt(line.quantity) || 0)) : 0; },
        // Stock left for this line (shared by every line with the same option).
        available(line) {
            const o = this.lineOption(line);
            if (!o) return 0;
            const others = this.lines.reduce((s, l) => s + (l !== line && l.product_option_id === o.id ? (parseInt(l.quantity) || 0) : 0), 0);
            return Math.max(0, (o.quantity || 0) - others);
        },
        // Not enough stock: the line is still sold, it just reserves no stock.
        isShort(line) {
            return !!line.product_option_id && (parseInt(line.quantity) || 0) > this.available(line);
        },
        newLine(product_id, option_id, extra = {}) {
            return { uid: ++uidSeq, product_id, product_option_id: option_id, quantity: 1, unit_price: '', price_input: null, pct_input: null, picking: false, ...extra };
        },
        flash(uid) {
            this.flashUid = uid;
            this.$nextTick(() => {
                const el = this.$refs.orderForm && this.$refs.orderForm.querySelector('[data-uid="' + uid + '"]');
                el && el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
            setTimeout(() => { if (this.flashUid === uid) this.flashUid = null; }, 900);
        },
        say(ok, text) {
            this.pickerMessage = { ok, text };
            clearTimeout(this.pickerMessageTimeout);
            this.pickerMessageTimeout = setTimeout(() => { this.pickerMessage = null; }, 3500);
        },

        // ── cart ──
        // From the catalog: same option already in the order → +1, else a new line.
        addOption(product, option) {
            const existing = this.lines.find(l => l.product_option_id === option.id);
            if (existing) {
                existing.quantity = (parseInt(existing.quantity) || 0) + 1;
                this.flash(existing.uid);
            } else {
                // A line of this product still waiting for its option takes it.
                const waiting = this.lines.find(l => l.product_id === product.id && !l.product_option_id);
                if (waiting) {
                    waiting.product_option_id = option.id;
                    waiting.picking = false;
                    this.flash(waiting.uid);
                } else {
                    const line = this.newLine(product.id, option.id);
                    this.lines.push(line);
                    this.flash(line.uid);
                }
            }
            this.say(true, this.$t('admin.orders.co.added_msg', { product: (this.$i18n.locale === 'ka' ? product.ka_title : product.title) || product.title, option: option.name }));
        },
        // "Add another option": a copy of the line's product with the option strip open.
        duplicateLine(index) {
            const src = this.lines[index];
            const line = this.newLine(src.product_id, null, { picking: true });
            this.lines.splice(index + 1, 0, line);
            this.flash(line.uid);
        },
        removeLine(index) {
            this.lines.splice(index, 1);
        },
        chooseOption(line, option) {
            const other = this.lines.find(l => l !== line && l.product_option_id === option.id);
            if (other) {
                // Already in the order: merge into that line.
                other.quantity = (parseInt(other.quantity) || 0) + (parseInt(line.quantity) || 1);
                this.lines.splice(this.lines.indexOf(line), 1);
                this.flash(other.uid);
                this.say(true, this.$t('admin.orders.co.merged_msg', { option: option.name }));
                return;
            }
            line.product_option_id = option.id;
            line.unit_price = '';
            line.picking = false;
        },
        onLinePriceInput(line, value) {
            line.price_input = value;
            line.unit_price = value === '' ? '' : value;
        },
        onLinePctInput(line, value) {
            line.pct_input = value;
            const list = this.listPrice(line);
            if (value === '' || !(list > 0)) { line.unit_price = ''; return; }
            const pct = Math.min(100, Math.max(0, parseFloat(value) || 0));
            line.unit_price = String(round2(list * (1 - pct / 100)));
        },
        resetLinePrice(line) {
            line.unit_price = '';
            line.price_input = null;
            line.pct_input = null;
        },

        // ── order discount ──
        onDiscountPctInput(value) {
            this.discount.mode = 'percent';
            this.discount.percent = value;
        },
        onOfferInput(value) {
            if (value === '') { this.resetDiscount(); return; }
            this.discount.mode = 'offer';
            this.discount.offer = value;
        },
        resetDiscount() {
            this.discount = { mode: 'auto', percent: '', offer: '' };
        },
        // Offer price = current total after discount, rounded down to whole lari.
        roundOffer() {
            const current = this.subtotal - this.discountAmount;
            const rounded = Math.floor(current);
            this.discount.mode = 'offer';
            this.discount.offer = String(rounded === current && rounded > 0 ? rounded - 1 : rounded);
        },

        // ── buyer ──
        setOrganization(on) {
            this.form.is_organization = on;
            if (on) this.fetchOrganizations();
        },
        queueOrgSearch(q) {
            clearTimeout(this.orgSearchTimeout);
            q = (q || '').trim();
            if (q.length < 2) { this.orgSuggestions = []; this.orgSuggestOpen = false; return; }
            this.orgSearchTimeout = setTimeout(() => {
                axios.get('/custom_order/search_organizations', { params: { q } })
                    .then(r => {
                        this.orgSuggestions = r.data || [];
                        this.orgSuggestOpen = this.orgSuggestions.length > 0;
                    })
                    .catch(() => { this.orgSuggestions = []; });
            }, 300);
        },
        closeOrgSuggest() {
            setTimeout(() => { this.orgSuggestOpen = false; }, 150);
        },
        // A returning company: its details, and the contact person where still empty.
        pickOrgSuggestion(o) {
            this.form.organization_name = o.organization_name || '';
            this.form.organization_code = o.organization_code || '';
            this.form.organization_address = o.organization_address || '';
            this.form.organization_bank_account = o.organization_bank_account || '';
            if (o.partner_organization_id && !this.form.partner_organization_id) this.form.partner_organization_id = o.partner_organization_id;
            if (!this.form.name && o.name) this.form.name = o.name;
            if (!this.form.surname && o.surname) this.form.surname = o.surname;
            if (!this.form.email && o.email) this.form.email = o.email;
            if (!this.form.phone && o.phone) this.form.phone = o.phone;
            this.orgSuggestOpen = false;
            this.orgSuggestions = [];
        },
        onPartnerOrgChange() {
            if (this.selectedOrg && !this.form.organization_name) this.form.organization_name = this.selectedOrg.name;
        },
        linkUser(u) {
            this.linkedUser = u;
            this.form.linked_user_id = u.id;
            if (!this.form.name && u.name) this.form.name = u.name;
            if (!this.form.surname && u.surname) this.form.surname = u.surname;
            if (!this.form.email && u.email) this.form.email = u.email;
            if (!this.form.phone && u.phone_number) this.form.phone = u.phone_number;
            if (!this.form.city && u.city) this.form.city = u.city;
            this.checkPartnerDiscount();
        },
        unlinkUser() {
            this.linkedUser = null;
            this.form.linked_user_id = null;
        },
        onDeliveryPriceInput(value) {
            this.form.delivery_price = value === '' ? null : parseFloat(value);
            this.form.delivery_price_manual = true;
        },
        resetDeliveryPrice() {
            this.form.delivery_price = null;
            this.form.delivery_price_manual = false;
        },

        // ── barcode (not in the loaded list) ──
        scanProduct(barcode) {
            this.scanLoading = true;
            axios.get(`/set_product/set_product_option/find_by_barcode/${encodeURIComponent(barcode)}`)
                .then(r => {
                    const { option: opt, product } = r.data;
                    let p = this.productsById[product.id];
                    if (!p) {
                        p = { id: product.id, title: product.title, ka_title: product.title, image: r.data.image || null, category: null, options: [] };
                        this.products.push(p);
                    }
                    let o = p.options.find(x => x.id === opt.id);
                    if (!o) {
                        o = {
                            id: opt.id, name: opt.name,
                            price: sale_price(opt), list_price: parseFloat(opt.price) || 0, discount: parseFloat(opt.discount) || 0,
                            quantity: r.data.quantity || 0, barcode: opt.barcode || barcode, image: r.data.image || null, images: [],
                        };
                        p.options.push(o);
                    }
                    this.addOption(p, o);
                })
                .catch(error => {
                    this.say(false, error.response?.data?.error || this.$t('admin.orders.barcode_not_found'));
                })
                .finally(() => {
                    this.scanLoading = false;
                    this.$refs.picker && this.$refs.picker.focus();
                });
        },

        // ── open / close ──
        show_modal() {
            this.showModal = true;
            this.submitted = false;
            this.matchedUsers = [];
            this.createdOrderId = null;
            this.clearErrors();
            // Fresh stock every time the modal opens.
            this.fetchProducts();
            this.$nextTick(() => this.$refs.picker && this.$refs.picker.focus());
        },
        closeModal() {
            if (!this.submitted && this.hasUnsavedChanges) {
                if (!confirm(this.$t('admin.orders.confirm_discard_unsaved'))) return;
            }
            this.showModal = false;
            this.resetForm();
        },
        newOrder() {
            this.resetForm();
            this.fetchProducts();
            this.$nextTick(() => this.$refs.picker && this.$refs.picker.focus());
        },
        resetForm() {
            this.form = emptyForm();
            this.lines = [];
            this.resetDiscount();
            this.create_production_task = false;
            this.submitted = false;
            this.submitting = false;
            this.matchedUsers = [];
            this.createdOrderId = null;
            this.createdTotal = null;
            this.withoutStock = [];
            this.partnerInfo = { discount: 0, organization_name: null };
            this.appliedDiscount = null;
            this.linkedUser = null;
            this.clearErrors();
            this.pickerMessage = null;
            this.exportingInvoice = false;
            this.exportError = null;
            this.invoiceLocale = 'ka';
        },

        // ── validation ──
        showFormErrors(...errors) {
            this.serverGeneral = errors;
            this.$nextTick(() => this.focusFirstError());
        },
        clearErrors() {
            this.attempted = false;
            this.serverErrors = {};
            this.serverGeneral = [];
        },
        validate(mode) {
            this.validationMode = mode;
            this.attempted = true;
            this.serverErrors = {};
            this.serverGeneral = [];
            const ok = Object.keys(this.validationErrors).length === 0;
            if (!ok) this.$nextTick(() => this.focusFirstError());
            return ok;
        },
        fieldClass(key, optional = false) {
            if (this.errorMap[key]) return 'is-invalid';
            if (!this.attempted) return '';
            if (optional && !(key === 'email' ? this.form.email : true)) return '';
            return 'is-valid';
        },
        err(key) { return this.errorMap[key] || ''; },
        rowHasError(uid) {
            const prefix = 'item.' + uid + '.';
            return Object.keys(this.errorMap).some(k => k.startsWith(prefix));
        },
        focusField(key) {
            const root = this.$refs.orderForm;
            if (!root) return;
            const el = root.querySelector('[data-field="' + key + '"]');
            if (!el) return;
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            if (typeof el.focus === 'function') el.focus({ preventScroll: true });
        },
        focusFirstError() {
            const first = this.errorList.find(e => e.field);
            if (first) this.focusField(first.key);
            else this.$refs.orderForm?.querySelector('.co-errors')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        },
        // Laravel validation keys → our field keys (line index → line uid).
        mapServerErrors(fieldErrors) {
            const mapped = {}, general = [];
            const fields = { quantity: 'qty', product_option_id: 'option', product_id: 'option', unit_price: 'price' };
            Object.entries(fieldErrors).forEach(([key, msgs]) => {
                const msg = [].concat(msgs)[0];
                let m;
                if (['name', 'surname', 'email', 'organization_name'].includes(key)) mapped[key] = msg;
                else if (key === 'region_id') mapped.region = msg;
                else if (key === 'discount_percent' || key === 'offer_total') mapped.discount = msg;
                else if (key === 'order_product_list') mapped.products = msg;
                else if ((m = key.match(/^order_product_list\.(\d+)\.(\w+)$/)) && fields[m[2]] && this.lines[m[1]]) {
                    mapped['item.' + this.lines[m[1]].uid + '.' + fields[m[2]]] = msg;
                } else general.push(msg);
            });
            return { mapped, general };
        },

        // ── submit ──
        payload() {
            const p = {
                ...this.form,
                order_product_list: this.lines.map(l => ({
                    product_id: l.product_id,
                    product_option_id: l.product_option_id,
                    quantity: parseInt(l.quantity) || 0,
                    unit_price: this.hasCustomPrice(l) ? round2(l.unit_price) : null,
                })),
                create_production_task: false,
                // Out-of-stock lines are sold without reserving stock.
                allow_out_of_stock: true,
            };
            if (this.discount.mode === 'percent') p.discount_percent = parseFloat(this.discount.percent) || 0;
            if (this.discount.mode === 'offer') p.offer_total = round2(this.discount.offer);
            if (!p.partner_organization_id) p.partner_organization_id = null;
            return p;
        },
        exportInvoice() {
            if (!this.validate('invoice')) return;

            this.exportingInvoice = true;
            this.exportError = null;
            axios.post('/custom_order/export_invoice_pdf', { ...this.payload(), locale: this.invoiceLocale }, { responseType: 'blob' })
                .then(response => {
                    const cd = response.headers['content-disposition'];
                    const filename = cd ? cd.split('filename=')[1].replace(/"/g, '') : 'invoice.pdf';
                    const url = window.URL.createObjectURL(new Blob([response.data]));
                    const link = document.createElement('a');
                    link.href = url;
                    link.setAttribute('download', filename);
                    document.body.appendChild(link);
                    link.click();
                    document.body.removeChild(link);
                    window.URL.revokeObjectURL(url);
                })
                .catch(() => { this.exportError = this.$t('admin.orders.failed_export_invoice'); })
                .finally(() => { this.exportingInvoice = false; });
        },
        submitOrder() {
            if (this.submitted || this.submitting) return;
            if (!this.validate('order')) return;

            this.submitting = true;
            axios.post('/custom_order/store', this.payload())
                .then(res => {
                    this.createdOrderId = res.data.order_id;
                    this.createdTotal = res.data.total ?? null;
                    this.withoutStock = res.data.without_stock || [];
                    this.matchedUsers = res.data.matched_users || [];
                    this.appliedDiscount = this.discount.mode === 'auto' ? (res.data.partner_discount || null) : null;
                    this.submitted = true;
                    this.$emit('orderAdded');
                })
                .catch(error => {
                    const data = error.response?.data || {};
                    if (data.errors) {
                        const { mapped, general } = this.mapServerErrors(data.errors);
                        this.serverErrors = mapped;
                        this.showFormErrors(...general);
                    } else if (data.code === 'below_min_order' || data.code === 'region_required') {
                        this.serverErrors = { region: data.error };
                        this.showFormErrors();
                    } else if (data.code === 'invalid_offer' || data.code === 'invalid_discount') {
                        this.serverErrors = { discount: data.error };
                        this.showFormErrors();
                    } else {
                        this.showFormErrors(data.error || data.message || this.$t('admin.orders.error_creating_order'));
                    }
                })
                .finally(() => { this.submitting = false; });
        },
    },
};
</script>

<style scoped>
/* Two panes on wide screens, each scrolling on its own; stacked on small ones. */
.co { display: grid; gap: 1.25rem; }
@media (min-width: 992px) {
    .co {
        grid-template-columns: minmax(0, 1.35fr) minmax(420px, 1fr);
        height: 100%;
        min-height: 0;
    }
    .co__pane { min-height: 0; overflow-y: auto; scrollbar-width: thin; }
    .co__catalog { padding-right: .5rem; }
    .co__order { padding-right: .35rem; }
}
.co__order { display: flex; flex-direction: column; gap: .9rem; }

.co__card {
    border: 1px solid var(--cg-line, #e3ded4);
    border-radius: var(--cg-r, 10px);
    background: var(--cg-surface, #fff);
    padding: .85rem 1rem;
}
.co__card.is-invalid { border-color: #dc3545; }
.co__card-head { display: flex; align-items: center; gap: .5rem; margin-bottom: .65rem; flex-wrap: wrap; }
.co__card-title { margin: 0; font-size: .95rem; font-weight: 700; display: flex; align-items: center; gap: .4rem; margin-right: auto; }
.co__card-title .fa { color: var(--cg-accent, #2d6a4f); }
.co__switch { display: inline-flex; align-items: center; gap: .35rem; margin: 0; cursor: pointer; }
.co__switch .form-check-input { margin: 0; }
.co__sub-title { font-size: .78rem; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: var(--cg-muted, #6b7280); margin: .8rem 0 .35rem; }
.co__org { background: var(--cg-accent-soft, #eef5f1); border-radius: 8px; padding: .65rem .75rem .1rem; margin-bottom: .6rem; }
.co-suggest {
    position: absolute; z-index: 20; left: calc(var(--bs-gutter-x, .5rem) * .5); right: calc(var(--bs-gutter-x, .5rem) * .5); top: 100%;
    background: #fff; border: 1px solid var(--cg-line, #e3ded4); border-radius: 8px; box-shadow: var(--cg-shadow, 0 6px 20px rgba(0,0,0,.12));
    max-height: 260px; overflow-y: auto; margin-top: 2px;
}
.co-suggest__head { font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; color: var(--cg-muted, #6b7280); padding: .4rem .65rem .2rem; }
.co-suggest__item { display: block; width: 100%; text-align: left; border: 0; background: none; padding: .4rem .65rem; font-size: .84rem; }
.co-suggest__item:hover { background: var(--cg-accent-soft, #eef5f1); }
.co__empty { text-align: center; color: var(--cg-muted, #6b7280); padding: 1.25rem .5rem; border: 1px dashed var(--cg-line, #e3ded4); border-radius: 8px; }
.co__empty .fa { font-size: 1.6rem; margin-bottom: .35rem; }

.co-field { display: flex; flex-direction: column; min-width: 0; }
.co-field__label { font-size: .75rem; color: var(--cg-muted, #6b7280); margin-bottom: .15rem; font-weight: 500; }
.form-control.is-custom { border-color: var(--cg-accent, #2d6a4f); background: var(--cg-accent-soft, #eef5f1); font-weight: 600; }

/* cart line */
.co-line { border: 1px solid var(--cg-line, #e3ded4); border-radius: 10px; padding: .6rem .7rem; margin-bottom: .55rem; transition: box-shadow .3s, border-color .3s; }
.co-line.is-invalid { border-color: #dc3545; }
.co-line.is-flash { border-color: var(--cg-accent, #2d6a4f); box-shadow: 0 0 0 3px rgba(var(--cg-accent-rgb, 45, 106, 79), .25); }
.co-line__main { display: flex; gap: .65rem; align-items: flex-start; }
.co-line__img {
    flex: 0 0 56px; width: 56px; height: 56px; border-radius: 8px; overflow: hidden;
    background: #f4f2ee; display: flex; align-items: center; justify-content: center; color: #b8b2a7; font-size: 1.3rem;
}
.co-line__img img { width: 100%; height: 100%; object-fit: cover; }
.co-line__info { flex: 1; min-width: 0; display: flex; flex-direction: column; align-items: flex-start; gap: .15rem; }
.co-line__title { font-weight: 600; line-height: 1.25; }
.co-line__option {
    border: 1px solid var(--cg-line, #e3ded4); background: #fff; border-radius: 6px;
    padding: .1rem .5rem; font-size: .82rem; display: inline-flex; gap: .4rem; align-items: center; cursor: pointer;
}
.co-line__option:hover { border-color: var(--cg-accent, #2d6a4f); }
.co-line__option.is-empty { border-style: dashed; color: var(--cg-accent, #2d6a4f); }
.co-line__option.is-invalid { border-color: #dc3545; color: #dc3545; }
.co-line__option .fa { font-size: .7rem; opacity: .7; }
.co-line__stock, .co-opt__stock { font-size: .72rem; font-weight: 500; }
.is-ok { color: #198754; }
.is-low { color: #b7791f; }
.is-none { color: #dc3545; }
.co-line__actions { display: flex; gap: .25rem; }
.co-line__price { display: grid; grid-template-columns: 118px 1fr 104px auto; gap: .5rem; margin-top: .55rem; align-items: end; }
@media (max-width: 575.98px) { .co-line__price { grid-template-columns: 1fr 1fr; } }
.co-qty .form-control { -moz-appearance: textfield; }
.co-qty .form-control::-webkit-inner-spin-button { -webkit-appearance: none; }
.co-line__total { display: flex; flex-direction: column; align-items: flex-end; white-space: nowrap; }
.co-line__total strong { font-size: 1rem; line-height: 31px; }
.co-line.is-short { border-color: #f0ad4e; background: #fffaf0; }
.co-line__short { font-size: .76rem; color: #8a5a00; margin-top: .3rem; }
.co-line__hint { font-size: .74rem; color: var(--cg-muted, #6b7280); margin-top: .3rem; }

.co-line__options { display: flex; gap: .45rem; overflow-x: auto; padding: .55rem 0 .25rem; scrollbar-width: thin; }
.co-opt {
    flex: 0 0 104px; display: flex; flex-direction: column; align-items: stretch; text-align: left;
    border: 1px solid var(--cg-line, #e3ded4); border-radius: 8px; background: #fff; padding: .3rem; cursor: pointer; position: relative;
}
.co-opt:hover:not(:disabled) { border-color: var(--cg-accent, #2d6a4f); }
.co-opt:disabled { opacity: .45; cursor: not-allowed; }
.co-opt.is-active { border-color: var(--cg-accent, #2d6a4f); box-shadow: 0 0 0 2px rgba(var(--cg-accent-rgb, 45, 106, 79), .3); }
.co-opt__img { aspect-ratio: 1 / 1; border-radius: 6px; overflow: hidden; background: #f4f2ee; display: flex; align-items: center; justify-content: center; color: #b8b2a7; }
.co-opt__img img { width: 100%; height: 100%; object-fit: cover; }
.co-opt__name { font-size: .76rem; font-weight: 600; line-height: 1.2; margin-top: .25rem; }
.co-opt__price { font-size: .76rem; color: var(--cg-accent, #2d6a4f); font-weight: 600; }
.co-opt__badge { position: absolute; top: .35rem; left: .35rem; background: var(--cg-accent, #2d6a4f); color: #fff; font-size: .65rem; border-radius: 999px; padding: 0 .4rem; }

/* price */
.co__row { display: flex; justify-content: space-between; gap: .75rem; padding: .2rem 0; }
.co__grand { border-top: 1px solid var(--cg-line, #e3ded4); margin-top: .4rem; padding-top: .55rem; font-weight: 700; font-size: 1.2rem; }
.co__delivery { max-width: 150px; }
.co__discount { background: #faf9f6; border: 1px solid var(--cg-line, #e3ded4); border-radius: 8px; padding: .6rem .7rem; margin: .45rem 0; }
.co__discount-head { display: flex; align-items: center; gap: .5rem; margin-bottom: .4rem; font-size: .88rem; }
.co__discount-fields { display: grid; grid-template-columns: 1fr auto 1fr; gap: .5rem; align-items: end; }
.co__discount-swap { color: var(--cg-muted, #6b7280); padding-bottom: .5rem; }
.co__quick { display: flex; flex-wrap: wrap; gap: .3rem; margin-top: .5rem; }
.opp-chip {
    border: 1px solid var(--cg-line, #e3ded4); background: #fff; border-radius: 999px;
    padding: .1rem .6rem; font-size: .78rem; cursor: pointer;
}
.opp-chip:hover:not(:disabled) { border-color: var(--cg-accent, #2d6a4f); }
.opp-chip.is-active { background: var(--cg-accent, #2d6a4f); border-color: var(--cg-accent, #2d6a4f); color: #fff; }
.opp-chip:disabled { opacity: .5; cursor: not-allowed; }

/* footer */
.co-foot { display: flex; flex-wrap: wrap; gap: .6rem; justify-content: flex-end; align-items: center; padding: .75rem 1.25rem; }
.co-foot__total { display: flex; align-items: baseline; gap: .6rem; margin-left: auto; }
.co-foot__total strong { font-size: 1.35rem; }
.co-foot__invoice { display: flex; gap: .35rem; align-items: center; }
.co-foot__invoice .form-select { width: auto; }

.co-done { text-align: center; max-width: 560px; margin: 3rem auto; }
.co-done__icon { font-size: 3rem; }
</style>
