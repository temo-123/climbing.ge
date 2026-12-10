<template>
    <!-- Used as the /climbing_wall_colculator page and, with `embedded`, inside a shop
         service page linked to it (services.link_type = 'wall_calculator'). -->
    <div class="wall-calculator" :class="{ 'wall-calculator--embedded': embedded }">

        <!-- Hero Header -->
        <div class="calc-hero">
            <div class="calc-hero-icon"><i class="fa fa-calculator"></i></div>
            <!-- the service page has its own h1 -->
            <component :is="embedded ? 'h2' : 'h1'" class="calc-title">{{ $t('shop.wall.title') }}</component>
            <p class="calc-subtitle">{{ $t('shop.wall.subtitle') }}</p>
        </div>

        <!-- Step Progress Bar -->
        <div class="calc-progress">
            <div class="cp-step" :class="{done: stepIndex > 0, active: stepIndex === 0}">
                <div class="cp-dot">
                    <i v-if="stepIndex > 0" class="fa fa-check"></i>
                    <span v-else>1</span>
                </div>
                <div class="cp-label">{{ $t('shop.wall.wall_type') }}</div>
            </div>
            <div class="cp-line" :class="{done: stepIndex > 0}"></div>
            <div class="cp-step" :class="{done: stepIndex > 1, active: stepIndex === 1}">
                <div class="cp-dot">
                    <i v-if="stepIndex > 1" class="fa fa-check"></i>
                    <span v-else>2</span>
                </div>
                <div class="cp-label">{{ $t('shop.wall.wall_dimensions') }}</div>
            </div>
            <div class="cp-line" :class="{done: stepIndex > 1}"></div>
            <div class="cp-step" :class="{done: total_price_sum > 0, active: stepIndex === 2}">
                <div class="cp-dot">
                    <i v-if="total_price_sum > 0" class="fa fa-check"></i>
                    <span v-else>3</span>
                </div>
                <div class="cp-label">{{ $t('shop.wall.add_options') }}</div>
            </div>
        </div>

        <div class="row calc-body">

            <!-- LEFT: Form -->
            <div class="col-md-4 calc-form-col" ref="formCol">

                <!-- Section 1: Wall Type Wizard (discipline -> structure -> sides) -->
                <div class="calc-section">
                    <div class="cs-head">
                        <span class="cs-num">1</span>
                        <h3 class="cs-title">{{ $t('shop.wall.wall_type') }}</h3>
                    </div>

                    <!-- Step 1a: discipline -->
                    <p class="cs-hint">{{ $t('shop.wall.discipline_help') }}</p>
                    <div class="wall-type-grid wall-type-grid-2">
                        <div v-for="(d, key) in coepicients.disciplines"
                             :key="key"
                             class="wt-card"
                             :class="{selected: discipline === key}"
                             @click="selectDiscipline(key)">
                            <div class="wt-icon"><i :class="d.icon"></i></div>
                            <div class="wt-name">{{ $t('shop.wall.discipline_name_' + key) }}</div>
                            <div class="wt-desc">{{ $t('shop.wall.discipline_desc_' + key) }}</div>
                            <div class="wt-check"><i class="fa fa-check-circle"></i></div>
                        </div>
                    </div>

                    <!-- Step 1b: construction style -->
                    <transition name="expand">
                        <div v-if="discipline" class="wizard-substep">
                            <p class="cs-hint wizard-substep-hint">{{ $t('shop.wall.structure_help') }}</p>
                            <div class="wall-type-grid">
                                <div v-for="(s, key) in coepicients.structures"
                                     :key="key"
                                     class="wt-card"
                                     :class="{selected: structure === key}"
                                     @click="selectStructure(key)">
                                    <div class="wt-icon"><i :class="s.icon"></i></div>
                                    <div class="wt-name">{{ $t('shop.wall.structure_name_' + key) }}</div>
                                    <div class="wt-desc">{{ $t('shop.wall.structure_desc_' + key) }}</div>
                                    <div class="wt-badge"
                                         :class="s.coepicient < 1 ? 'badge-green' : (s.coepicient > 1.2 ? 'badge-orange' : 'badge-blue')">
                                        ×{{ s.coepicient }}
                                    </div>
                                    <div class="wt-check"><i class="fa fa-check-circle"></i></div>
                                </div>
                            </div>
                        </div>
                    </transition>

                    <!-- Step 1c: number of climbing sides (stand-free only) -->
                    <transition name="expand">
                        <div v-if="isStandFreeStructure" class="wizard-substep">
                            <p class="cs-hint wizard-substep-hint">{{ $t('shop.wall.sides_help') }}</p>
                            <div class="sides-picker">
                                <button v-for="n in 4" :key="n" type="button"
                                        class="side-count-btn"
                                        :class="{selected: sides_count === n}"
                                        @click="selectSidesCount(n)">
                                    {{ n }}
                                </button>
                            </div>
                        </div>
                    </transition>

                    <transition name="fade">
                        <div v-if="disciplineAutoSwitched" class="info-chip wizard-reset-hint">
                            <i class="fa fa-info-circle"></i> {{ $t('shop.wall.discipline_auto_switch_hint') }}
                        </div>
                    </transition>
                </div>

                <!-- Section 2: Wall Dimensions -->
                <transition name="expand">
                <div class="calc-section" v-if="wizardComplete">
                    <div class="cs-head">
                        <span class="cs-num">2</span>
                        <h3 class="cs-title">{{ $t('shop.wall.wall_dimensions') }}</h3>
                        <button type="button" class="cs-reset-btn" @click="resetWallDimensions">
                            <i class="fa fa-undo"></i> {{ $t('shop.wall.reset_dimensions') }}
                        </button>
                    </div>

                    <div class="dim-row dim-row-height">
                        <div class="dim-field" :class="{highlighted: focused_dim === 'height'}">
                            <label><i class="fa fa-sort"></i> {{ $t('shop.wall.height') }}</label>
                            <div class="stepper">
                                <button type="button" :disabled="height <= minWallSize" @click="adjustWall('height', -0.5)">−</button>
                                <input type="number" :value="height" min="1.5" step="0.5"
                                       :placeholder="$t('shop.wall.height_placeholder')"
                                       @focus="focused_dim = 'height'"
                                       @blur="onDimBlur('height')"
                                       @input="e => setWallDim('height', e.target.value)">
                                <button type="button" @click="adjustWall('height', 0.5)">+</button>
                            </div>
                            <span class="dim-unit">m</span>
                        </div>
                    </div>

                    <!-- Side 1 -->
                    <div class="side-block">
                        <div class="side-block-label" v-if="sides_count > 1">{{ $t('shop.wall.side_label', { n: 1 }) }}</div>
                        <div class="dim-row dim-row-2">
                            <div class="dim-field" :class="{highlighted: focused_dim === 'width'}">
                                <label><i class="fa fa-arrows-h"></i> {{ $t('shop.wall.width') }}</label>
                                <div class="stepper">
                                    <button type="button" :disabled="width <= minWallSize" @click="adjustWall('width', -0.5)">−</button>
                                    <input type="number" :value="width" min="1.5" step="0.5"
                                           :placeholder="$t('shop.wall.width_placeholder')"
                                           @focus="focused_dim = 'width'"
                                           @blur="onDimBlur('width')"
                                           @input="e => setWallDim('width', e.target.value)">
                                    <button type="button" @click="adjustWall('width', 0.5)">+</button>
                                </div>
                                <span class="dim-unit">m</span>
                            </div>

                            <div class="dim-field" :class="{highlighted: focused_dim === 'depth'}">
                                <label><i class="fa fa-expand"></i> {{ $t('shop.wall.depth') }}</label>
                                <div class="stepper">
                                    <button type="button" @click="adjustWall('depth', -0.5)">−</button>
                                    <input type="number" :value="depth" min="0" step="0.5"
                                           :placeholder="$t('shop.wall.depth_placeholder')"
                                           @focus="focused_dim = 'depth'"
                                           @blur="focused_dim = null"
                                           @input="e => setWallDim('depth', e.target.value)">
                                    <button type="button" :disabled="maxOverhangDepth > 0 && depth >= maxOverhangDepth" @click="adjustWall('depth', 0.5)">+</button>
                                </div>
                                <span class="dim-unit">m</span>
                            </div>
                        </div>
                    </div>

                    <!-- Sides 2..N (stand-free, multi-side towers only) — width
                         always matches side 1 automatically (a symmetric tower
                         needs equal-width faces to close up cleanly; only each
                         face's own overhang depth varies), so only depth is
                         editable here. -->
                    <div class="side-block" v-for="i in (sides_count - 1)" :key="'side-' + i">
                        <div class="side-block-label">{{ $t('shop.wall.side_label', { n: i + 1 }) }}</div>
                        <div class="dim-row dim-row-sm">
                            <div class="dim-field">
                                <label><i class="fa fa-expand"></i> {{ $t('shop.wall.depth') }}</label>
                                <div class="stepper">
                                    <button type="button" @click="adjustExtraSide(i - 1, 'depth', -0.5)">−</button>
                                    <input type="number" :value="extra_sides[i - 1].depth" min="0" step="0.5"
                                           @input="e => setExtraSideDim(i - 1, 'depth', e.target.value)">
                                    <button type="button" @click="adjustExtraSide(i - 1, 'depth', 0.5)">+</button>
                                </div>
                                <span class="dim-unit">m</span>
                            </div>
                        </div>
                    </div>

                    <p class="depth-hint">{{ $t('shop.wall.depth_hint') }}</p>

                    <transition name="fade">
                        <div v-if="wall_square > 0" class="area-badge">
                            <i class="fa fa-th-large"></i>
                            {{ $t('shop.wall.wall_area') }}: <strong>{{ wall_square }} m²</strong>
                        </div>
                    </transition>

                    <transition name="fade">
                        <div v-if="wall_height_for_mat" class="info-chip">
                            <i class="fa fa-info-circle"></i> {{ $t('shop.wall.no_mat_hint') }}
                        </div>
                    </transition>
                </div>
                </transition>

                <!-- Belay rope note for sport climbing — mats don't apply there -->
                <transition name="fade">
                    <div v-if="isSportClimbing && wall_square > 0" class="info-chip">
                        <i class="fa fa-link"></i> {{ $t('shop.wall.rope_instead_of_mat_hint') }}
                    </div>
                </transition>

                <!-- Safety Mat (auto-shown for walls ≤ 5m, auto-calculated) -->
                <transition name="slide-down">
                    <div v-if="!isSportClimbing && !wall_height_for_mat && wall_square > 0" class="calc-section mat-section">
                        <div class="cs-head">
                            <span class="cs-num cs-sub"><i class="fa fa-shield"></i></span>
                            <h3 class="cs-title">{{ $t('shop.wall.mat_section_title') }}</h3>
                            <span class="auto-badge">{{ $t('shop.wall.auto_calculated') }}</span>
                        </div>

                        <div class="dim-row dim-row-sm">
                            <div class="dim-field">
                                <label>{{ $t('shop.wall.mat_height') }}</label>
                                <div class="stepper">
                                    <button type="button" @click="adjustMat('mat_height', -0.05)">−</button>
                                    <input type="number" :value="mat_height" min="0.05" :max="matMaxHeight" step="0.05"
                                           :placeholder="$t('shop.wall.mat_height_placeholder')"
                                           @input="e => setMatDim('mat_height', e.target.value)">
                                    <button type="button" :disabled="mat_height >= matMaxHeight" @click="adjustMat('mat_height', 0.05)">+</button>
                                </div>
                                <span class="dim-unit">m</span>
                            </div>

                            <!-- Only a single wall or a 2-sided (parallel) tower has a
                                 mat shape a single width can describe — a 3+ sided
                                 tower's mat is a ring sized off the tower's own radius,
                                 so the field is hidden rather than shown non-functional -->
                            <div class="dim-field" v-if="matWidthUsable">
                                <label>{{ $t('shop.wall.mat_width') }}</label>
                                <div class="stepper">
                                    <button type="button" @click="adjustMat('mat_width', -0.5)">−</button>
                                    <input type="number" :value="mat_width" min="0" step="0.5"
                                           :placeholder="$t('shop.wall.mat_width_placeholder')"
                                           @input="e => setMatDim('mat_width', e.target.value)">
                                    <button type="button" @click="adjustMat('mat_width', 0.5)">+</button>
                                </div>
                                <span class="dim-unit">m</span>
                            </div>

                            <div class="dim-field">
                                <label>{{ $t('shop.wall.mat_depth') }}</label>
                                <div class="stepper">
                                    <button type="button" @click="adjustMat('mat_depth', -0.1)">−</button>
                                    <input type="number" :value="mat_depth" min="0" step="0.1"
                                           :placeholder="$t('shop.wall.mat_depth_placeholder')"
                                           @input="e => setMatDim('mat_depth', e.target.value)">
                                    <button type="button" @click="adjustMat('mat_depth', 0.1)">+</button>
                                </div>
                                <span class="dim-unit">m</span>
                            </div>
                        </div>
                    </div>
                </transition>

                <!-- Section 3: Options -->
                <div class="calc-section">
                    <div class="cs-head">
                        <span class="cs-num">3</span>
                        <h3 class="cs-title">{{ $t('shop.wall.add_options') }}</h3>
                    </div>

                    <!-- Climbing Holds toggle -->
                    <div class="option-item">
                        <div class="option-left">
                            <div class="option-icon"><i class="fa fa-circle-o"></i></div>
                            <div>
                                <div class="option-label">{{ $t('shop.wall.add_holds') }}</div>
                                <div class="option-sub">{{ $t('shop.wall.per_hold', { price: coepicients.hold_midle_price.coepicient }) }}</div>
                            </div>
                        </div>
                        <label class="toggle">
                            <input type="checkbox" v-model="hold_include" @change="colculate_wall_price()">
                            <span class="toggle-track"><span class="toggle-thumb"></span></span>
                        </label>
                    </div>

                    <transition name="slide-down">
                        <div v-if="hold_include" class="holds-config">
                            <template v-if="wall_square > 0">
                                <div class="range-header">
                                    <span>{{ $t('shop.wall.holds_per_sqm') }}</span>
                                    <strong>{{ holds_quantyty_for_meter }} {{ $t('shop.wall.holds_per_unit') }}</strong>
                                </div>
                                <input type="range" class="styled-range" min="1" max="20"
                                       v-model.number="holds_quantyty_for_meter"
                                       @input="colculate_holds_price()">
                                <div class="holds-dots">
                                    <span v-for="n in 20" :key="n"
                                          class="hold-dot"
                                          :class="{active: n <= holds_quantyty_for_meter}"></span>
                                </div>
                                <div class="holds-stat">
                                    {{ $t('shop.wall.holds_total', { n: holds_total_quantity }) }} &middot; <strong>${{ holds_total_price }}</strong>
                                </div>
                                <div class="holds-cap-hint" v-if="maxHolesAvailable > 0">
                                    {{ $t('shop.wall.holds_capacity_hint', { available: maxHolesAvailable }) }}
                                    <span v-if="holds_total_quantity >= maxHolesAvailable" class="holds-cap-full">
                                        {{ $t('shop.wall.holds_capacity_full') }}
                                    </span>
                                </div>
                            </template>
                            <div v-else class="warn-chip">
                                <i class="fa fa-exclamation-triangle"></i>
                                {{ $t('shop.wall.enter_dimensions_first') }}
                            </div>
                        </div>
                    </transition>

                    <!-- VAT toggle -->
                    <div class="option-item">
                        <div class="option-left">
                            <div class="option-icon"><i class="fa fa-tag"></i></div>
                            <div>
                                <div class="option-label">{{ $t('shop.wall.include_vat', { vat: coepicients.vat.coepicient }) }}</div>
                                <div class="option-sub">{{ $t('shop.wall.vat_added', { vat: coepicients.vat.coepicient }) }}</div>
                            </div>
                        </div>
                        <label class="toggle">
                            <input type="checkbox" v-model="is_vat_include" @change="colculate_wall_price()">
                            <span class="toggle-track"><span class="toggle-thumb"></span></span>
                        </label>
                    </div>
                </div>

            </div>

            <!-- RIGHT: Live Price Panel -->
            <div class="col-md-8 calc-price-col" ref="priceCol">
                <div class="price-panel" :style="pricePanelStyle" ref="pricePanel">

                    <!-- 3D view sizing toggle -->
                    <div class="viz-toggle" v-if="wallViz">
                        <button type="button" class="sizing-toggle"
                                :class="{active: show_3d_sizing}" @click="show_3d_sizing = !show_3d_sizing">
                            <i class="fa fa-arrows-alt"></i> {{ $t('shop.wall.show_sizes_3d') }}
                        </button>
                    </div>

                    <!-- Wall Diagram: interactive 3D preview, falls back to SVG if WebGL is unavailable -->
                    <transition name="fade">
                        <div v-if="wallViz" class="wall-viz">
                            <WallViewer3D
                                v-if="!viewer3dFailed"
                                ref="wallViewer"
                                :width="width"
                                :height="height"
                                :depth="depth"
                                :discipline="discipline"
                                :structure="structure"
                                :sides-count="sides_count"
                                :extra-sides="extra_sides"
                                :mat-enabled="!isSportClimbing && !wall_height_for_mat && mat_price_sum > 0"
                                :mat-width="mat_width"
                                :mat-height="mat_height"
                                :show-dimensions="show_3d_sizing"
                                :mat-depth="mat_depth"
                                :holds-enabled="hold_include"
                                :holds-count="holds_total_quantity"
                                @failed="handleViewer3dFailed"
                            />
                            <template v-else>
                                <svg :viewBox="wallViz.viewBox" class="wall-svg" xmlns="http://www.w3.org/2000/svg">
                                    <!-- Top face -->
                                    <polygon v-if="wallViz.dOff > 0"
                                        :points="wallViz.topPoints"
                                        fill="rgba(74,144,217,0.18)" stroke="#4a90d9" stroke-width="1.2"/>
                                    <!-- Side face -->
                                    <polygon v-if="wallViz.dOff > 0"
                                        :points="wallViz.rightPoints"
                                        fill="rgba(74,144,217,0.12)" stroke="#4a90d9" stroke-width="1.2"/>
                                    <!-- Front face -->
                                    <rect :x="wallViz.ox" :y="wallViz.oy"
                                          :width="wallViz.fw" :height="wallViz.fh"
                                          fill="rgba(74,144,217,0.22)" stroke="#4a90d9" stroke-width="1.5" rx="1"/>
                                    <!-- Mat strip -->
                                    <rect v-if="!wall_height_for_mat && wallViz.fh > 12"
                                          :x="wallViz.ox" :y="wallViz.oy + wallViz.fh"
                                          :width="wallViz.fw" :height="Math.min(wallViz.fh * 0.07, 10)"
                                          fill="rgba(92,184,92,0.55)" stroke="#5cb85c" stroke-width="1"/>
                                    <!-- Width label -->
                                    <text :x="wallViz.ox + wallViz.fw / 2"
                                          :y="wallViz.oy + wallViz.fh + 20"
                                          text-anchor="middle" font-size="9" fill="#666">
                                        {{ wallViz.w }}m
                                    </text>
                                    <!-- Height label -->
                                    <text :x="wallViz.ox - 5"
                                          :y="wallViz.oy + wallViz.fh / 2"
                                          text-anchor="end" dominant-baseline="middle" font-size="9" fill="#666">
                                        {{ wallViz.h }}m
                                    </text>
                                    <!-- Depth label -->
                                    <text v-if="wallViz.d > 0 && wallViz.dOff > 8"
                                          :x="wallViz.ox + wallViz.fw + wallViz.dOff * 0.6"
                                          :y="wallViz.oy - wallViz.dOff * 0.5"
                                          font-size="9" fill="#666" dominant-baseline="middle">
                                        {{ wallViz.d }}m
                                    </text>
                                </svg>
                            </template>
                            <div class="viz-legend" v-if="!wall_height_for_mat && mat_price_sum > 0">
                                <span class="legend-dot wall-dot"></span> {{ $t('shop.wall.legend_wall') }}
                                <span class="legend-dot mat-dot"></span> {{ $t('shop.wall.legend_mat') }}
                            </div>
                        </div>
                    </transition>

                    <!-- Empty state -->
                    <div v-if="total_price_sum === 0 && !wallViz" class="price-empty">
                        <div class="pe-icon"><i class="fa fa-calculator"></i></div>
                        <p>{{ $t('shop.wall.fill_form') }}</p>
                    </div>

                    <!-- Price Summary -->
                    <transition name="fade">
                        <div v-if="total_price_sum > 0" class="price-summary">
                            <h4 class="ps-title">{{ $t('shop.wall.price_summary') }}</h4>

                            <div class="price-rows">
                                <template v-if="wall_price_sum > 0">
                                    <div class="pr-row">
                                        <div class="pr-info">
                                            <span class="pr-dot" style="background:#4a90d9"></span>
                                            {{ $t('shop.wall.base_price') }}
                                        </div>
                                        <span class="pr-val">${{ wall_price_sum }}</span>
                                    </div>
                                    <div class="pr-bar-wrap">
                                        <div class="pr-bar-fill" style="background:#4a90d9"
                                             :style="{width: pct(wall_price_sum)}"></div>
                                    </div>
                                </template>

                                <template v-if="!wall_height_for_mat && mat_price_sum > 0">
                                    <div class="pr-row">
                                        <div class="pr-info">
                                            <span class="pr-dot" style="background:#5cb85c"></span>
                                            {{ $t('shop.wall.mat_price') }}
                                        </div>
                                        <span class="pr-val">${{ mat_price_sum }}</span>
                                    </div>
                                    <div class="pr-bar-wrap">
                                        <div class="pr-bar-fill" style="background:#5cb85c"
                                             :style="{width: pct(mat_price_sum)}"></div>
                                    </div>
                                </template>

                                <template v-if="isSportClimbing && protection_price_sum > 0">
                                    <div class="pr-row">
                                        <div class="pr-info">
                                            <span class="pr-dot" style="background:#9c3b30"></span>
                                            {{ $t('shop.wall.protection_price') }}
                                        </div>
                                        <span class="pr-val">${{ protection_price_sum }}</span>
                                    </div>
                                    <div class="pr-bar-wrap">
                                        <div class="pr-bar-fill" style="background:#9c3b30"
                                             :style="{width: pct(protection_price_sum)}"></div>
                                    </div>
                                    <div class="pr-sub-hint">
                                        {{ $t('shop.wall.protection_hint', { anchors: protection_anchor_count, rope: protection_rope_length, anchor_price: coepicients.protection_anchor_price.coepicient, rope_price: coepicients.protection_rope_price.coepicient }) }}
                                    </div>
                                </template>

                                <template v-if="hold_include && holds_total_price > 0">
                                    <div class="pr-row">
                                        <div class="pr-info">
                                            <span class="pr-dot" style="background:#f0ad4e"></span>
                                            {{ $t('shop.wall.holds_price') }}
                                        </div>
                                        <span class="pr-val">${{ holds_total_price }}</span>
                                    </div>
                                    <div class="pr-bar-wrap">
                                        <div class="pr-bar-fill" style="background:#f0ad4e"
                                             :style="{width: pct(holds_total_price)}"></div>
                                    </div>
                                </template>

                                <template v-if="isStandFreeStructure && foundation_price_sum > 0">
                                    <div class="pr-row">
                                        <div class="pr-info">
                                            <span class="pr-dot" style="background:#8a6a2a"></span>
                                            {{ $t('shop.wall.foundation_price') }}
                                        </div>
                                        <span class="pr-val">${{ foundation_price_sum }}</span>
                                    </div>
                                    <div class="pr-bar-wrap">
                                        <div class="pr-bar-fill" style="background:#8a6a2a"
                                             :style="{width: pct(foundation_price_sum)}"></div>
                                    </div>
                                </template>

                                <template v-if="isOutdoorStructure && roof_price_sum > 0">
                                    <div class="pr-row">
                                        <div class="pr-info">
                                            <span class="pr-dot" style="background:#6f42c1"></span>
                                            {{ $t('shop.wall.roof_price') }}
                                        </div>
                                        <span class="pr-val">${{ roof_price_sum }}</span>
                                    </div>
                                    <div class="pr-bar-wrap">
                                        <div class="pr-bar-fill" style="background:#6f42c1"
                                             :style="{width: pct(roof_price_sum)}"></div>
                                    </div>
                                </template>

                                <template v-if="is_vat_include && vat_price > 0">
                                    <div class="pr-row">
                                        <div class="pr-info">
                                            <span class="pr-dot" style="background:#d9534f"></span>
                                            {{ $t('shop.wall.vat') }} ({{ coepicients.vat.coepicient }}%)
                                        </div>
                                        <span class="pr-val">${{ vat_price }}</span>
                                    </div>
                                    <div class="pr-bar-wrap">
                                        <div class="pr-bar-fill" style="background:#d9534f"
                                             :style="{width: pct(vat_price)}"></div>
                                    </div>
                                </template>
                            </div>

                            <div class="total-row">
                                <span class="total-label">{{ $t('shop.wall.total_price') }}</span>
                                <transition name="price-flash" mode="out-in">
                                    <span class="total-val" :key="total_price_sum">${{ total_price_sum }}</span>
                                </transition>
                            </div>

                            <!-- Admin-only: full construction PDF (3D renders +
                                 2D dimensioned drawings + pricing + materials) -->
                            <button v-if="$can('export', 'wall_calculator')" type="button"
                                    class="export-pdf-btn" :disabled="exportingPdf" @click="exportPdf">
                                <i class="fa" :class="exportingPdf ? 'fa-spinner fa-spin' : 'fa-file-pdf-o'"></i>
                                {{ exportingPdf ? $t('shop.wall.export_pdf_generating') : $t('shop.wall.export_pdf') }}
                            </button>
                        </div>
                    </transition>

                    <!-- Help Box: kept inside the pinned 3D/price panel itself
                         (not a sibling below it) so it stays reachable — a
                         truly fixed panel has no page scroll of its own to
                         carry a separate block down to. -->
                    <div class="help-box">
                        <div class="hb-head">
                            <i class="fa fa-question-circle"></i>
                            {{ $t('shop.wall.need_help') }}
                        </div>
                        <ul class="hb-list">
                            <li><i class="fa fa-check-circle"></i> {{ $t('shop.wall.help_dimensions') }}</li>
                            <li><i class="fa fa-check-circle"></i> {{ $t('shop.wall.help_mat') }}</li>
                            <li><i class="fa fa-check-circle"></i> {{ $t('shop.wall.help_holds', { hold_price: coepicients.hold_midle_price.coepicient }) }}</li>
                        </ul>
                    </div>
                </div>
            </div>

        </div>

        <!-- page meta only on its own page; the service page sets its own -->
        <metaData
            v-if="!embedded"
            :title="$t('shop.meta.climbing_wall_title')"
            :description="$t('shop.meta.climbing_wall_description')"
            :image="'/public/images/site_img/climbing_wall_img/wall.png'"
        />
    </div>
</template>

<script>
    import metaData from '../../../items/MetaDataComponent'
    import { coepicients_mixin } from './coepicients_mixin.js';
    import WallViewer3D from './viewer3d/WallViewer3D.vue';
    import { computeBoltHoleGrid } from './viewer3d/panelTexture.js';
    import { computeRopeAnchorXs } from './viewer3d/wallGeometryBuilder.js';
    import { WALL_CONSTRUCTION, computeMatThickness, computeMatSideMargin } from './wallConstructionConfig.js';

    export default {
        components: { metaData, WallViewer3D },
        mixins: [coepicients_mixin],
        props: {
            // inside another page (shop service page): h2 title, no page meta, no outer padding
            embedded: { type: Boolean, default: false },
        },
        data() {
            return {
                coepicients: coepicients_mixin.wall(),
                focused_dim: null,
                viewer3dFailed: false,
                wall_height_for_mat: false,
                hold_include: false,
                is_vat_include: false,
                vat_price: 0,
                width: 0,
                height: 0,
                depth: 0,
                wall_square: 0,
                mat_square: 0,
                mat_width: 0,
                mat_width_manual: false,
                mat_height: 0,
                mat_depth: 0,
                holds_quantyty_for_meter: 10,
                holds_total_quantity: 0,
                holds_total_price: 0,
                wall_price_sum: 0,
                mat_price_sum: 0,
                protection_anchor_count: 0,
                protection_rope_length: 0,
                protection_price_sum: 0,
                foundation_price_sum: 0,
                roof_price_sum: 0,
                total_price_sum: 0,
                show_3d_sizing: false, // CAD-style dimension overlay toggle for the 3D view
                discipline: '',
                structure: '',
                sides_count: 1,
                // Side 1 lives in width/depth above (unchanged, so the rest of the
                // pricing/3D plumbing didn't need touching); sides 2-4 for stand-free
                // multi-sided towers live here. `width` is never independently
                // entered — it's kept in sync with side 1's own width automatically
                // (see syncExtraSideWidths) so a symmetric tower's faces always
                // close up cleanly; only each side's own overhang `depth` varies.
                extra_sides: [
                    { width: 0, depth: 0 },
                    { width: 0, depth: 0 },
                    { width: 0, depth: 0 },
                ],
                disciplineAutoSwitched: false,
                pricePanelStyle: {},
                pricePanelRaf: null,
                exportingPdf: false,
            };
        },
        computed: {
            stepIndex() {
                if (!this.wizardComplete) return 0;
                if (this.wall_square === 0) return 1;
                return 2;
            },
            isBouldering() {
                return this.discipline === 'bouldering';
            },
            isSportClimbing() {
                return this.discipline === 'sport_climbing';
            },
            isStandFreeStructure() {
                return this.structure === 'standfree_indoor' || this.structure === 'standfree_outdoor';
            },
            isOutdoorStructure() {
                return this.structure === 'outdoor' || this.structure === 'standfree_outdoor';
            },
            wizardComplete() {
                if (!this.discipline || !this.structure) return false;
                return !this.isStandFreeStructure || this.sides_count > 0;
            },
            // Bouldering walls top out around BOULDER_MAX_HEIGHT — past that
            // height it reads as a lead/sport-climbing wall instead, and a wall
            // brought back under that height reads as bouldering again (see
            // setWallDim's own auto-switch). Height itself is never
            // hard-limited, only the discipline label follows it.
            heightTooTallForBoulder() {
                return (parseFloat(this.height) || 0) > WALL_CONSTRUCTION.BOULDER_MAX_HEIGHT;
            },
            minWallSize() {
                return WALL_CONSTRUCTION.MIN_WALL_SIZE;
            },
            matMaxHeight() {
                return WALL_CONSTRUCTION.MAT_MAX_THICKNESS;
            },
            // A single "mat width" only maps onto a real, straight-edged shape for
            // a single wall or a 2-sided (parallel, back-to-back) tower — see
            // WallViewer3D.vue's addTowerMat. A 3+ sided tower's mat is a ring
            // that wraps the whole polygon footprint, sized off the tower's own
            // radius instead of one editable width, so exposing this field there
            // would let the user set a number that can never actually apply.
            matWidthUsable() {
                return this.sides_count <= 2;
            },
            // Fixed, discipline-specific overhang caps — same limit for every
            // structure option and side count: a lead/sport climbing wall
            // never overhangs past 5m, a bouldering wall never past 3m,
            // regardless of the wall's own height. An angle-derived cap
            // (height * tan(some angle)) let a 3m bouldering wall reach an
            // absurd 5.2m of overhang — deeper than the wall is tall, reading
            // as a near-flat ceiling rather than a climbing wall.
            //
            // Multi-side towers get a SECOND, tighter cap on top of that: an
            // overhang reaching many multiples of the tower's own footprint
            // radius is exactly the "tiny tower, huge overhang" shape whose
            // corners twist adjacent faces into a self-crossing mess, however
            // the corner is triangulated — bounding depth to a multiple of the
            // tower's own radius keeps every corner's gap proportional to how
            // big the tower actually is. Tightened to keep the top reach at
            // most 2x the base radius.
            maxOverhangDepth() {
                if (!(this.height > 0) || !this.discipline) return 0;
                const disciplineCap = this.isBouldering
                    ? WALL_CONSTRUCTION.BOULDER_MAX_OVERHANG_DEPTH
                    : WALL_CONSTRUCTION.LEAD_MAX_OVERHANG_DEPTH;
                if (this.sides_count <= 1) return disciplineCap;

                const avgWidth = this.all_sides.reduce((sum, s) => sum + (parseFloat(s.width) || 0), 0)
                    / this.all_sides.length;
                const radius = this.sides_count === 2
                    ? Math.max(avgWidth * 0.04, 0.14)
                    : avgWidth / (2 * Math.tan(Math.PI / this.sides_count));
                const radiusCap = radius * WALL_CONSTRUCTION.TOWER_RADIUS_OVERHANG_RATIO;
                return Math.min(disciplineCap, radiusCap);
            },
            // Side 1 always lives in width/depth; sides 2-4 (stand-free multi-side
            // towers only) come from extra_sides. This is the single place both the
            // pricing methods and the 3D viewer read the full side list from.
            all_sides() {
                const sides = [{ width: this.width, depth: this.depth }];
                for (let i = 0; i < this.sides_count - 1; i++) {
                    sides.push({ width: this.extra_sides[i].width, depth: this.extra_sides[i].depth });
                }
                return sides;
            },
            // A wall only has so many actual bolt holes (real 21cm T-nut grid, same
            // formula the 3D view uses) — holds priced/rendered can never exceed that,
            // no matter what the density slider says. Summed across every side.
            maxHolesAvailable() {
                if (!(this.height > 0)) return 0;
                return this.all_sides.reduce((total, side) => {
                    const w = parseFloat(side.width) || 0;
                    if (w <= 0) return total;
                    const d = parseFloat(side.depth) || 0;
                    const slantLength = d > 0 ? Math.sqrt(this.height * this.height + d * d) : this.height;
                    return total + computeBoltHoleGrid(w, slantLength).length;
                }, 0);
            },
            wallViz() {
                const w = parseFloat(this.width) || 0;
                const h = parseFloat(this.height) || 0;
                const d = parseFloat(this.depth) || 0;
                if (w <= 0 && h <= 0) return null;

                const maxW = 120, maxH = 100;
                const scale = Math.max(Math.min(maxW / (w || 1), maxH / (h || 1)), 4);
                const fw = Math.max(w * scale, w > 0 ? 30 : 0);
                const fh = Math.max(h * scale, h > 0 ? 30 : 0);
                const dOff = d > 0 ? Math.min(d * scale * 0.38, 32) : 0;

                const padL = 32, padT = 18, padR = 14, padB = 28;
                const ox = padL;
                const oy = padT + dOff;
                const svgW = fw + dOff + padL + padR;
                const svgH = fh + dOff + padT + padB;

                return {
                    w, h, d, fw, fh, dOff, ox, oy,
                    viewBox: `0 0 ${svgW} ${svgH}`,
                    topPoints: `${ox},${oy} ${ox + fw},${oy} ${ox + fw + dOff},${padT} ${ox + dOff},${padT}`,
                    rightPoints: `${ox + fw},${oy} ${ox + fw + dOff},${padT} ${ox + fw + dOff},${padT + fh} ${ox + fw},${oy + fh}`,
                };
            },
        },
        mounted() {
            // Width/height/depth all start at 0 in data() — opening the page
            // showed a blank, priceless calculator until the user filled in
            // every field themselves. Seeding the same sane defaults the
            // Reset button already uses means there's a real wall (and a
            // real price) on screen immediately.
            this.resetWallDimensions();
            this.updatePricePanelPin();
            window.addEventListener('resize', this.updatePricePanelPin);
            window.addEventListener('scroll', this.onScrollForPricePanel, { passive: true });
        },
        beforeUnmount() {
            window.removeEventListener('resize', this.updatePricePanelPin);
            window.removeEventListener('scroll', this.onScrollForPricePanel);
            if (this.pricePanelRaf) cancelAnimationFrame(this.pricePanelRaf);
        },
        methods: {
            handleViewer3dFailed() {
                this.viewer3dFailed = true;
            },

            // Pins the price/3D panel to a fixed screen position instead of
            // relying on `position: sticky`, which depends on its own column
            // staying at least as tall as the panel — true whenever the form
            // column happens to be shorter (or CSS meant to force that, like a
            // flex `min-height: 0` fix, silently doesn't apply), the panel
            // runs out of room to "stick" and detaches, leaving a blank gap
            // where it used to be. A JS-measured `position: fixed` sidesteps
            // that container-height dependency entirely — the panel just
            // stays glued to the same screen coordinates regardless of how
            // tall either column's content is, while the form column scrolls
            // the page normally beside it.
            //
            // `position: fixed` is relative to the viewport, not to
            // `.calc-price-col`, so it has no built-in concept of "the column
            // has ended, stop floating here" — left unchecked it keeps
            // hovering over whatever comes after the calculator (the footer)
            // for the rest of the page. The natural fix is to detach into
            // `position: absolute` once the *form* column (the one with real
            // content) has scrolled past — but `.calc-price-col` itself can't
            // be used as that boundary: its only child is always taken out of
            // flow (fixed or absolute), so its own height/bottom edge
            // collapses to ~0 and is meaningless as a "container bottom" —
            // using it caused the panel to anchor to a point already above
            // the viewport the moment you scrolled, i.e. to vanish instantly.
            // Instead everything below is computed in scroll-independent
            // document coordinates (element offset + window.scrollY) anchored
            // to the form column's real bottom edge and the price column's
            // stable top edge, so the "container" being measured always has
            // genuine height regardless of the panel's own position scheme.
            updatePricePanelPin() {
                const col = this.$refs.priceCol;
                const formCol = this.$refs.formCol;
                const panel = this.$refs.pricePanel;
                if (!col || !formCol || !panel) return;
                if (window.innerWidth < 769) {
                    // Below the layout's own single-column breakpoint, the
                    // panel should just flow normally like everything else.
                    this.pricePanelStyle = {};
                    return;
                }

                const topOffset = 20;
                const scrollY = window.scrollY || window.pageYOffset || 0;
                const colRect = col.getBoundingClientRect();
                const formRect = formCol.getBoundingClientRect();
                const panelHeight = panel.offsetHeight;

                // Document-relative (scroll-independent) coordinates, so the
                // thresholds below stay correct no matter how far the page
                // has already been scrolled when this runs.
                const colDocTop = colRect.top + scrollY;
                const formDocBottom = formRect.bottom + scrollY;

                if (scrollY + topOffset < colDocTop) {
                    // Haven't scrolled up to the pin point yet — let the
                    // panel sit at its natural spot at the top of the column.
                    this.pricePanelStyle = {};
                    return;
                }

                if (scrollY + topOffset + panelHeight > formDocBottom) {
                    // A viewport-pinned panel would now reach past the end of
                    // the (taller) form column — anchor it to the price
                    // column's own top edge instead (stable regardless of the
                    // column's collapsed height), offset so the panel's
                    // bottom lines up with the form column's end. From here
                    // it scrolls away with the page instead of continuing to
                    // float over whatever follows (the footer).
                    this.pricePanelStyle = {
                        position: 'absolute',
                        top: (formDocBottom - colDocTop - panelHeight) + 'px',
                        left: '0px',
                        width: colRect.width + 'px',
                        maxHeight: 'calc(100vh - 40px)',
                        overflowY: 'auto',
                    };
                    return;
                }

                this.pricePanelStyle = {
                    position: 'fixed',
                    top: topOffset + 'px',
                    left: colRect.left + 'px',
                    width: colRect.width + 'px',
                    maxHeight: 'calc(100vh - 40px)',
                    overflowY: 'auto',
                };
            },

            // Scroll fires far more often than the layout actually needs to be
            // recomputed — rAF-throttle so we recalc at most once per frame.
            onScrollForPricePanel() {
                if (this.pricePanelRaf) return;
                this.pricePanelRaf = requestAnimationFrame(() => {
                    this.pricePanelRaf = null;
                    this.updatePricePanelPin();
                });
            },

            selectDiscipline(key) {
                const changed = this.discipline !== key;
                this.discipline = key;
                this.disciplineAutoSwitched = false;
                // Each discipline has its own sane starting size — switching
                // disciplines needs to land on the NEW one's default, not silently
                // keep whatever the previous discipline's dimensions happened to
                // be (e.g. selecting sport climbing first sets height to 6m; if
                // that carried over after switching to bouldering, which tops out
                // around 3m, the wall would still be priced/sized as if it were
                // an unusually tall bouldering wall).
                if (changed) {
                    const isSport = key === 'sport_climbing';
                    this.height = isSport ? 6 : 3;
                    this.width = 3;
                    this.depth = 0;
                    this.extra_sides.forEach((s) => { s.depth = 0; });
                }
                this.setWallDim('width', this.width);
                this.setWallDim('height', this.height);
            },

            // Resets every size field back to a sane starting point: height to
            // the discipline default, width/depth to the same values used
            // when a side is first activated — lets the user start sizing
            // over without re-picking discipline/structure from scratch.
            resetWallDimensions() {
                // The bare minimum wall size (1.5m) produces an unrealistically
                // tiny wall to start from — resets back to the same sane
                // discipline-based default selectDiscipline uses (sport climbing:
                // 6m tall, everything else: 3m), not the absolute floor.
                this.height = this.isSportClimbing ? 6 : 3;
                this.width = 3;
                this.depth = 0;
                this.extra_sides.forEach((s) => { s.depth = 0; });
                this.setWallDim('width', this.width);
                this.setWallDim('height', this.height);
            },

            selectStructure(key) {
                this.structure = key;
                const stillStandFree = key === 'standfree_indoor' || key === 'standfree_outdoor';
                if (!stillStandFree) this.sides_count = 1;
                this.colculate_wall_price();
            },

            selectSidesCount(n) {
                this.sides_count = n;
                // A manual mat_width belongs to the specific side-count it was set
                // under (see matWidthUsable) — carrying it across a side-count change
                // would either apply a stale number to a differently-shaped mat or
                // silently do nothing once hidden past 2 sides. Reset so the next
                // calculation starts from a fresh auto value either way.
                this.mat_width_manual = false;
                // Every side always matches side 1's own width automatically —
                // a symmetric tower needs equal-width faces to close up
                // cleanly. A freshly-added side just starts flat (depth 0)
                // rather than guessing it should copy side 1's own overhang.
                this.syncExtraSideWidths();
                // Adding/removing sides changes the tower's own radius (and so
                // maxOverhangDepth) — a depth that was fine for a 3-sided tower
                // can be illogical the moment it becomes a 4-sided one.
                this.clampAllDepthsToMax();
                this.colculate_wall_price();
            },

            // A visible toast when a size limit actually stops the user from
            // going further, instead of the value just silently snapping back
            // — makes clear it's a deliberate physical/geometric limit, not
            // the input ignoring them.
            alertSizeLimit(message) {
                this.$bus.$emit('toast', {
                    type: 'warning',
                    title: this.$t('shop.wall.size_limit_title'),
                    message,
                    duration: 4500,
                });
            },

            // maxOverhangDepth depends on height, sides_count, AND every side's
            // own width (through the tower's radius) — so a change to any of
            // those can shrink the allowed depth for every side, not just the
            // one field that was just edited. Called after each of those
            // changes rather than duplicating this clamp per-field.
            clampAllDepthsToMax() {
                const max = this.maxOverhangDepth;
                if (!(max > 0)) return;
                const capped = Math.round(max * 100) / 100;
                let clamped = false;
                if (this.depth > max) { this.depth = capped; clamped = true; }
                this.extra_sides.forEach((s) => {
                    if (s.depth > max) { s.depth = capped; clamped = true; }
                });
                if (clamped) {
                    this.alertSizeLimit(this.$t('shop.wall.depth_limit_alert', { max: capped }));
                }
            },

            // Extra sides only ever have their own `depth` set directly by the
            // user now — `width` is kept in sync with side 1 automatically
            // (see syncExtraSideWidths), never entered independently.
            setExtraSideDim(sideIndex, key, val) {
                const next = parseFloat(val) || 0;
                this.extra_sides[sideIndex][key] = next;
                if (key === 'depth') this.clampAllDepthsToMax();
                this.colculate_wall_price();
            },

            adjustExtraSide(sideIndex, key, delta) {
                const current = parseFloat(this.extra_sides[sideIndex][key]) || 0;
                const next = Math.max(0, parseFloat((current + delta).toFixed(2)));
                this.setExtraSideDim(sideIndex, key, next);
            },

            // A symmetric multi-side tower needs every face the same width to
            // close up cleanly (this is exactly what a custom, independently
            // adjustable per-side width required a whole irregular-polygon
            // corner-gap system to handle correctly) — far simpler to just
            // keep every extra side's width equal to side 1's automatically,
            // so that system is never needed in the first place. Called
            // whenever side 1's own width changes or a side is freshly added.
            syncExtraSideWidths() {
                this.extra_sides.forEach((s) => { s.width = this.width; });
            },

            onDimBlur(key) {
                this.focused_dim = null;
                if (this[key] > 0 && this[key] < WALL_CONSTRUCTION.MIN_WALL_SIZE) {
                    this.setWallDim(key, WALL_CONSTRUCTION.MIN_WALL_SIZE);
                    this.alertSizeLimit(this.$t('shop.wall.min_size_alert', { min: WALL_CONSTRUCTION.MIN_WALL_SIZE }));
                }
            },

            setWallDim(key, val) {
                this[key] = parseFloat(val) || 0;
                if (key === 'width') this.syncExtraSideWidths();
                if (key === 'width' || key === 'height' || key === 'depth') this.clampAllDepthsToMax();
                if (key === 'height') {
                    // Bouldering walls top out around 5m — past that height it's
                    // structurally a sport-climbing (lead) wall instead, and a wall
                    // brought back under that height reads as bouldering again.
                    // Auto-switching discipline to match keeps structure/sides/
                    // everything else the user already configured intact.
                    if (this.isBouldering && this.heightTooTallForBoulder) {
                        this.discipline = 'sport_climbing';
                        this.disciplineAutoSwitched = true;
                    } else if (this.isSportClimbing && !this.heightTooTallForBoulder) {
                        this.discipline = 'bouldering';
                        this.disciplineAutoSwitched = true;
                    }
                }
                if (this.height > WALL_CONSTRUCTION.BOULDER_MAX_HEIGHT) {
                    this.wall_height_for_mat = true;
                    this.mat_width = this.mat_height = this.mat_depth = 0;
                    this.mat_width_manual = false;
                    this.mat_price_sum = 0;
                } else {
                    this.wall_height_for_mat = false;
                }
                this.colculate_wall_price();
            },

            setMatDim(key, val) {
                let next = parseFloat(val) || 0;
                if (key === 'mat_height') next = Math.min(next, this.matMaxHeight);
                if (key === 'mat_width') this.mat_width_manual = true;
                this[key] = next;
                this.colculate_mat_price();
            },

            adjustWall(key, delta) {
                const floor = key === 'depth' ? 0 : WALL_CONSTRUCTION.MIN_WALL_SIZE;
                const next = Math.max(floor, parseFloat(((parseFloat(this[key]) || 0) + delta).toFixed(2)));
                this.setWallDim(key, next);
            },

            adjustMat(key, delta) {
                const next = Math.max(0, parseFloat(((parseFloat(this[key]) || 0) + delta).toFixed(3)));
                this.setMatDim(key, next);
            },

            pct(val) {
                const total = this.wall_price_sum + this.mat_price_sum + this.protection_price_sum + this.holds_total_price
                    + this.foundation_price_sum + this.roof_price_sum + this.vat_price;
                if (!total) return '0%';
                return Math.round((val / total) * 100) + '%';
            },

            // Stand-free strip footing — priced per linear meter of wall width
            // (one footing run under each side), not per square meter, since a
            // footing is a long narrow run rather than an area. Attached walls
            // (indoor/outdoor, not stand-free) lean on the existing building's
            // own foundation, so they're never priced here.
            colculate_foundation_price() {
                if (!this.isStandFreeStructure) {
                    this.foundation_price_sum = 0;
                    return;
                }
                const totalWidth = this.all_sides.reduce((sum, side) => sum + (parseFloat(side.width) || 0), 0);
                this.foundation_price_sum = Math.ceil(totalWidth * this.coepicients.foundation_price.coepicient);
            },

            // Any outdoor wall (attached or stand-free) needs weather cover overhead —
            // priced per m² of the wall's own footprint (width x height, not the
            // slant length wall_square uses, since a roof only needs to span the
            // wall's footprint, not its climbable surface area).
            colculate_roof_price() {
                if (!this.isOutdoorStructure) {
                    this.roof_price_sum = 0;
                    return;
                }
                const totalWidth = this.all_sides.reduce((sum, side) => sum + (parseFloat(side.width) || 0), 0);
                this.roof_price_sum = Math.ceil(totalWidth * this.height * this.coepicients.roof_price.coepicient);
            },

            // The holds density slider only needs to trigger a recalc —
            // colculate_total_price is the single place that actually derives
            // holds_total_quantity/price, so this and every other recalc path
            // (wall/mat/protection changes) can never drift onto two
            // different counts for the same configuration.
            colculate_holds_price() {
                this.colculate_total_price();
            },

            colculate_wall_price() {
                // `depth` is the overhang lean distance (how far the top sticks out past
                // vertical), not a structural footprint depth — so climbable surface area
                // is the slant length (Pythagorean) per side, summed across every side of
                // a stand-free multi-side tower (just 1 side for every other structure).
                this.wall_square = 0;
                if (this.height > 0) {
                    this.all_sides.forEach((side) => {
                        const w = parseFloat(side.width) || 0;
                        if (w <= 0) return;
                        const d = parseFloat(side.depth) || 0;
                        const slant_length = d > 0 ? Math.sqrt(this.height * this.height + d * d) : this.height;
                        this.wall_square += w * slant_length;
                    });
                }
                this.wall_price_sum = this.wall_square * this.coepicients.wall_squarenes_price.coepicient;

                if (this.discipline && this.coepicients.disciplines[this.discipline]) {
                    this.wall_price_sum = this.wall_price_sum * this.coepicients.disciplines[this.discipline].coepicient;
                }
                if (this.structure && this.coepicients.structures[this.structure]) {
                    this.wall_price_sum = this.wall_price_sum * this.coepicients.structures[this.structure].coepicient;
                }

                this.colculate_foundation_price();
                this.colculate_roof_price();

                // Sport climbing walls use ropes, not crash pads — never price a mat for them.
                if (this.isSportClimbing) {
                    this.mat_width = this.mat_height = this.mat_depth = 0;
                    this.mat_width_manual = false;
                    this.mat_price_sum = 0;
                    this.colculate_protection_price();
                } else {
                    this.protection_anchor_count = 0;
                    this.protection_rope_length = 0;
                    this.protection_price_sum = 0;
                    if (!this.wall_height_for_mat) {
                        this.colculate_mat_size();
                    } else {
                        this.colculate_total_price();
                    }
                }
            },

            // Lead-climbing protection hardware: one bolted anchor per belay-rope
            // line (the exact same line count/spacing the 3D viewer's own
            // addBelayAnchorSystem places, via computeRopeAnchorXs — so the price
            // always matches what's actually rendered), plus the rope itself.
            // A real rope run goes UP the climbing (slant) length to the anchor
            // and back DOWN to the belayer — double the wall's own height, not a
            // single strand — plus a margin for tie-in/handling slack (e.g. a
            // 10m wall needs 10*2 + 10% = 22m of rope per line, not just 10m).
            colculate_protection_price() {
                let anchors = 0;
                let ropeLength = 0;
                this.all_sides.forEach((side) => {
                    const w = parseFloat(side.width) || 0;
                    if (w <= 0) return;
                    const d = parseFloat(side.depth) || 0;
                    const slant = d > 0 ? Math.sqrt(this.height * this.height + d * d) : this.height;
                    const ropePerLine = slant * WALL_CONSTRUCTION.ROPE_LENGTH_MULTIPLIER * (1 + WALL_CONSTRUCTION.ROPE_LENGTH_MARGIN);
                    const lines = computeRopeAnchorXs(w).length;
                    anchors += lines;
                    ropeLength += lines * ropePerLine;
                });
                this.protection_anchor_count = anchors;
                this.protection_rope_length = Math.round(ropeLength * 100) / 100;
                this.protection_price_sum = Math.ceil(
                    anchors * this.coepicients.protection_anchor_price.coepicient
                    + ropeLength * this.coepicients.protection_rope_price.coepicient
                );
                this.colculate_total_price();
            },

            colculate_mat_size() {
                // One mat per side in the 3D view, but priced here as an aggregate: total
                // mat coverage scales with the combined width of every side (plus a real
                // matting-standard side margin of roughly half the wall's height on each
                // end), sized by whichever side overhangs the most (a bigger overhang
                // needs a deeper landing zone and a thicker pad stack).
                const totalWidth = this.all_sides.reduce((sum, side) => sum + (parseFloat(side.width) || 0), 0);
                const maxDepth = Math.max(0, ...this.all_sides.map((side) => parseFloat(side.depth) || 0));
                // A manually-entered mat_width only survives a wall-dimension change
                // where it can actually mean something (1 or 2 side walls, see
                // matWidthUsable) — otherwise it silently got overwritten right back
                // to the auto value the instant the user touched any wall field.
                if (!this.mat_width_manual || !this.matWidthUsable) {
                    this.mat_width = totalWidth + computeMatSideMargin(this.height) * 2;
                }

                if (maxDepth > 0 && this.height > 0) {
                    this.mat_depth = maxDepth + (maxDepth * WALL_CONSTRUCTION.MAT_DEPTH_MARGIN);
                } else if (this.height > 0) {
                    this.mat_depth = WALL_CONSTRUCTION.DEFAULT_MAT_DEPTH;
                }
                if (this.height > 0) {
                    this.mat_height = computeMatThickness(this.height);
                }
                this.mat_square = Math.ceil(this.mat_depth * this.mat_width);

                this.colculate_mat_price();
            },

            colculate_mat_price() {
                if (this.mat_depth > 0 && this.mat_width > 0 && this.mat_height > 0) {
                    this.mat_price_sum = (this.mat_depth * this.mat_width * this.mat_height) * this.coepicients.mat_squarenes_price.coepicient;
                } else if (this.mat_width > 0 && this.mat_height > 0) {
                    this.mat_price_sum = (this.mat_width * this.mat_height) * this.coepicients.mat_squarenes_price.coepicient;
                } else {
                    this.mat_price_sum = 0;
                }
                this.colculate_total_price();
            },

            colculate_total_price() {
                this.wall_price_sum = Math.ceil(this.wall_price_sum);
                this.mat_price_sum = Math.ceil(this.mat_price_sum);
                this.protection_price_sum = Math.ceil(this.protection_price_sum || 0);
                this.foundation_price_sum = Math.ceil(this.foundation_price_sum || 0);
                this.roof_price_sum = Math.ceil(this.roof_price_sum || 0);

                if (this.hold_include) {
                    this.holds_total_quantity = Math.min(Math.round(this.wall_square * this.holds_quantyty_for_meter), this.maxHolesAvailable);
                    this.holds_total_price = Math.ceil(this.holds_total_quantity * this.coepicients.hold_midle_price.coepicient);
                } else {
                    this.holds_total_quantity = 0;
                    this.holds_total_price = 0;
                }

                const subtotal = this.wall_price_sum + this.mat_price_sum + this.protection_price_sum + this.holds_total_price
                    + this.foundation_price_sum + this.roof_price_sum;

                if (this.is_vat_include) {
                    this.vat_price = Math.ceil(subtotal * (this.coepicients.vat.coepicient / 100));
                    this.total_price_sum = subtotal + this.vat_price;
                } else {
                    this.vat_price = 0;
                    this.total_price_sum = subtotal;
                }
            },

            // A real materials/quantities estimate for the PDF export — reuses
            // the SAME construction constants (stud spacing, sheet size, frame
            // member size, bolt-hole spacing) the 3D viewer's own geometry
            // builder is built from, so this isn't a rough guess independent
            // of what's actually rendered, it's an aggregate of the real
            // lumber/hardware that configuration would need.
            computeBillOfMaterials() {
                const sides = this.all_sides;
                const isTower = sides.length > 1;
                let totalSheets = 0;
                let studLinearMeters = 0;
                let railLinearMeters = 0;

                sides.forEach((side) => {
                    const w = parseFloat(side.width) || 0;
                    if (w <= 0) return;
                    const d = parseFloat(side.depth) || 0;
                    const slant = d > 0 ? Math.sqrt(this.height * this.height + d * d) : this.height;

                    totalSheets += (w * slant) / (WALL_CONSTRUCTION.SHEET_SIZE * WALL_CONSTRUCTION.SHEET_SIZE);

                    const studCount = Math.ceil(w / WALL_CONSTRUCTION.STUD_SPACING) + 1;
                    studLinearMeters += studCount * slant;

                    // Horizontal rails are skipped on tower sides in the 3D
                    // build too (every side's own full-width rail would
                    // otherwise converge and cross in the tower's shared
                    // hollow core) — matches addSupportFrame's own skipRails.
                    if (!isTower) {
                        const railCount = Math.ceil(slant / WALL_CONSTRUCTION.STUD_SPACING) + 1;
                        railLinearMeters += railCount * w;
                    }
                });

                const rows = [
                    {
                        item: this.$t('shop.wall.bom_plywood_sheets', { size: WALL_CONSTRUCTION.SHEET_SIZE }),
                        quantity: Math.ceil(totalSheets),
                        unit: this.$t('shop.wall.unit_sheets'),
                    },
                    {
                        item: this.$t('shop.wall.bom_frame_studs', { size: Math.round(WALL_CONSTRUCTION.FRAME_MEMBER_SIZE * 1000) }),
                        quantity: Math.ceil(studLinearMeters),
                        unit: this.$t('shop.wall.unit_linear_meters'),
                    },
                ];
                if (railLinearMeters > 0) {
                    rows.push({ item: this.$t('shop.wall.bom_frame_rails'), quantity: Math.ceil(railLinearMeters), unit: this.$t('shop.wall.unit_linear_meters') });
                }

                const holeGridTotal = sides.reduce((sum, side) => {
                    const w = parseFloat(side.width) || 0;
                    if (w <= 0) return sum;
                    const d = parseFloat(side.depth) || 0;
                    const slant = d > 0 ? Math.sqrt(this.height * this.height + d * d) : this.height;
                    return sum + computeBoltHoleGrid(w, slant).length;
                }, 0);
                rows.push({ item: this.$t('shop.wall.bom_bolt_holes'), quantity: holeGridTotal, unit: this.$t('shop.wall.unit_holes') });

                if (this.hold_include && this.holds_total_quantity > 0) {
                    rows.push({ item: this.$t('shop.wall.bom_holds'), quantity: this.holds_total_quantity, unit: this.$t('shop.wall.unit_holds') });
                }

                if (!this.wall_height_for_mat && this.mat_price_sum > 0 && this.mat_width > 0) {
                    rows.push({
                        item: this.$t('shop.wall.bom_safety_mat'),
                        quantity: 1,
                        unit: this.$t('shop.wall.bom_safety_mat_unit', { w: Math.round(this.mat_width), d: Math.round(this.mat_depth) }),
                    });
                }

                if (this.isSportClimbing && this.protection_anchor_count > 0) {
                    rows.push({ item: this.$t('shop.wall.bom_protection_anchors'), quantity: this.protection_anchor_count, unit: this.$t('shop.wall.unit_anchors') });
                    rows.push({ item: this.$t('shop.wall.bom_belay_rope'), quantity: this.protection_rope_length, unit: this.$t('shop.wall.unit_meters') });
                }

                const totalWidth = this.all_sides.reduce((sum, side) => sum + (parseFloat(side.width) || 0), 0);

                if (this.isStandFreeStructure && this.foundation_price_sum > 0) {
                    const foundationDepth = Math.round(this.height * this.coepicients.foundation_depth_ratio.coepicient * 100) / 100;
                    rows.push({
                        item: this.$t('shop.wall.bom_foundation', { depth: foundationDepth }),
                        quantity: Math.round(totalWidth * 100) / 100,
                        unit: this.$t('shop.wall.unit_linear_meters'),
                    });
                }

                if (this.isOutdoorStructure && this.roof_price_sum > 0) {
                    rows.push({
                        item: this.$t('shop.wall.bom_roof'),
                        quantity: Math.round(totalWidth * this.height * 100) / 100,
                        unit: this.$t('shop.wall.unit_sqm'),
                    });
                }

                return rows;
            },

            // Admin-only: captures the live 3D view from a few standard
            // angles, gathers the exact same configuration/pricing/materials
            // already computed for the on-screen calculator, and asks the
            // backend to render it all into one construction PDF. `axios`
            // here is the global instance bootstrap.js attaches to `window`
            // (same one every other component in this app already uses).
            async exportPdf() {
                if (this.exportingPdf) return;
                this.exportingPdf = true;
                try {
                    const snapshots = (this.$refs.wallViewer && this.$refs.wallViewer.captureSnapshots)
                        ? this.$refs.wallViewer.captureSnapshots()
                        : [];

                    const payload = {
                        width: this.width,
                        height: this.height,
                        depth: this.depth,
                        discipline: this.discipline,
                        structure: this.structure,
                        sides_count: this.sides_count,
                        extra_sides: this.extra_sides.slice(0, Math.max(this.sides_count - 1, 0)),
                        mat: (!this.isSportClimbing && !this.wall_height_for_mat && this.mat_price_sum > 0)
                            ? { width: this.mat_width, height: this.mat_height, depth: this.mat_depth }
                            : null,
                        holds_enabled: this.hold_include,
                        holds_count: this.holds_total_quantity,
                        rope_enabled: this.isSportClimbing,
                        price: {
                            wall_price_sum: this.wall_price_sum,
                            mat_price_sum: this.mat_price_sum,
                            protection_price_sum: this.protection_price_sum,
                            protection_anchor_count: this.protection_anchor_count,
                            protection_rope_length: this.protection_rope_length,
                            holds_total_price: this.holds_total_price,
                            foundation_price_sum: this.foundation_price_sum,
                            foundation_depth: this.isStandFreeStructure
                                ? Math.round(this.height * this.coepicients.foundation_depth_ratio.coepicient * 100) / 100
                                : 0,
                            roof_price_sum: this.roof_price_sum,
                            vat_price: this.vat_price,
                            vat_percent: this.coepicients.vat.coepicient,
                            total_price_sum: this.total_price_sum,
                        },
                        bill_of_materials: this.computeBillOfMaterials(),
                        snapshots,
                        // The live vue-i18n locale is the actual source of
                        // truth for what language this page is showing right
                        // now — read that directly instead of re-deriving it
                        // from localStorage (which mirrors it, but a step
                        // removed), so the PDF can never disagree with what's
                        // on screen when the export button is clicked.
                        locale: (this.$i18n && this.$i18n.locale) === 'ka' ? 'ka' : 'en',
                    };

                    const response = await axios.post('/set_wall_calculator/export_pdf', payload, { responseType: 'blob' });
                    const blob = new Blob([response.data], { type: 'application/pdf' });
                    const url = window.URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = url;
                    link.download = 'wall-configuration-' + Date.now() + '.pdf';
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.URL.revokeObjectURL(url);
                } catch (e) {
                    // The success path needs `responseType: 'blob'` for the PDF
                    // bytes, which means an ERROR response also arrives as a
                    // Blob (not parsed JSON) — read it back out as text so the
                    // real backend message (e.g. a validation error) shows up
                    // instead of a generic failure.
                    let message = this.$t('shop.wall.export_pdf_error');
                    if (e.response && e.response.data instanceof Blob) {
                        try {
                            const text = await e.response.data.text();
                            const parsed = JSON.parse(text);
                            if (parsed.message) message = parsed.message;
                        } catch (parseError) {
                            // Keep the generic message if the error body isn't JSON.
                        }
                    }
                    this.$bus.$emit('toast', {
                        type: 'danger',
                        title: this.$t('shop.wall.export_pdf_error_title'),
                        message,
                        duration: 5500,
                    });
                } finally {
                    this.exportingPdf = false;
                }
            },
        },
    }
</script>

<style scoped>
/* ── Variables ──────────────────────────────────────────── */
.wall-calculator {
    --primary: var(--cg-accent);
    --primary-light: rgba(74, 144, 217, 0.12);
    --success: #5cb85c;
    --warning: #f0ad4e;
    --danger: #d9534f;
    --radius: 10px;
    --shadow: 0 2px 12px rgba(0,0,0,0.08);
    /* max-width: 1100px; */
    margin: 0 auto;
    padding: 0 16px 60px;
}

/* ── Hero ───────────────────────────────────────────────── */
.calc-hero {
    text-align: center;
    padding: 40px 20px 30px;
}
.wall-calculator--embedded { padding: 0 0 40px; }
.wall-calculator--embedded .calc-hero { padding: 24px 0 20px; }
.calc-hero-icon {
    width: 64px; height: 64px;
    background: var(--primary);
    color: #fff;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 26px;
    margin-bottom: 14px;
    box-shadow: 0 4px 16px rgba(74,144,217,0.35);
}
.calc-title {
    font-size: 26px;
    font-weight: 700;
    color: #1a1a2e;
    margin: 0 0 8px;
}
.calc-subtitle {
    color: var(--cg-stone);
    font-size: 15px;
    margin: 0;
}

/* ── Progress Bar ───────────────────────────────────────── */
.calc-progress {
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 32px;
    max-width: 480px;
    padding: 0 16px;
}
.cp-step {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
}
.cp-dot {
    width: 34px; height: 34px;
    border-radius: 50%;
    border: 2px solid var(--cg-line);
    background: #fff;
    color: var(--cg-muted);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    font-weight: 600;
    transition: all 0.3s;
}
.cp-step.active .cp-dot {
    border-color: var(--primary);
    color: var(--primary);
    box-shadow: 0 0 0 4px rgba(74,144,217,0.15);
}
.cp-step.done .cp-dot {
    background: var(--primary);
    border-color: var(--primary);
    color: #fff;
}
.cp-label {
    font-size: 11px;
    color: var(--cg-muted);
    white-space: nowrap;
    transition: color 0.3s;
}
.cp-step.active .cp-label,
.cp-step.done .cp-label {
    color: var(--primary);
    font-weight: 600;
}
.cp-line {
    flex: 1;
    height: 2px;
    background: var(--cg-line);
    margin: 0 6px;
    margin-bottom: 18px;
    transition: background 0.3s;
}
.cp-line.done { background: var(--primary); }

/* ── Sections ───────────────────────────────────────────── */
.calc-body { margin-top: 0; }

/* The 3D/price panel's screen position is pinned via JS (updatePricePanelPin,
   applied through :style on .price-panel) rather than CSS `position: sticky`
   — sticky depends on its own column staying taller than the panel itself,
   which broke repeatedly (as the form grew with more wizard fields, or once
   a CSS flexbox min-height quirk silently defeated the workaround). A
   JS-measured `position: fixed` has no such dependency; .calc-price-col just
   needs to exist so its width/left can be measured, nothing else. */

.calc-section {
    background: #fff;
    border: 1px solid var(--cg-line);
    border-radius: var(--radius);
    padding: 18px 20px;
    margin-bottom: 14px;
    box-shadow: var(--shadow);
    transition: box-shadow 0.2s;
}
.calc-section:hover {
    box-shadow: 0 4px 18px rgba(0,0,0,0.11);
}
.mat-section {
    background: #f8fffe;
    border-color: #c3e6cb;
}

.cs-head {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
}
.cs-num {
    width: 28px; height: 28px;
    border-radius: 50%;
    background: var(--primary);
    color: #fff;
    font-size: 13px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.cs-sub {
    background: var(--success);
    font-size: 12px;
}
.cs-title {
    font-size: 16px;
    font-weight: 600;
    color: var(--cg-ink-2);
    margin: 0;
}
.cs-hint {
    color: var(--cg-muted);
    font-size: 13px;
    margin: 0 0 16px;
}
.auto-badge {
    background: #d4edda;
    color: #155724;
    font-size: 11px;
    padding: 2px 8px;
    border-radius: 12px;
    margin-left: auto;
    font-weight: 500;
}
.cs-reset-btn {
    margin-left: auto;
    background: none;
    border: 1px solid var(--cg-line);
    border-radius: 6px;
    padding: 4px 10px;
    font-size: 12px;
    font-weight: 600;
    color: var(--cg-muted);
    cursor: pointer;
    transition: all 0.15s;
    flex-shrink: 0;
}
.cs-reset-btn:hover {
    border-color: var(--danger);
    color: var(--danger);
    background: rgba(217,83,79,0.06);
}
.cs-reset-btn .fa { margin-right: 4px; }

/* ── Wall Type Wizard ───────────────────────────────────── */
.wizard-substep {
    margin-top: 14px;
    padding-top: 12px;
    border-top: 1px dashed var(--cg-line);
}
.wizard-substep-hint {
    margin-bottom: 8px;
}
.wizard-reset-hint {
    margin-top: 10px;
}
.sides-picker {
    display: flex;
    gap: 10px;
}
.side-count-btn {
    width: 48px;
    height: 48px;
    border-radius: 8px;
    border: 2px solid var(--cg-line);
    background: var(--cg-chalk);
    font-size: 18px;
    font-weight: 700;
    color: var(--cg-ink-2);
    cursor: pointer;
    transition: all 0.2s;
}
.side-count-btn:hover {
    border-color: var(--primary);
    background: var(--primary-light);
}
.side-count-btn.selected {
    border-color: var(--primary);
    background: var(--primary);
    color: #fff;
}
.side-block {
    margin-bottom: 10px;
    padding: 10px 12px 2px;
    background: var(--cg-chalk);
    border: 1px solid #eef1f4;
    border-radius: 8px;
}
.side-block-label {
    font-size: 12px;
    font-weight: 700;
    color: var(--primary);
    text-transform: uppercase;
    letter-spacing: 0.03em;
    margin-bottom: 6px;
}
/* ── Wall Type Cards ────────────────────────────────────── */
.wall-type-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 10px;
}
.wall-type-grid-2 {
    grid-template-columns: repeat(2, 1fr);
}
.wall-type-grid-2 .wt-icon {
    font-size: 30px;
}
.wall-type-grid-2 .wt-name {
    font-size: 13px;
}
.wt-card {
    border: 2px solid var(--cg-line);
    border-radius: 8px;
    padding: 14px 10px 10px;
    text-align: center;
    cursor: pointer;
    position: relative;
    transition: all 0.2s;
    background: var(--cg-chalk);
    user-select: none;
}
.wt-card:hover {
    border-color: var(--primary);
    background: var(--primary-light);
    transform: translateY(-2px);
    box-shadow: 0 4px 12px rgba(74,144,217,0.18);
}
.wt-card.selected {
    border-color: var(--primary);
    background: var(--primary-light);
    box-shadow: 0 0 0 3px rgba(74,144,217,0.2);
}
.wt-icon {
    font-size: 22px;
    color: var(--primary);
    margin-bottom: 7px;
}
.wt-name {
    font-size: 11px;
    font-weight: 600;
    color: var(--cg-ink-2);
    line-height: 1.3;
}
.wt-desc {
    font-size: 10px;
    color: var(--cg-muted);
    line-height: 1.35;
    margin-top: 4px;
}
.wt-badge {
    display: inline-block;
    font-size: 10px;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 10px;
    margin-top: 6px;
}
.badge-blue { background: #dbeafe; color: #1d4ed8; }
.badge-green { background: #dcfce7; color: #166534; }
.badge-orange { background: #fef3c7; color: #92400e; }
.wt-check {
    position: absolute;
    top: 7px;
    right: 8px;
    color: var(--primary);
    font-size: 14px;
    opacity: 0;
    transition: opacity 0.2s;
}
.wt-card.selected .wt-check { opacity: 1; }

/* ── Dimension Inputs ───────────────────────────────────── */
.dim-row {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}
.dim-row-sm { gap: 10px; }
/* Only ever holds a single .dim-field, so it doesn't need .dim-row's
   3-column split — must come AFTER `.dim-row` in source order, since with
   equal class specificity the later rule wins regardless of the order the
   classes are listed on the element (this used to be defined earlier in the
   file, so `.dim-row`'s 3-column template silently won anyway, squeezing the
   field into ~1/3 of its width — narrow enough that the stepper's number
   input had no room left to show its value at all). No `max-width` either:
   the field should read as a full-size input matching the width/depth
   fields below it, not a small capped box off to one side. */
.dim-row-height {
    grid-template-columns: 1fr;
    margin-bottom: 14px;
}

.dim-field {
    position: relative;
    min-width: 0;
    padding-bottom: 2px;
    border-radius: 6px;
    transition: background 0.15s;
}
.depth-hint {
    margin: 6px 0 0;
    font-size: 11.5px;
    color: var(--cg-muted);
    line-height: 1.4;
}
.dim-field.highlighted {
    background: rgba(74,144,217,0.05);
}
.dim-field label {
    font-size: 12px;
    font-weight: 600;
    color: var(--cg-stone);
    margin-bottom: 6px;
    display: block;
}
.stepper {
    display: flex;
    align-items: center;
    border: 1.5px solid #d0d7de;
    border-radius: 6px;
    overflow: hidden;
    transition: border-color 0.15s;
}
.dim-field.highlighted .stepper,
.stepper:focus-within {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(74,144,217,0.15);
}
.stepper button {
    width: 32px;
    min-width: 32px;
    height: 36px;
    border: none;
    background: #f6f8fa;
    color: var(--cg-stone);
    font-size: 16px;
    font-weight: 500;
    cursor: pointer;
    transition: background 0.15s, color 0.15s;
    display: flex;
    align-items: center;
    justify-content: center;
    line-height: 1;
}
.stepper button:hover {
    background: var(--primary);
    color: #fff;
}
.stepper input {
    flex: 1;
    min-width: 0;
    border: none;
    text-align: center;
    font-size: 14px;
    font-weight: 600;
    padding: 0 4px;
    height: 36px;
    outline: none;
    background: #fff;
    color: var(--cg-ink-2);
}
.stepper input::-webkit-inner-spin-button,
.stepper input::-webkit-outer-spin-button { -webkit-appearance: none; }
.dim-unit {
    display: block;
    font-size: 11px;
    color: var(--cg-muted);
    text-align: right;
    margin-top: 3px;
}

.area-badge {
    margin-top: 14px;
    display: inline-block;
    background: var(--cg-accent-soft);
    color: #1a6da3;
    padding: 6px 14px;
    border-radius: 20px;
    font-size: 13px;
    font-weight: 500;
}
.info-chip {
    margin-top: 12px;
    padding: 9px 14px;
    background: var(--cg-accent-soft);
    border-radius: 6px;
    font-size: 13px;
    color: #31708f;
}
.warn-chip {
    padding: 9px 14px;
    background: #fef8e7;
    border-radius: 6px;
    font-size: 13px;
    color: #856404;
}

/* ── Options / Toggles ──────────────────────────────────── */
.option-item {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 0;
    border-bottom: 1px solid var(--cg-chalk);
}
.option-item:last-child { border-bottom: none; }
.option-left {
    display: flex;
    align-items: center;
    gap: 12px;
}
.option-icon {
    width: 36px; height: 36px;
    border-radius: 8px;
    background: var(--primary-light);
    color: var(--primary);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 15px;
}
.option-label {
    font-size: 14px;
    font-weight: 600;
    color: var(--cg-ink-2);
}
.option-sub {
    font-size: 12px;
    color: var(--cg-muted);
    margin-top: 2px;
}

/* Toggle switch */
.toggle {
    position: relative;
    cursor: pointer;
}
.toggle input { position: absolute; opacity: 0; width: 0; }
.toggle-track {
    display: block;
    width: 44px;
    height: 24px;
    background: #d0d7de;
    border-radius: 12px;
    position: relative;
    transition: background 0.25s;
}
.toggle input:checked + .toggle-track { background: var(--primary); }
.toggle-thumb {
    position: absolute;
    top: 3px;
    left: 3px;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    background: #fff;
    box-shadow: 0 1px 4px rgba(0,0,0,0.2);
    transition: transform 0.25s;
}
.toggle input:checked + .toggle-track .toggle-thumb { transform: translateX(20px); }

/* Holds config */
.holds-config {
    padding: 16px;
    background: var(--cg-chalk);
    border-radius: 8px;
    margin-bottom: 6px;
}
.range-header {
    display: flex;
    justify-content: space-between;
    font-size: 13px;
    color: var(--cg-stone);
    margin-bottom: 10px;
}
.styled-range {
    width: 100%;
    height: 6px;
    border-radius: 3px;
    appearance: none;
    background: linear-gradient(to right, var(--primary) 0%, var(--primary) calc(var(--val, 50%)), var(--cg-line) calc(var(--val, 50%)));
    cursor: pointer;
    outline: none;
    margin-bottom: 12px;
}
.styled-range::-webkit-slider-thumb {
    appearance: none;
    width: 18px; height: 18px;
    border-radius: 50%;
    background: var(--primary);
    border: 2px solid #fff;
    box-shadow: 0 1px 5px rgba(0,0,0,0.2);
    cursor: grab;
}
.holds-dots {
    display: grid;
    grid-template-columns: repeat(20, 1fr);
    gap: 3px;
    margin-bottom: 10px;
}
.hold-dot {
    height: 10px;
    border-radius: 2px;
    background: var(--cg-line);
    transition: background 0.15s;
    display: block;
}
.hold-dot.active { background: var(--primary); }
.holds-stat {
    font-size: 13px;
    color: var(--cg-stone);
    text-align: center;
}
.holds-cap-hint {
    margin-top: 8px;
    font-size: 11.5px;
    color: var(--cg-muted);
    text-align: center;
    line-height: 1.4;
}
.holds-cap-full {
    display: inline-block;
    margin-left: 4px;
    color: #b94a48;
    font-weight: 600;
}

/* ── Price Panel ────────────────────────────────────────── */
/* `position: relative` gives the panel's "detached" state (see
   updatePricePanelPin) a stable anchor — its `top` offset is computed
   against this element's own top edge once the form column has scrolled
   past, regardless of this column's own (collapsed) height. */
.calc-price-col {
    position: relative;
}
/* Position/top/left/width/max-height/overflow are all set via the
   `pricePanelStyle` inline style (see updatePricePanelPin) so the panel stays
   pinned to a fixed screen position while the form scrolls the page normally
   beside it — only the panel's own visual styling lives here. `max-height` +
   `overflow-y` (applied inline) give the panel an internal scrollbar for the
   rare case its own content (3D viewer + price breakdown + help box) is
   taller than the viewport, so nothing inside it (the help box in
   particular) ends up unreachable below the fold. */
.price-panel {
    background: #fff;
    border: 1px solid var(--cg-line);
    border-radius: var(--radius);
    padding: 20px;
    box-shadow: var(--shadow);
    margin-bottom: 16px;
}

/* 3D / 2D toggle */
.viz-toggle {
    display: flex;
    gap: 6px;
    margin-bottom: 10px;
}
.viz-toggle button {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 7px 10px;
    font-size: 12px;
    font-weight: 600;
    color: var(--cg-stone);
    background: #f4f7fa;
    border: 1px solid var(--cg-line);
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.15s;
}
.viz-toggle button.active {
    color: #fff;
    background: var(--primary);
    border-color: var(--primary);
}
.viz-toggle button.sizing-toggle {
    flex: 0 0 auto;
}
.viz-toggle button.sizing-toggle.active {
    background: var(--success);
    border-color: var(--success);
}

/* Wall SVG */
.wall-viz {
    text-align: center;
    padding: 10px 0 8px;
    border-bottom: 1px solid var(--cg-chalk);
    margin-bottom: 16px;
}
.wall-svg {
    max-width: 220px;
    height: auto;
    display: inline-block;
}
.viz-legend {
    font-size: 11px;
    color: var(--cg-muted);
    display: flex;
    align-items: center;
    gap: 10px;
    justify-content: center;
    margin-top: 4px;
}
.legend-dot {
    width: 10px; height: 10px;
    border-radius: 2px;
    display: inline-block;
}
.wall-dot { background: rgba(74,144,217,0.55); }
.mat-dot { background: rgba(92,184,92,0.65); }

/* Empty state */
.price-empty {
    text-align: center;
    padding: 40px 20px;
    color: var(--cg-muted);
}
.pe-icon {
    font-size: 40px;
    margin-bottom: 12px;
    opacity: 0.4;
}
.pe-icon .fa { color: var(--primary); }
.price-empty p { font-size: 14px; }

/* Price breakdown */
.ps-title {
    font-size: 15px;
    font-weight: 700;
    color: var(--cg-ink-2);
    margin: 0 0 14px;
}
.price-rows { margin-bottom: 14px; }

.pr-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 13px;
    color: #444;
    padding: 5px 0 3px;
}
.pr-info {
    display: flex;
    align-items: center;
    gap: 7px;
}
.pr-dot {
    width: 10px; height: 10px;
    border-radius: 50%;
    flex-shrink: 0;
}
.pr-val {
    font-weight: 600;
    color: var(--cg-ink-2);
    white-space: nowrap;
}
.pr-bar-wrap {
    height: 4px;
    background: var(--cg-chalk);
    border-radius: 2px;
    margin-bottom: 8px;
    overflow: hidden;
}
.pr-bar-fill {
    height: 100%;
    border-radius: 2px;
    transition: width 0.4s cubic-bezier(0.25,0.46,0.45,0.94);
    min-width: 4px;
}
.pr-sub-hint {
    font-size: 10.5px;
    color: var(--cg-muted);
    margin: -4px 0 8px;
}

.total-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-top: 2px solid var(--cg-chalk);
    padding-top: 14px;
    margin-top: 6px;
}
.total-label {
    font-size: 15px;
    font-weight: 700;
    color: var(--cg-ink-2);
}
.total-val {
    font-size: 24px;
    font-weight: 800;
    color: var(--primary);
}

.export-pdf-btn {
    width: 100%;
    margin-top: 14px;
    padding: 11px 16px;
    background: #1a1a2e;
    color: #fff;
    border: none;
    border-radius: 8px;
    font-size: 13.5px;
    font-weight: 600;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: background 0.15s;
}
.export-pdf-btn:hover:not(:disabled) { background: #2c2c4a; }
.export-pdf-btn:disabled { opacity: 0.65; cursor: not-allowed; }

/* ── Help Box ───────────────────────────────────────────── */
.help-box {
    background: var(--cg-chalk);
    border: 1px solid var(--cg-line);
    border-radius: var(--radius);
    padding: 16px 20px;
    margin-top: 16px;
}
.hb-head {
    font-size: 14px;
    font-weight: 600;
    color: #31708f;
    margin-bottom: 10px;
}
.hb-head .fa { margin-right: 6px; }
.hb-list {
    list-style: none;
    padding: 0;
    margin: 0;
}
.hb-list li {
    font-size: 13px;
    color: var(--cg-stone);
    padding: 4px 0;
}
.hb-list .fa {
    color: var(--success);
    margin-right: 6px;
}

/* ── Transitions ────────────────────────────────────────── */
.fade-enter-active, .fade-leave-active { transition: opacity 0.25s; }
.fade-enter-from, .fade-leave-to { opacity: 0; }

.slide-down-enter-active { transition: all 0.3s ease; }
.slide-down-leave-active { transition: all 0.25s ease; }
.slide-down-enter-from { opacity: 0; transform: translateY(-10px); }
.slide-down-leave-to { opacity: 0; transform: translateY(-8px); }

.expand-enter-active { transition: all 0.3s ease; overflow: hidden; }
.expand-leave-active { transition: all 0.25s ease; overflow: hidden; }
.expand-enter-from { opacity: 0; max-height: 0; }
.expand-enter-to { opacity: 1; max-height: 200px; }
.expand-leave-to { opacity: 0; max-height: 0; }

.price-flash-enter-active {
    animation: price-up 0.22s ease;
}
@keyframes price-up {
    from { transform: translateY(-6px); opacity: 0; }
    to { transform: translateY(0); opacity: 1; }
}

/* ── Responsive ─────────────────────────────────────────── */
@media (max-width: 768px) {
    .wall-type-grid { grid-template-columns: repeat(2, 1fr); }
    .dim-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    /* Still only ever holds one field — keep it full-width rather than
       inheriting the 2-column split meant for the width/depth rows. */
    .dim-row-height { grid-template-columns: 1fr; }
    /* Below this breakpoint updatePricePanelPin() itself clears the inline
       pin style, so the panel just flows normally — nothing to override here. */
    .calc-title { font-size: 22px; }
}
@media (max-width: 480px) {
    .wall-type-grid { grid-template-columns: 1fr 1fr; }
    .dim-row { grid-template-columns: minmax(0, 1fr); }
    .calc-section { padding: 16px; }
}
</style>
