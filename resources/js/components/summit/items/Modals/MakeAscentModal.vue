<template>
  <StackModal
    :modelValue="modelValue"
    :title="(archive ? $t('summit.summit_page.add_archive_ascent') : $t('summit.summit_page.record_ascent')) + (summit ? ' — ' + summit.title : '')"
    size="lg"
    :saveButton="{ visible: false }"
    :cancelButton="{ visible: false }"
    @close="handleClose"
  >
    <!-- Success screen -->
    <div v-if="submitted" class="text-center py-4">
      <!-- the climber tops out and plants the flag (one-shot scene) -->
      <cg-scene name="summit" wide />
      <h4 class="mb-3">{{ $t('summit.ascent_page.ascent_recorded') }}</h4>
      <p v-if="summit" class="text-muted mb-3">
        {{ $t('summit.ascent_page.success_text').replace('{summit}', summit.title) }}
      </p>
      <div class="d-inline-block text-start mb-4 px-4 py-3 border rounded" style="min-width: 220px;">
        <div class="mb-2">
          <span v-if="archive" class="badge text-bg-secondary">
            <i class="fa fa-archive"></i> {{ $t('summit.ascent_page.archive_badge') }}
          </span>
          <span v-else-if="submitResult && submitResult.is_gps_validated" class="badge text-bg-success">
            <i class="fa fa-check-circle"></i> {{ $t('summit.ascent_page.gps_verified') }}
          </span>
          <span v-else class="badge text-bg-warning">
            <i class="fa fa-exclamation-triangle"></i> {{ $t('summit.ascent_page.gps_not_verified') }}
          </span>
        </div>
        <div v-if="submitResult && submitResult.matched_users_count > 0" class="text-success small mt-1">
          <i class="fa fa-user-check"></i>
          {{ $t('summit.ascent_page.matched_users').replace('{count}', submitResult.matched_users_count) }}
        </div>
        <div v-else class="text-muted small mt-1">
          <i class="fa fa-user"></i> {{ $t('summit.ascent_page.no_user_matched') }}
        </div>
      </div>
      <div>
        <button class="btn btn-outline-primary main-btn" @click="handleClose">
          {{ $t('summit.ascent_page.back_to_summit') }}
        </button>
      </div>
    </div>

    <!-- Form -->
    <div v-else>

      <!-- Login prompt for guests -->
      <div v-if="!authLoading && !isLoggedIn"
           class="alert alert-light border mb-4 d-flex align-items-center justify-content-between flex-wrap">
        <span class="text-muted">
          <i class="fa fa-user-circle me-1"></i>
          {{ archive ? $t('summit.ascent_page.archive_login_required') : 'Log in to record this ascent to your account.' }}
        </span>
        <div class="mt-2 mt-sm-0">
          <button type="button" class="btn btn-primary btn-sm" @click="openLogin">
            <i class="fa fa-sign-in-alt"></i> {{ $t('auth.form.login_btn') }}
          </button>
        </div>
      </div>

      <!-- GPS status bar (not for archive ascents — the climber isn't on the summit now) -->
      <div class="mb-4" v-if="!archive">

        <!-- Checking -->
        <div v-if="checkingLocation" class="d-flex align-items-center text-muted py-2">
          <span class="spinner-border spinner-border-sm me-2"></span>
          {{ $t('summit.ascent_page.checking') }}
        </div>

        <!-- GPS valid -->
        <div v-else-if="gpsChecked && gpsValidated" class="alert alert-success d-flex align-items-center mb-0">
          <i class="fa fa-check-circle fa-lg me-2"></i>
          <div>
            <strong>{{ $t('summit.ascent_page.location_verified') }}</strong>
            <div v-if="gpsDistance > 0" class="small">{{ $t('summit.ascent_page.from_summit', { distance: formatDistance(gpsDistance) }) }}</div>
          </div>
        </div>

        <!-- GPS checked but NOT within 20 m — prominent warning -->
        <div v-else-if="gpsChecked && !gpsValidated" class="alert alert-danger mb-0">
          <div class="d-flex align-items-center">
            <i class="fa fa-times-circle fa-lg me-2"></i>
            <div>
              <strong>{{ $t('summit.ascent_page.gps_not_verified') }}</strong>
              <div class="small mt-1">
                {{ $t('summit.ascent_page.too_far', { distance: formatDistance(gpsDistance) }) }}
              </div>
            </div>
          </div>
          <button type="button" class="btn btn-sm btn-outline-danger mt-2" @click="retryGps">
            <i class="fa fa-redo"></i> {{ $t('summit.ascent_page.try_again') }}
          </button>
        </div>

        <!-- GPS unavailable (no HTTPS / denied / unsupported) -->
        <div v-else-if="gpsError && !checkingLocation" class="alert alert-info mb-0">
          <i class="fa fa-info-circle me-1"></i> {{ gpsError }}
        </div>

        <!-- Summit has no coordinates — GPS irrelevant -->
        <div v-else-if="skipGps" class="alert alert-secondary mb-0">
          <i class="fa fa-map-marker-slash me-1"></i> {{ $t('summit.ascent_page.no_coords') }}
        </div>

      </div>

      <!-- Ascent form (shown after GPS check or skip) -->
      <div v-if="showForm">
        <h5 class="border-bottom pb-2 mb-3">{{ $t('summit.ascent_page.step2_title') }}</h5>

        <div v-if="formErrors && Object.keys(formErrors).length" class="alert alert-danger">
          <ul class="mb-0">
            <li v-for="(msgs, field) in formErrors" :key="field">{{ msgs[0] }}</li>
          </ul>
        </div>

        <form @submit.prevent="submitAscent" enctype="multipart/form-data">

          <!-- Auth loading spinner in user section -->
          <div v-if="authLoading" class="text-center py-3 mb-3">
            <span class="spinner-border spinner-border-sm"></span>
          </div>

          <!-- Logged-in user info -->
          <div v-else-if="isLoggedIn && authUser" class="alert alert-info d-flex align-items-center mb-3">
            <i class="fa fa-user-circle fa-lg me-3"></i>
            <div>
              <strong>{{ authUser.name }} {{ authUser.surname }}</strong>
              <div v-if="authUser.email" class="small text-muted">{{ authUser.email }}</div>
            </div>
          </div>

          <!-- Archive ascent date/time -->
          <div v-if="archive" class="row g-2">
            <div class="form-group col-md-6">
              <label>{{ $t('summit.ascent_page.archive_date') }} <span class="text-danger">*</span></label>
              <input type="date" v-model="form.ascent_date" class="form-control" :max="today" required />
            </div>
            <div class="form-group col-md-6">
              <label>{{ $t('summit.ascent_page.archive_time') }} <span class="text-muted small">({{ $t('summit.ascent_page.optional') }})</span></label>
              <input type="time" v-model="form.ascent_time" class="form-control" />
            </div>
          </div>

          <!-- Guest name/email fields -->
          <template v-else>
            <div class="row g-2">
              <div class="form-group col-md-6">
                <label>{{ $t('summit.ascent_page.first_name') }} <span class="text-danger">*</span></label>
                <input type="text" v-model="form.name" class="form-control" required :placeholder="$t('summit.ascent_page.first_name_ph')" />
              </div>
              <div class="form-group col-md-6">
                <label>{{ $t('summit.ascent_page.last_name') }} <span class="text-danger">*</span></label>
                <input type="text" v-model="form.surname" class="form-control" required :placeholder="$t('summit.ascent_page.last_name_ph')" />
              </div>
            </div>
            <div class="form-group">
              <label>{{ $t('summit.ascent_page.email_label') }} <span class="text-muted small">{{ $t('summit.ascent_page.email_hint') }}</span></label>
              <input type="email" v-model="form.email" class="form-control" placeholder="your@email.com" />
            </div>
          </template>

          <div class="form-group">
            <label>{{ $t('summit.ascent_page.route_label') }}</label>
            <select v-model="selectedRoute" class="form-control" @change="onRouteChange">
              <option :value="null">{{ $t('summit.ascent_page.select_route') }}</option>
              <option v-for="route in routes" :key="route.id" :value="route.id">
                {{ route.name }}<span v-if="route.grade"> ({{ formatMountGradeSlash(route.grade) }})</span>
              </option>
              <option value="other">{{ $t('summit.ascent_page.other_route') }}</option>
            </select>
          </div>

          <div v-if="showOtherRoute" class="form-group">
            <label>{{ $t('summit.ascent_page.route_name') }} <span class="text-danger">*</span></label>
            <input type="text" v-model="form.other_route" class="form-control" :placeholder="$t('summit.ascent_page.route_name_ph')" />
          </div>

          <div class="form-group">
            <label>{{ $t('summit.ascent_page.comment_label') }}</label>
            <textarea v-model="form.comment" class="form-control" rows="3"
                      :placeholder="$t('summit.ascent_page.comment_ph')"></textarea>
          </div>

          <div class="form-group">
            <label>{{ $t('summit.ascent_page.photo') }} <span class="text-muted small">({{ $t('summit.ascent_page.optional') }})</span></label>
            <input type="file" class="form-control-file" accept="image/*" capture="environment"
                   @change="handlePhoto" />
            <small class="form-text text-muted">{{ $t('summit.ascent_page.photo_hint') }}</small>
            <div v-if="compressingPhoto" class="text-muted small mt-2">
              <span class="spinner-border spinner-border-sm me-1"></span> {{ $t('common.processing_image') }}
            </div>
            <div v-if="photoPreview" class="mt-2">
              <img loading="lazy" decoding="async" :src="photoPreview" :alt="$t('global.ui.photo_preview')" style="max-height: 150px;" class="img-thumbnail" />
            </div>
          </div>

          <div v-if="captcha_error" class="alert alert-warning mb-2">
            <i class="fa fa-exclamation-triangle"></i>
            {{ $t('auth.form.captcha_failed') }}
          </div>
          <button type="submit" class="btn btn-success w-100 main-btn" :disabled="submitting || captcha_error || compressingPhoto">
            <span v-if="submitting">
              <span class="spinner-border spinner-border-sm me-1"></span>
              {{ $t('summit.ascent_page.submitting') }}
            </span>
            <span v-else>
              <i class="fa fa-flag-checkered"></i> {{ $t('summit.summit_page.record_ascent') }}
            </span>
          </button>

        </form>
      </div>

    </div>
  </StackModal>
</template>

<script>
import { useAuthStore } from '../../../../store/auth.js'
import { compressImage } from '../../../../services/image/compressImage.js'
import { formatMountGradeSlash } from '../../../../mixins/grade_chart_mixin.js'

function haversine(lat1, lon1, lat2, lon2) {
  const R = 6371000
  const φ1 = lat1 * Math.PI / 180
  const φ2 = lat2 * Math.PI / 180
  const Δφ = (lat2 - lat1) * Math.PI / 180
  const Δλ = (lon2 - lon1) * Math.PI / 180
  const a = Math.sin(Δφ / 2) ** 2 + Math.cos(φ1) * Math.cos(φ2) * Math.sin(Δλ / 2) ** 2
  return R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a))
}

export default {
  name: 'MakeAscentModal',
  props: {
    modelValue: {
      type: Boolean,
      default: false,
    },
    summit: {
      type: Object,
      default: null,
    },
    // Old ascent added afterwards with a chosen date — logged-in users only, no GPS check
    archive: {
      type: Boolean,
      default: false,
    },
  },
  emits: ['update:modelValue', 'submitted'],
  data() {
    return {
      authLoading: true,
      pendingReopen: false,
      gpsChecked: false,
      gpsValidated: false,
      gpsDistance: 0,
      gpsError: null,
      checkingLocation: false,
      skipGps: false,
      userLatitude: null,
      userLongitude: null,
      routes: [],
      selectedRoute: null,
      form: {
        name: '',
        surname: '',
        email: '',
        article_id: null,
        other_route: '',
        comment: '',
        photo: null,
        ascent_date: '',
        ascent_time: '',
      },
      showOtherRoute: false,
      photoPreview: null,
      compressingPhoto: false,
      submitting: false,
      submitted: false,
      submitResult: null,
      formErrors: {},
      captcha_error: false,
    }
  },
  computed: {
    showForm() {
      if (this.archive) return !this.authLoading && this.isLoggedIn
      return this.gpsChecked || this.skipGps || (this.gpsError !== null && !this.checkingLocation)
    },
    isLoggedIn() {
      return useAuthStore().isLoggedIn
    },
    authUser() {
      return useAuthStore().user
    },
    today() {
      return new Date().toISOString().slice(0, 10)
    },
  },
  watch: {
    modelValue(val) {
      if (val) this.onOpen()
    },
  },
  created() {
    this.$bus.$on('login-modal-closed', this.onLoginModalClosed)
    if (!window.grecaptcha) {
        const key = process.env.MIX_GOOGLE_CAPTCHA_V3_SITE_KEY
        if (key) {
            const s = document.createElement('script')
            s.src = `https://www.google.com/recaptcha/api.js?render=${key}`
            document.head.appendChild(s)
        }
    }
  },
  beforeUnmount() {
    this.$bus.$off('login-modal-closed', this.onLoginModalClosed)
  },
  methods: {
    formatMountGradeSlash,
    onOpen() {
      this.resetForm()
      useAuthStore().fetchUser().finally(() => {
        this.authLoading = false
      })
      if (this.summit) {
        this.loadRoutes()
        if (this.archive) {
          this.skipGps = true
        } else if (this.summit.latitude && this.summit.longitude) {
          this.checkLocation()
        } else {
          this.skipGps = true
        }
      }
    },
    resetForm() {
      this.authLoading = true
      this.gpsChecked = false
      this.gpsValidated = false
      this.gpsDistance = 0
      this.gpsError = null
      this.checkingLocation = false
      this.skipGps = false
      this.userLatitude = null
      this.userLongitude = null
      this.routes = []
      this.selectedRoute = null
      this.form = { name: '', surname: '', email: '', article_id: null, other_route: '', comment: '', photo: null, ascent_date: '', ascent_time: '' }
      this.showOtherRoute = false
      this.photoPreview = null
      this.compressingPhoto = false
      this.submitting = false
      this.submitted = false
      this.submitResult = null
      this.formErrors = {}
      this.captcha_error = false
    },
    handleClose() {
      if (!this.modelValue) return
      this.$emit('update:modelValue', false)
      setTimeout(() => this.resetForm(), 300)
    },
    openLogin() {
      this.pendingReopen = true
      this.$emit('update:modelValue', false)
      this.$bus.$emit('open-login-modal')
    },
    onLoginModalClosed() {
      if (!this.pendingReopen) return
      this.pendingReopen = false
      this.$nextTick(() => {
        this.$emit('update:modelValue', true)
      })
    },
    loadRoutes() {
      if (!this.summit) return
      axios.get(`summit/routes/${this.summit.id}`)
        .then(r => { this.routes = r.data })
        .catch(() => {})
    },
    formatDistance(meters) {
      if (!meters) return ''
      return meters >= 1000
        ? `${(meters / 1000).toFixed(1)} km`
        : `${Math.round(meters)} m`
    },
    checkLocation() {
      if (!window.isSecureContext) {
        this.gpsError = this.$t('summit.ascent_page.gps_https')
        this.checkingLocation = false
        return
      }
      if (!navigator.geolocation) {
        this.gpsError = this.$t('summit.ascent_page.gps_unsupported')
        this.checkingLocation = false
        return
      }
      this.checkingLocation = true
      this.gpsError = null
      navigator.geolocation.getCurrentPosition(
        (position) => {
          this.userLatitude = position.coords.latitude
          this.userLongitude = position.coords.longitude
          if (this.summit.latitude && this.summit.longitude) {
            this.gpsDistance = haversine(
              this.userLatitude,
              this.userLongitude,
              parseFloat(this.summit.latitude),
              parseFloat(this.summit.longitude)
            )
            this.gpsValidated = this.gpsDistance <= 20
          } else {
            this.gpsDistance = 0
            this.gpsValidated = false
          }
          this.gpsChecked = true
          this.checkingLocation = false
        },
        (error) => {
          this.checkingLocation = false
          switch (error.code) {
            case error.PERMISSION_DENIED:
              this.gpsError = this.$t('summit.ascent_page.gps_denied')
              break
            case error.POSITION_UNAVAILABLE:
              this.gpsError = this.$t('summit.ascent_page.gps_unavailable')
              break
            case error.TIMEOUT:
              this.gpsError = this.$t('summit.ascent_page.gps_timeout')
              break
            default:
              this.gpsError = this.$t('summit.ascent_page.gps_unknown')
          }
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
      )
    },
    retryGps() {
      this.gpsChecked = false
      this.gpsValidated = false
      this.gpsDistance = 0
      this.gpsError = null
      this.userLatitude = null
      this.userLongitude = null
      this.checkLocation()
    },
    onRouteChange() {
      this.showOtherRoute = this.selectedRoute === 'other'
      this.form.article_id = this.showOtherRoute ? null : this.selectedRoute
      if (!this.showOtherRoute) this.form.other_route = ''
    },
    async handlePhoto(event) {
      const file = event.target.files[0]
      if (!file) {
        this.form.photo = null
        this.photoPreview = null
        return
      }
      this.compressingPhoto = true
      try {
        this.form.photo = await compressImage(file, { maxSizeMB: 3, maxWidthOrHeight: 1920 })
      } finally {
        this.compressingPhoto = false
      }
      const reader = new FileReader()
      reader.onload = (e) => { this.photoPreview = e.target.result }
      reader.readAsDataURL(this.form.photo)
    },
    async get_recaptcha_token(action = 'ascent') {
        const key = process.env.MIX_GOOGLE_CAPTCHA_V3_SITE_KEY
        if (!key || !window.grecaptcha) return null
        try {
            await new Promise(resolve => window.grecaptcha.ready(resolve))
            return await window.grecaptcha.execute(key, { action })
        } catch { return null }
    },

    async submitAscent() {
      this.submitting = true
      this.formErrors = {}
      const formData = new FormData()
      if (!this.isLoggedIn) {
        formData.append('name', this.form.name)
        formData.append('surname', this.form.surname)
        if (this.form.email) formData.append('email', this.form.email)
      }
      if (this.form.article_id) formData.append('article_id', this.form.article_id)
      if (this.showOtherRoute && this.form.other_route) formData.append('other_route', this.form.other_route)
      if (this.form.comment) formData.append('comment', this.form.comment)
      if (this.form.photo) formData.append('photo', this.form.photo)
      if (this.archive) {
        formData.append('is_archive', 1)
        formData.append('ascent_date', this.form.ascent_date)
        if (this.form.ascent_time) formData.append('ascent_time', this.form.ascent_time)
      }
      if (this.userLatitude !== null) formData.append('user_latitude', this.userLatitude)
      if (this.userLongitude !== null) formData.append('user_longitude', this.userLongitude)
      formData.append('is_gps_validated', this.gpsValidated ? 1 : 0)
      const recaptcha_token = await this.get_recaptcha_token('ascent')
      // no token (blocked script / broken key): send anyway — the server decides (ReCaptchaV3Service::isConfigured)
      formData.append('recaptcha_token', recaptcha_token)
      axios.post(`summit/ascent/${this.summit.id}`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' }
      })
        .then(response => {
          this.submitResult = response.data
          this.submitted = true
          this.$emit('submitted', response.data)

          if (this.$gtag) {
            this.$gtag.event('submit_ascent', {
              content_type: 'summit',
              item_id: String(this.summit.id),
              method: this.archive ? 'archive' : (this.isLoggedIn ? 'logged_in' : 'guest'),
            })
          }
        })
        .catch(error => {
          if (error.response?.status === 422 && error.response?.data?.message?.toLowerCase().includes('recaptcha')) {
            this.captcha_error = true
          } else if (error.response?.data?.errors) {
            this.formErrors = error.response.data.errors
          } else if (!error.handled_email_not_verified) {
            alert(this.$t('summit.ascent_page.submit_failed'))
          }
        })
        .finally(() => { this.submitting = false })
    },
  },
}
</script>
