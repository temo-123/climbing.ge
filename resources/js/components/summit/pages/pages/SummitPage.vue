<template>
    <div>
        <div v-if="loading" class="h-recent-work">
            <div class="container text-center py-5">
                <i class="fa fa-spinner fa-spin fa-3x"></i>
            </div>
        </div>

        <div v-else-if="!summit" class="h-recent-work">
            <div class="container text-center py-5">
                <i class="fa fa-exclamation-circle fa-3x text-muted mb-3"></i>
                <h3>{{ $t('summit.summit_page.not_found') }}</h3>
                <router-link to="/summits/list" class="btn btn-primary main-btn">
                    <i class="fa fa-arrow-left"></i> {{ $t('summit.summit_page.back_to_list') }}
                </router-link>
            </div>
        </div>

        <div v-else>

            <!-- ── Hero ── -->
            <div class="h-recent-work">
                <div class="container">

                    <section class="cg-page-head cg-page-head--list cg-art-summit">
                        <span class="cg-page-head__icon"><i class="fa fa-flag-checkered" aria-hidden="true"></i></span>
                        <div class="cg-page-head__text">
                            <h1>{{ summit.title }}</h1>
                            <div v-if="summit.ka_title" class="cg-page-head__lead">{{ summit.ka_title }}</div>
                        </div>
                    </section>

                    <div class="text-center" style="margin-bottom:10px">
                        <share-button
                            :title="summit.title"
                            :text="summit.description"
                            content-type="summit"
                            :item-id="summit.id"
                        />
                    </div>

                    <div class="bar"><i class="fa fa-flag-checkered"></i></div>

                    <!-- Badges -->
                    <div class="text-center" style="margin-bottom:24px">
                        <span v-if="summit.height" class="label label-default summit-badge">
                            <i class="fa fa-arrow-up"></i> {{ summit.height }}m
                        </span>
                        <span v-if="summit.region" class="label label-default summit-badge">
                            <i class="fa fa-map-marker"></i> {{ summit.region.us_name }}
                        </span>
                        <span v-if="summit.latitude && summit.longitude" class="label label-default summit-badge">
                            <i class="fa fa-crosshairs"></i>
                            {{ parseFloat(summit.latitude).toFixed(4) }}°, {{ parseFloat(summit.longitude).toFixed(4) }}°
                        </span>
                        <a v-if="summit.latitude && summit.longitude"
                           :href="mapsUrl" target="_blank" rel="noopener"
                           class="label label-success summit-badge"
                           style="cursor:pointer; text-decoration:none">
                            <i class="fa fa-map"></i> {{ $t('summit.summit_page.google_maps') }}
                        </a>
                    </div>

                    <!-- Description -->
                    <div v-if="summit.description" class="row">
                        <div class="col-md-8 offset-md-2">
                            <p class="article_list_short_description" style="font-size:15px; line-height:1.8">
                                {{ summit.description }}
                            </p>
                        </div>
                    </div>

                    <!-- CTA -->
                    <div class="text-center" style="margin: 20px 0 10px">
                        <button @click="openAscentModal" class="btn btn-success btn-lg main-btn">
                            <i class="fa fa-flag-checkered"></i> {{ $t('summit.summit_page.record_ascent') }}
                        </button>
                        <button @click="openArchiveAscentModal" class="btn btn-light btn-lg" style="margin-left: 8px">
                            <i class="fa fa-archive"></i> {{ $t('summit.summit_page.add_archive_ascent') }}
                        </button>
                    </div>

                </div>
            </div>

            <!-- ── Stats row ── -->
            <div class="h-recent-work" v-if="!loadingAscents">
                <div class="container">
                    <div class="row summit-stats-row">
                        <div class="col-6 col-md-3">
                            <div class="summit-stat-card">
                                <i class="fa fa-flag-checkered summit-stat-icon"></i>
                                <div class="summit-stat-number">{{ allAscents.length }}</div>
                                <div class="summit-stat-label">{{ $t('summit.summit_page.ascents') }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="summit-stat-card">
                                <i class="fa fa-check-circle summit-stat-icon text-success"></i>
                                <div class="summit-stat-number">{{ gpsVerifiedCount }}</div>
                                <div class="summit-stat-label">{{ $t('summit.ascent_page.gps_verified') }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="summit-stat-card">
                                <i class="fa fa-users summit-stat-icon"></i>
                                <div class="summit-stat-number">{{ uniqueClimbersCount }}</div>
                                <div class="summit-stat-label">{{ $t('summit.summit_page.climbers') }}</div>
                            </div>
                        </div>
                        <div class="col-6 col-md-3">
                            <div class="summit-stat-card">
                                <i class="fa fa-calendar summit-stat-icon"></i>
                                <div class="summit-stat-number" style="font-size:1rem">{{ peakMonth }}</div>
                                <div class="summit-stat-label">{{ $t('summit.summit_page.peak_month') }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ── Routes ── -->
            <div class="h-recent-work" v-if="routes.length > 0">
                <div class="container">
                    <h2 class="index_h2" style="font-size:180%">
                        <i class="fa fa-road"></i> {{ $t('summit.summit_page.routes_title') }}
                    </h2>
                    <div class="row" style="margin-top:20px">
                        <div v-for="r in routes" :key="r.id" class="col-md-4 col-sm-6" style="margin-bottom:16px">
                            <div class="summit-route-card">
                                <span class="summit-route-name">{{ r.name }}</span>
                                <span v-if="r.grade" class="label label-success ms-1">{{ formatMountGrade(r.grade) }}</span>
                                <a v-if="r.url_title" :href="guideRouteUrl(r.url_title)" target="_blank" class="summit-route-link">
                                    <i class="fa fa-external-link"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ── Monthly activity chart ── -->
            <div class="h-recent-work" v-if="monthlyChartData.length > 0">
                <div class="container">
                    <h2 class="index_h2" style="font-size:180%">
                        <i class="fa fa-bar-chart"></i> {{ $t('summit.summit_page.activity_title') }}
                    </h2>
                    <div class="summit-chart" style="margin-top:20px">
                        <div v-for="bar in monthlyChartData" :key="bar.label" class="summit-chart-bar-wrap">
                            <div class="summit-chart-bar-outer">
                                <div class="summit-chart-bar-inner" :style="{ height: bar.pct + '%' }">
                                    <span class="summit-chart-count">{{ bar.count }}</span>
                                </div>
                            </div>
                            <div class="summit-chart-label">{{ bar.label }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ── Ascents + QR ── -->
            <div class="h-recent-work">
                <div class="container">
                    <div class="row">

                        <!-- Ascent list -->
                        <div class="col-md-8">
                            <h2 class="index_h2" style="font-size:180%">
                                <i class="fa fa-list"></i> {{ $t('summit.summit_page.ascents') }}
                                <span v-if="allAscents.length" class="badge text-bg-primary">{{ allAscents.length }}</span>
                            </h2>

                            <div v-if="loadingAscents" class="text-center py-4">
                                <i class="fa fa-spinner fa-spin fa-2x"></i>
                            </div>

                            <template v-else-if="allAscents.length > 0">
                                <!-- Year / Month filters -->
                                <div style="display:flex; flex-wrap:wrap; gap:10px; margin-bottom:16px; align-items:center;">
                                    <div>
                                        <select class="form-control" style="min-width:110px" v-model="filterYear" @change="onYearChange">
                                            <option :value="null">{{ $t('summit.summit_page.all_time') }}</option>
                                            <option v-for="y in availableYears" :key="y" :value="y">{{ y }}</option>
                                        </select>
                                    </div>
                                    <div v-if="filterYear !== null">
                                        <select class="form-control" style="min-width:120px" v-model.number="filterMonth">
                                            <option v-for="m in availableMonths" :key="m.value" :value="m.value">{{ m.label }}</option>
                                        </select>
                                    </div>
                                    <span class="text-muted small">{{ $t('summit.summit_page.ascents_count', { n: filteredAscents.length }) }}</span>
                                </div>

                                <div v-if="filteredAscents.length === 0" class="text-center py-4 text-muted">
                                    <i class="fa fa-flag fa-2x mb-2"></i>
                                    <p>{{ $t('summit.summit_page.no_ascents') }}</p>
                                </div>
                                <div v-else class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>{{ $t('summit.summit_page.climber') }}</th>
                                                <th>{{ $t('common.date') }}</th>
                                                <th>{{ $t('common.route') }}</th>
                                                <th>GPS</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <tr v-for="a in filteredAscents" :key="a.id"
                                                style="cursor:pointer"
                                                @click="openAscentDetail(a)">
                                                <td>
                                                    <img loading="lazy" decoding="async" v-if="a.photo" :src="'/public/images/summit_ascents_img/' + a.photo" class="summit-climber-avatar" />
                                                    <i v-else class="fa fa-user-circle summit-climber-avatar-placeholder"></i>
                                                    <a v-if="a.user_id" :href="climberProfileUrl(a.user_id)" @click.stop>
                                                        <strong>{{ a.name }} {{ a.surname }}</strong>
                                                    </a>
                                                    <strong v-else>{{ a.name }} {{ a.surname }}</strong>
                                                </td>
                                                <td class="text-muted small">{{ formatDate(a.ascent_date) }}</td>
                                                <td>
                                                    <span v-if="a.route_name">
                                                        {{ a.route_name }}
                                                        <span v-if="a.route_grade" class="label label-default ms-1">{{ a.route_grade }}</span>
                                                    </span>
                                                    <span v-else class="text-muted">—</span>
                                                </td>
                                                <td>
                                                    <!-- phones: icon only, so the table fits the screen -->
                                                    <span v-if="a.is_archive" class="label label-default" :title="$t('summit.ascent_page.archive_badge')">
                                                        <i class="fa fa-archive"></i><span class="d-none d-sm-inline"> {{ $t('summit.ascent_page.archive_badge') }}</span>
                                                    </span>
                                                    <span v-else-if="a.is_gps_validated" class="label label-success" :title="$t('summit.ascent_page.gps_verified')">
                                                        <i class="fa fa-check-circle"></i><span class="d-none d-sm-inline"> {{ $t('summit.ascent_page.gps_verified') }}</span>
                                                    </span>
                                                    <span v-else-if="!(a.track && a.track.verified)" class="text-muted">—</span>
                                                    <!-- the climber's GPS track (GPX / Strava) reached the summit -->
                                                    <span v-if="a.track && a.track.verified" class="label label-primary ms-1" :title="$t('summit.track.badge') + ': ' + (a.track.distance_m / 1000).toFixed(1) + ' km · ↑' + a.track.elevation_gain_m + ' m'">
                                                        <i class="fa fa-map-signs"></i><span class="d-none d-sm-inline"> {{ $t('summit.track.badge') }}</span>
                                                    </span>
                                                </td>
                                                <td class="text-end">
                                                    <i class="fa fa-chevron-right text-muted" style="font-size:11px"></i>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </template>

                            <div v-else class="text-center py-4 text-muted">
                                <i class="fa fa-flag fa-2x mb-2"></i>
                                <p>{{ $t('summit.summit_page.no_ascents') }}</p>
                            </div>
                        </div>

                        <!-- QR + top climbers sidebar -->
                        <div class="col-md-4">
                            <div class="portfolio-img" style="padding:20px; text-align:center">
                                <h4 class="text-muted text-uppercase" style="letter-spacing:.05em; font-size:12px; margin-bottom:16px">
                                    <i class="fa fa-qrcode"></i> {{ $t('summit.summit_page.scan_to_record') }}
                                </h4>
                                <div class="justify-content-center mb-3" style="text-align: center;">
                                    <qrcode-vue :value="ascentUrl" :size="160" level="H" render-as="svg" />
                                </div>
                                <p class="text-muted small">{{ $t('summit.summit_page.scan_instruction') }}</p>
                                <button @click="openAscentModal" class="btn btn-success w-100 main-btn">
                                    <i class="fa fa-flag"></i> {{ $t('summit.summit_page.record_ascent_short') }}
                                </button>
                            </div>

                            <!-- Top climbers -->
                            <div v-if="topClimbers.length > 0" style="margin-top:20px; padding:16px; background:#f9f9f9; border-radius:8px">
                                <h5 style="margin-top:0; margin-bottom:12px; font-size:13px; text-transform:uppercase; letter-spacing:.05em; color:#666">
                                    <i class="fa fa-trophy" style="color:#f0a500"></i> {{ $t('summit.summit_page.top_climbers') }}
                                </h5>
                                <div v-for="(c, i) in topClimbers" :key="i" class="summit-top-climber">
                                    <span class="summit-top-climber-rank">{{ i + 1 }}</span>
                                    <a v-if="c.user_id" :href="climberProfileUrl(c.user_id)" class="summit-top-climber-name">{{ c.name }}</a>
                                    <span v-else class="summit-top-climber-name">{{ c.name }}</span>
                                    <span class="summit-top-climber-count">{{ c.count }}×</span>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            <!-- ── Photo gallery: mosaic (newest first) — one big featured photo + even tiles,
                 caption on hover / always on touch, "+N" tile opens the rest in the lightbox ── -->
            <div class="h-recent-work" v-if="ascentPhotos.length > 0">
                <div class="container">
                    <h2 class="index_h2" style="font-size:180%">
                        <i class="fa fa-camera"></i> {{ $t('summit.summit_page.photos_title') }}
                    </h2>
                    <p class="summit-gallery-sub">{{ $t('summit.summit_page.photos_sub', { n: ascentPhotos.length }) }}</p>

                    <div class="summit-gallery" :class="galleryPhotos.length <= 4 ? 'summit-gallery--n' + galleryPhotos.length : null">
                        <button
                            v-for="(p, i) in galleryPhotos"
                            :key="p.id"
                            type="button"
                            class="summit-gallery__item cg-wm"
                            :class="{ 'is-featured': i === 0 && (galleryPhotos.length === 3 || galleryPhotos.length >= 5) }"
                            :aria-label="$t('summit.summit_page.open_photo', { name: p.name })"
                            @click="openPhotoLightbox(p)"
                        >
                            <img :loading="i < 3 ? 'eager' : 'lazy'" decoding="async" :src="'/public/images/summit_ascents_img/' + p.photo" :alt="p.name + ' ' + (p.surname || '')" />
                            <span class="summit-gallery__caption">
                                <span class="summit-gallery__avatar">{{ (p.name || '?').charAt(0) }}</span>
                                <span class="summit-gallery__who">
                                    <strong>{{ p.name }} {{ p.surname }}</strong>
                                    <small>{{ formatDate(p.ascent_date) }}</small>
                                </span>
                            </span>
                            <span class="summit-gallery__zoom" aria-hidden="true"><i class="fa fa-expand"></i></span>
                            <!-- last tile: how many more -->
                            <span v-if="i === galleryPhotos.length - 1 && morePhotos > 0" class="summit-gallery__more">
                                +{{ morePhotos }}<small>{{ $t('summit.summit_page.more_photos') }}</small>
                            </span>
                        </button>
                    </div>
                </div>
            </div>

        </div>

        <metaData
            v-if="summit"
            :title="$t('summit.summit_page.meta_title', { title: summit.title })"
            :description="summit.description || $t('summit.summit_page.meta_description')"
            :image="summit.image ? '/public/images/summit_img/' + summit.image : '/public/images/meta_img/mountain.jpg'"
        />

        <make-ascent-modal
            v-model="showAscentModal"
            :summit="summit"
            :archive="archiveAscent"
            @submitted="fetchAscents"
        />

        <ascent-detail-modal
            v-model="showAscentDetail"
            :ascent="selectedAscent"
        />

        <!-- Lightbox -->
        <div v-if="lightboxPhoto" class="summit-lightbox" @click="lightboxPhoto = null">
            <div
                class="summit-lightbox-inner"
                @click.stop
                @touchstart="handleLightboxTouchStart"
                @touchend="handleLightboxTouchEnd"
            >
                <span v-if="ascentPhotos.length > 1" class="summit-lightbox-counter">{{ lightboxIndex + 1 }} / {{ ascentPhotos.length }}</span>
                <span class="summit-lightbox-imgbox cg-wm"><img :key="lightboxPhoto.id" decoding="async" :src="'/public/images/summit_ascents_img/' + lightboxPhoto.photo" :alt="lightboxPhoto.name + ' ' + (lightboxPhoto.surname || '')" /></span>
                <div class="summit-lightbox-caption">
                    <span class="summit-gallery__avatar">{{ (lightboxPhoto.name || '?').charAt(0) }}</span>
                    <a v-if="lightboxPhoto.user_id" :href="climberProfileUrl(lightboxPhoto.user_id)" class="summit-lightbox-who">{{ lightboxPhoto.name }} {{ lightboxPhoto.surname }}</a>
                    <span v-else class="summit-lightbox-who">{{ lightboxPhoto.name }} {{ lightboxPhoto.surname }}</span>
                    <span class="summit-lightbox-date">{{ formatDate(lightboxPhoto.ascent_date) }}</span>
                </div>
                <!-- thumbnails -->
                <div v-if="ascentPhotos.length > 1" class="summit-lightbox-thumbs" ref="lightboxThumbs">
                    <button
                        v-for="(p, i) in ascentPhotos"
                        :key="'t' + p.id"
                        type="button"
                        class="summit-lightbox-thumb"
                        :class="{ 'is-active': i === lightboxIndex }"
                        :aria-label="$t('summit.summit_page.open_photo', { name: p.name })"
                        @click="openPhotoLightbox(p)"
                    >
                        <img loading="lazy" decoding="async" :src="'/public/images/summit_ascents_img/' + p.photo" alt="" />
                    </button>
                </div>
                <button class="summit-lightbox-close" @click="lightboxPhoto = null">
                    <i class="fa fa-times"></i>
                </button>
                <button
                    v-if="ascentPhotos.length > 1"
                    class="summit-lightbox-nav summit-lightbox-prev"
                    @click.stop="prevLightboxPhoto"
                    :aria-label="$t('global.slider.previous_slide')"
                >
                    <i class="fa fa-chevron-left"></i>
                </button>
                <button
                    v-if="ascentPhotos.length > 1"
                    class="summit-lightbox-nav summit-lightbox-next"
                    @click.stop="nextLightboxPhoto"
                    :aria-label="$t('global.slider.next_slide')"
                >
                    <i class="fa fa-chevron-right"></i>
                </button>
            </div>
        </div>
    </div>
</template>

<script>
import metaData from '../../items/MetaDataComponent.vue'
import QrcodeVue from 'qrcode.vue'
import MakeAscentModal from '../../items/Modals/MakeAscentModal.vue'
import AscentDetailModal from '../../items/Modals/AscentDetailModal.vue'
import { formatMountGrade } from '../../../../mixins/grade_chart_mixin.js'

// short month name (0-11) in the page language
const month_name = (i, lang) => new Date(2000, i, 1).toLocaleDateString(lang === 'ka' ? 'ka-GE' : 'en-GB', { month: 'short' })

export default {
    name: 'SummitPage',
    components: { metaData, QrcodeVue, MakeAscentModal, AscentDetailModal },
    data() {
        return {
            summit: null,
            loading: true,
            allAscents: [],
            loadingAscents: false,
            routes: [],
            showAscentModal: false,
            archiveAscent: false,
            selectedAscent: null,
            showAscentDetail: false,
            filterYear: null,
            filterMonth: null,
            lightboxPhoto: null,
            lightboxIndex: 0,
            touchStartX: 0,
            touchEndX: 0,
        }
    },
    computed: {
        mapsUrl() {
            if (!this.summit?.latitude || !this.summit?.longitude) return ''
            return `https://www.google.com/maps/dir/?api=1&destination=${this.summit.latitude},${this.summit.longitude}`
        },
        gpsVerifiedCount() {
            return this.allAscents.filter(a => a.is_gps_validated).length
        },
        uniqueClimbersCount() {
            // registered climbers by account, guests by name — two climbers who share a name stay separate
            const seen = new Set(this.allAscents.map(a => this.climber_key(a)))
            return seen.size
        },
        peakMonth() {
            if (!this.allAscents.length) return '—'
            const counts = {}
            this.allAscents.forEach(a => {
                if (!a.ascent_date) return
                const m = new Date(a.ascent_date).getMonth()
                if (!isNaN(m)) counts[m] = (counts[m] || 0) + 1
            })
            const peak = Object.entries(counts).sort((a, b) => b[1] - a[1])[0]
            return peak ? month_name(Number(peak[0]), this.$i18n.locale) : '—'
        },
        topClimbers() {
            const climbers = {}
            this.allAscents.forEach(a => {
                const key = this.climber_key(a)
                if (!climbers[key]) climbers[key] = { name: a.name + ' ' + a.surname, user_id: a.user_id || null, count: 0 }
                climbers[key].count++
            })
            return Object.values(climbers)
                .sort((a, b) => b.count - a.count)
                .slice(0, 5)
        },
        monthlyChartData() {
            if (!this.allAscents.length) return []
            const counts = {}
            this.allAscents.forEach(a => {
                if (!a.ascent_date) return
                const d = new Date(a.ascent_date)
                if (isNaN(d)) return
                const key = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
                counts[key] = (counts[key] || 0) + 1
            })
            const sorted = Object.entries(counts).sort((a, b) => a[0].localeCompare(b[0]))
            if (sorted.length < 2) return []
            const max = Math.max(...sorted.map(e => e[1]))
            return sorted.map(([key, count]) => {
                const [year, month] = key.split('-')
                return {
                    label: month_name(parseInt(month) - 1, this.$i18n.locale) + ' ' + year.slice(2),
                    count,
                    pct: Math.round((count / max) * 100),
                }
            })
        },
        // every ascent photo (lightbox + thumbnails); the mosaic shows the first ones
        ascentPhotos() {
            return this.allAscents.filter(a => a.photo)
        },
        // tile counts that always fill whole rows (featured 2×2 + 4 or 8 tiles); the rest is "+N"
        galleryPhotos() {
            const n = this.ascentPhotos.length
            return this.ascentPhotos.slice(0, n <= 4 ? n : (n < 9 ? 5 : 9))
        },
        morePhotos() {
            return this.ascentPhotos.length - this.galleryPhotos.length
        },
        availableYears() {
            const years = [...new Set(
                this.allAscents
                    .filter(a => a.ascent_date)
                    .map(a => new Date(a.ascent_date).getFullYear())
                    .filter(y => !isNaN(y))
            )]
            return years.sort((a, b) => b - a)
        },
        availableMonths() {
            if (!this.filterYear) return []
            const months = [...new Set(
                this.allAscents
                    .filter(a => a.ascent_date && new Date(a.ascent_date).getFullYear() === this.filterYear)
                    .map(a => new Date(a.ascent_date).getMonth() + 1)
            )].sort((a, b) => b - a)
            return months.map(m => ({ value: m, label: month_name(m - 1, this.$i18n.locale) }))
        },
        filteredAscents() {
            if (this.filterYear === null) return this.allAscents
            return this.allAscents.filter(a => {
                if (!a.ascent_date) return false
                const d = new Date(a.ascent_date)
                return d.getFullYear() === this.filterYear && (d.getMonth() + 1) === this.filterMonth
            })
        },
        ascentUrl() {
            const ssh = process.env.MIX_APP_SSH || 'http://'
            const summitHost = process.env.MIX_SUMMIT_URL || ''
            const base = ssh + summitHost
            return `${base}/summit/${this.summit?.url_title}?make_ascent=${this.summit?.id}`
        },
    },
    watch: {
        '$route.query.make_ascent'(val) {
            if (val !== undefined && this.summit) {
                this.archiveAscent = false
                this.showAscentModal = true
            }
        },
        showAscentModal(val) {
            if (!val && 'make_ascent' in this.$route.query) {
                this.$router.replace({ query: {} })
            }
        },
    },
    mounted() {
        this.fetchSummit()
        window.addEventListener('keydown', this.handleLightboxKeydown)
    },
    beforeUnmount() {
        window.removeEventListener('keydown', this.handleLightboxKeydown)
    },
    methods: {
        formatMountGrade,
        fetchSummit() {
            this.loading = true
            axios.get(`summit/show/${this.$route.params.url_title}`)
                .then(r => {
                    this.summit = r.data
                    this.fetchAscents()
                    this.fetchRoutes()
                    if ('make_ascent' in this.$route.query) {
                        this.showAscentModal = true
                    }
                    if (this.$gtag && this.summit?.id) {
                        this.$gtag.event('select_content', {
                            content_type: 'summit',
                            item_id: String(this.summit.id),
                        })
                    }
                })
                .catch(() => { this.summit = null })
                .finally(() => { this.loading = false })
        },
        fetchRoutes() {
            if (!this.summit) return
            axios.get(`summit/routes/${this.summit.id}`)
                .then(r => { this.routes = r.data || [] })
                .catch(() => {})
        },
        openArchiveAscentModal() {
            this.archiveAscent = true
            this.showAscentModal = true
        },
        openAscentModal() {
            this.archiveAscent = false
            this.showAscentModal = true
            if (!('make_ascent' in this.$route.query)) {
                this.$router.replace({ query: { ...this.$route.query, make_ascent: this.summit.id } })
            }
        },
        openAscentDetail(ascent) {
            this.selectedAscent = ascent
            this.showAscentDetail = true
        },
        openPhotoLightbox(photo) {
            this.lightboxPhoto = photo
            this.lightboxIndex = this.ascentPhotos.findIndex(p => p.id === photo.id)
            // keep the active thumbnail in view
            this.$nextTick(() => {
                const strip = this.$refs.lightboxThumbs
                const el = strip && strip.children[this.lightboxIndex]
                if (el && el.scrollIntoView) el.scrollIntoView({ block: 'nearest', inline: 'center', behavior: 'smooth' })
            })
        },
        nextLightboxPhoto() {
            if (!this.ascentPhotos.length) return
            this.lightboxIndex = (this.lightboxIndex + 1) % this.ascentPhotos.length
            this.lightboxPhoto = this.ascentPhotos[this.lightboxIndex]
        },
        prevLightboxPhoto() {
            if (!this.ascentPhotos.length) return
            this.lightboxIndex = (this.lightboxIndex - 1 + this.ascentPhotos.length) % this.ascentPhotos.length
            this.lightboxPhoto = this.ascentPhotos[this.lightboxIndex]
        },
        handleLightboxKeydown(e) {
            if (!this.lightboxPhoto) return
            if (e.key === 'ArrowRight') this.nextLightboxPhoto()
            else if (e.key === 'ArrowLeft') this.prevLightboxPhoto()
            else if (e.key === 'Escape') this.lightboxPhoto = null
        },
        handleLightboxTouchStart(e) {
            this.touchStartX = e.changedTouches[0].screenX
        },
        handleLightboxTouchEnd(e) {
            this.touchEndX = e.changedTouches[0].screenX
            const diff = this.touchStartX - this.touchEndX
            if (Math.abs(diff) > 40) {
                diff > 0 ? this.nextLightboxPhoto() : this.prevLightboxPhoto()
            }
        },
        fetchAscents() {
            if (!this.summit) return
            this.loadingAscents = true
            axios.get(`summit/ascents/${this.summit.url_title}`)
                .then(r => {
                    this.allAscents = r.data.ascents || []
                    this.setSmartDefaults()
                })
                .catch(() => {})
                .finally(() => { this.loadingAscents = false })
        },
        setSmartDefaults() {
            const valid = this.allAscents.filter(a => a.ascent_date && !isNaN(new Date(a.ascent_date)))
            if (!valid.length) return

            const now = new Date()
            const curYear  = now.getFullYear()
            const curMonth = now.getMonth() + 1

            const hasCurrentMonth = valid.some(a => {
                const d = new Date(a.ascent_date)
                return d.getFullYear() === curYear && (d.getMonth() + 1) === curMonth
            })

            if (hasCurrentMonth) {
                this.filterYear  = curYear
                this.filterMonth = curMonth
                return
            }

            const sorted = valid
                .map(a => new Date(a.ascent_date))
                .sort((a, b) => b - a)
            const nearest = sorted[0]
            this.filterYear  = nearest.getFullYear()
            this.filterMonth = nearest.getMonth() + 1
        },
        onYearChange() {
            const months = this.availableMonths.map(m => m.value)
            if (!months.includes(this.filterMonth)) {
                this.filterMonth = months[0] ?? null
            }
        },
        formatDate(d) {
            if (!d) return '—'
            return new Date(d).toLocaleDateString(this.$i18n.locale === 'ka' ? 'ka-GE' : 'en-GB', { year: 'numeric', month: 'short', day: 'numeric' })
        },
        guideRouteUrl(articleUrl) {
            const ssh = process.env.MIX_APP_SSH || 'http://'
            const siteHost = process.env.MIX_GUIDBOOK_URL || process.env.MIX_SITE_URL || ''
            return `${ssh}${siteHost}/outdoor/${articleUrl}`
        },
        climber_key(a) {
            return a.user_id ? 'u' + a.user_id : 'n' + (a.name + '|' + a.surname).toLowerCase()
        },
        climberProfileUrl(userId) {
            const ssh = process.env.MIX_APP_SSH || 'http://'
            const siteHost = process.env.MIX_GUIDBOOK_URL || process.env.MIX_SITE_URL || ''
            return `${ssh}${siteHost}/climber/${userId}`
        },
    }
}
</script>

<style scoped>
.summit-badge {
    font-size: 13px;
    margin: 2px;
    display: inline-block;
}

/* ── Stats ── */
.summit-stats-row {
    margin-bottom: 10px;
}
.summit-stat-card {
    text-align: center;
    padding: 20px 10px;
    background: #f8f8f8;
    border-radius: 8px;
    margin-bottom: 16px;
}
.summit-stat-icon {
    font-size: 24px;
    margin-bottom: 8px;
    display: block;
    color: var(--cg-accent);
}
.summit-stat-number {
    font-size: 1.125rem;
    font-weight: bold;
    line-height: 1.1;
}
.summit-stat-label {
    font-size: 12px;
    color: var(--cg-muted);
    text-transform: uppercase;
    letter-spacing: .04em;
    margin-top: 4px;
}

/* ── Routes ── */
.summit-route-card {
    background: #f8f8f8;
    border-radius: 6px;
    padding: 10px 14px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.summit-route-name {
    flex: 1;
    font-weight: 500;
}
.summit-route-link {
    color: var(--cg-muted);
    font-size: 12px;
}

/* ── Activity chart ── */
.summit-chart {
    display: flex;
    align-items: flex-end;
    gap: 6px;
    height: 120px;
    overflow-x: auto;
    padding-bottom: 4px;
}
.summit-chart-bar-wrap {
    display: flex;
    flex-direction: column;
    align-items: center;
    min-width: 36px;
    flex: 1;
}
.summit-chart-bar-outer {
    width: 100%;
    height: 90px;
    display: flex;
    align-items: flex-end;
}
.summit-chart-bar-inner {
    width: 100%;
    background: var(--cg-accent);
    border-radius: 3px 3px 0 0;
    min-height: 4px;
    display: flex;
    align-items: flex-start;
    justify-content: center;
    transition: height 0.3s;
}
.summit-chart-count {
    font-size: 10px;
    color: #fff;
    padding-top: 2px;
}
.summit-chart-label {
    font-size: 9px;
    color: var(--cg-muted);
    margin-top: 4px;
    text-align: center;
    white-space: nowrap;
}

/* ── Ascent table avatar ── */
.summit-climber-avatar {
    width: 28px;
    height: 28px;
    border-radius: 50%;
    object-fit: cover;
    margin-right: 6px;
    vertical-align: middle;
}
.summit-climber-avatar-placeholder {
    font-size: 22px;
    color: #ccc;
    margin-right: 6px;
    vertical-align: middle;
}

/* ── Top climbers ── */
.summit-top-climber {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 5px 0;
    border-bottom: 1px solid var(--cg-line);
    font-size: 13px;
}
.summit-top-climber:last-child { border-bottom: none; }
.summit-top-climber-rank {
    width: 20px;
    height: 20px;
    line-height: 20px;
    border-radius: 50%;
    background: var(--cg-accent);
    color: #fff;
    font-size: 11px;
    text-align: center;
    font-weight: bold;
    flex-shrink: 0;
}
.summit-top-climber-name { flex: 1; }
.summit-top-climber-count { color: var(--cg-muted); font-size: 12px; }

/* ── Photo gallery: mosaic ──
   6-column grid, square-ish tiles; the newest photo is featured (2×2).
   Small counts get their own layouts so there are no holes. */
.summit-gallery-sub {
    margin: -6px 0 18px;
    text-align: center;
    color: var(--cg-muted);
    font-size: .95rem;
}
.summit-gallery {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    grid-auto-rows: minmax(150px, 13vw);
    grid-auto-flow: dense;
    gap: 10px;
}
.summit-gallery--n1 { grid-template-columns: 1fr; grid-auto-rows: minmax(260px, 42vw); max-width: 880px; margin: 0 auto; }
.summit-gallery--n2,
.summit-gallery--n4 { grid-template-columns: repeat(2, 1fr); grid-auto-rows: minmax(200px, 24vw); }
.summit-gallery--n3 { grid-template-columns: repeat(3, 1fr); grid-auto-rows: minmax(160px, 17vw); }
.summit-gallery__item {
    position: relative;
    display: block;
    padding: 0;
    border: 0;
    border-radius: var(--cg-r);
    overflow: hidden;
    background: var(--cg-chalk);
    cursor: zoom-in;
    box-shadow: var(--cg-shadow-sm);
    isolation: isolate;
}
.summit-gallery__item.is-featured { grid-column: span 2; grid-row: span 2; }
.summit-gallery__item img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform .45s var(--cg-ease), filter .3s;
}
.summit-gallery__item:hover img,
.summit-gallery__item:focus-visible img { transform: scale(1.06); }
.summit-gallery__item:focus-visible { outline: 3px solid var(--cg-accent); outline-offset: 2px; }

/* caption: gradient + avatar initial + name / date, slides up on hover */
.summit-gallery__caption {
    position: absolute;
    left: 0; right: 0; bottom: 0;
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 28px 12px 10px;
    background: linear-gradient(to top, rgba(10, 18, 22, .78), rgba(10, 18, 22, 0));
    color: #fff;
    text-align: left;
    transform: translateY(35%);
    opacity: 0;
    transition: transform .3s var(--cg-ease), opacity .3s;
}
.summit-gallery__item:hover .summit-gallery__caption,
.summit-gallery__item:focus-visible .summit-gallery__caption,
.summit-gallery__item.is-featured .summit-gallery__caption { transform: none; opacity: 1; }
.summit-gallery__avatar {
    flex-shrink: 0;
    width: 28px;
    height: 28px;
    border-radius: 50%;
    background: var(--cg-accent);
    color: var(--cg-accent-contrast);
    font-weight: 800;
    font-size: .8rem;
    line-height: 28px;
    text-align: center;
    text-transform: uppercase;
    border: 2px solid rgba(255, 255, 255, .85);
}
.summit-gallery__who { display: flex; flex-direction: column; min-width: 0; line-height: 1.2; }
.summit-gallery__who strong { font-size: .88rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.summit-gallery__who small { font-size: .75rem; opacity: .85; }
.summit-gallery__item.is-featured .summit-gallery__who strong { font-size: 1rem; }

.summit-gallery__zoom {
    position: absolute;
    top: 10px; right: 10px;
    width: 32px; height: 32px;
    border-radius: 50%;
    background: rgba(255, 255, 255, .9);
    color: var(--cg-ink);
    display: flex; align-items: center; justify-content: center;
    font-size: .8rem;
    opacity: 0;
    transform: scale(.8);
    transition: opacity .25s, transform .25s var(--cg-ease);
}
.summit-gallery__item:hover .summit-gallery__zoom { opacity: 1; transform: none; }

/* "+N more" over the last tile */
.summit-gallery__more {
    position: absolute;
    inset: 0;
    z-index: 2;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    background: rgba(10, 18, 22, .58);
    color: #fff;
    font-family: var(--cg-font-display);
    font-size: 2rem;
    font-weight: 800;
    transition: background .25s;
}
.summit-gallery__more small { font-family: var(--cg-font-body); font-size: .8rem; font-weight: 600; opacity: .9; }
.summit-gallery__item:hover .summit-gallery__more { background: rgba(10, 18, 22, .42); }

@media (max-width: 991.98px) {
    .summit-gallery { grid-auto-rows: minmax(110px, 18vw); }
}
@media (max-width: 575.98px) {
    .summit-gallery,
    .summit-gallery--n3 { grid-template-columns: repeat(2, 1fr); grid-auto-rows: 42vw; gap: 8px; }
    .summit-gallery--n1 { grid-template-columns: 1fr; grid-auto-rows: 62vw; }
    .summit-gallery__item.is-featured { grid-column: span 2; grid-row: span 1; }
    /* no hover on touch: captions always visible */
    .summit-gallery__caption { transform: none; opacity: 1; padding: 22px 8px 7px; }
    .summit-gallery__avatar { width: 22px; height: 22px; line-height: 22px; font-size: .7rem; }
}
@media (hover: none) {
    .summit-gallery__caption { transform: none; opacity: 1; }
}

/* ── Lightbox ── */
.summit-lightbox {
    position: fixed;
    inset: 0;
    background: rgba(8, 14, 18, 0.94);
    backdrop-filter: blur(4px);
    z-index: 9999;
    display: flex;
    align-items: center;
    justify-content: center;
}
.summit-lightbox-inner {
    position: relative;
    max-width: 90vw;
    max-height: 90vh;
    text-align: center;
}
/* the photo's own box, so the watermark sits on the photo's corner */
.summit-lightbox-imgbox {
    display: table;
    margin: 0 auto;
    line-height: 0;
}
.summit-lightbox-inner img {
    max-width: 100%;
    max-height: 72vh;
    border-radius: 10px;
    box-shadow: 0 20px 50px -15px rgba(0, 0, 0, .7);
    animation: summit-lb-in .25s var(--cg-ease);
    display: block;
    margin: 0 auto;
}
@keyframes summit-lb-in { from { opacity: 0; transform: scale(.98); } to { opacity: 1; transform: none; } }
.summit-lightbox-caption {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    color: #fff;
    font-size: 14px;
    margin-top: 14px;
}
.summit-lightbox-who { color: #fff; font-weight: 700; text-decoration: none; }
a.summit-lightbox-who:hover { color: var(--cg-hold); }
.summit-lightbox-date { color: rgba(255, 255, 255, .65); }
.summit-lightbox-counter {
    position: absolute;
    top: -34px;
    left: 0;
    padding: 2px 10px;
    border-radius: 2rem;
    background: rgba(255, 255, 255, .12);
    color: rgba(255, 255, 255, .85);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: .04em;
}
.summit-lightbox-thumbs {
    display: flex;
    gap: 6px;
    justify-content: safe center;
    max-width: min(90vw, 760px);
    margin: 14px auto 0;
    padding: 4px;
    overflow-x: auto;
    scrollbar-width: thin;
}
.summit-lightbox-thumb {
    flex: 0 0 56px;
    height: 42px;
    padding: 0;
    border: 2px solid transparent;
    border-radius: 6px;
    overflow: hidden;
    background: rgba(255, 255, 255, .08);
    opacity: .55;
    transition: opacity .2s, border-color .2s;
}
.summit-lightbox-thumb img { width: 100%; height: 100%; object-fit: cover; max-height: none; border-radius: 0; box-shadow: none; animation: none; }
.summit-lightbox-thumb:hover { opacity: .9; }
.summit-lightbox-thumb.is-active { opacity: 1; border-color: var(--cg-hold); }
.summit-lightbox-close {
    position: absolute;
    top: -40px;
    right: 0;
    background: rgba(255, 255, 255, .14);
    color: #fff;
    border: none;
    border-radius: 50%;
    width: 34px;
    height: 34px;
    cursor: pointer;
    font-size: 15px;
    line-height: 34px;
    padding: 0;
    transition: background .2s;
}
.summit-lightbox-close:hover { background: rgba(255, 255, 255, .3); }
.summit-lightbox-nav {
    position: absolute;
    top: 50%;
    transform: translateY(-50%);
    width: 44px;
    height: 44px;
    border-radius: 50%;
    background: rgba(255,255,255,0.15);
    border: 2px solid rgba(255,255,255,0.5);
    color: #fff;
    font-size: 1.1rem;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.2s, border-color 0.2s;
    backdrop-filter: blur(4px);
    z-index: 10;
}
.summit-lightbox-nav:hover {
    background: rgba(255,255,255,0.35);
    border-color: #fff;
}
.summit-lightbox-prev { left: -60px; }
.summit-lightbox-next { right: -60px; }
@media (max-width: 768px) {
    .summit-lightbox-nav {
        width: 36px;
        height: 36px;
        font-size: 0.9rem;
    }
    .summit-lightbox-prev { left: 6px; }
    .summit-lightbox-next { right: 6px; }
}
</style>
