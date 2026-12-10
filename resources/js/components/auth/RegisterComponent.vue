<template>
  <div class="login cg-auth">
    <auth-aside />
    <div class="cg-auth__main">
    <router-link :to="{name: 'login'}" exact class="btn btn-success" v-if="!is_loading">
      {{ $t('auth.form.login_btn') }}
    </router-link>

    <hr v-if="!is_loading">

    <div class="card">

      <div class="card-header">
        {{ $t('auth.form.register_title') }}
      </div>

      <div class="card-body" v-if="!is_loading">

        <div class="alert alert-success" v-if="success_message">
          {{ success_message }}
        </div>

        <form id="register_form" v-on:submit.prevent="register">
          <div class="form-group">
            <label for="name">{{ $t('auth.form.name') }}</label>
            <input type="text" class="form-control" id="name" v-model="name" :placeholder="$t('auth.form.name_ph')" required />
            <div class="invalid-feedback d-block" v-if="error.name">{{ error.name[0] }}</div>
          </div>
          <div class="form-group">
            <label for="surname">{{ $t('auth.form.surname') }}</label>
            <input type="text" class="form-control" id="surname" v-model="surname" :placeholder="$t('auth.form.surname_ph')" required />
            <div class="invalid-feedback d-block" v-if="error.surname">{{ error.surname[0] }}</div>
          </div>
          <div class="form-group">
            <label for="email">{{ $t('auth.form.email') }}</label>
            <input type="email" class="form-control" id="email" v-model="email" :placeholder="$t('auth.form.email_ph')" required />
            <div class="invalid-feedback d-block" v-if="error.email">{{ error.email[0] }}</div>
          </div>
          <div class="form-group">
            <label for="country">{{ $t('auth.form.country') }}</label>
            <input type="text" class="form-control" id="country" v-model="country" :placeholder="$t('auth.form.country_ph')" required />
            <div class="invalid-feedback d-block" v-if="error.country">{{ error.country[0] }}</div>
          </div>
          <div class="form-group">
            <label for="city">{{ $t('auth.form.city') }}</label>
            <input type="text" class="form-control" id="city" v-model="city" :placeholder="$t('auth.form.city_ph')" required />
            <div class="invalid-feedback d-block" v-if="error.city">{{ error.city[0] }}</div>
          </div>
          <div class="form-group">
            <label for="phone_number">{{ $t('auth.form.phone') }}</label>
            <input type="tel" class="form-control" id="phone_number" v-model="phone_number" :placeholder="$t('auth.form.phone_ph')" required />
            <div class="invalid-feedback d-block" v-if="error.phone_number">{{ error.phone_number[0] }}</div>
          </div>
          <div class="form-group">
            <label for="birthday">{{ $t('auth.quick_register.birthday') }} *</label>
            <input type="date" class="form-control" id="birthday" v-model="birthday" :max="today" min="1900-01-02" autocomplete="bday" required />
            <div class="invalid-feedback d-block" v-if="error.birthday">{{ error.birthday[0] }}</div>
          </div>
          <div class="form-group">
            <label for="password">{{ $t('auth.form.password_req') }}</label>
            <div style="position: relative;">
              <input
                :type="showPassword ? 'text' : 'password'"
                class="form-control"
                style="padding-right: 42px;"
                id="password"
                v-model="password"
                :placeholder="$t('auth.form.password_ph')"
                minlength="8"
                required
              />
              <button
                type="button"
                class="pwd-toggle-btn"
                tabindex="-1"
                @click="showPassword = !showPassword"
                :title="$t('auth.form.toggle_password')" :aria-label="$t('auth.form.toggle_password')"
              >
                <i :class="showPassword ? 'fa fa-eye-slash' : 'fa fa-eye'"></i>
              </button>
            </div>
            <div class="invalid-feedback d-block" v-if="error.password">{{ error.password[0] }}</div>
          </div>
          <div class="form-group">
            <label for="password_confirmation">{{ $t('auth.form.confirm_password') }}</label>
            <div style="position: relative;">
              <input
                :type="showPasswordConfirmation ? 'text' : 'password'"
                class="form-control"
                style="padding-right: 42px;"
                id="password_confirmation"
                v-model="password_confirmation"
                :placeholder="$t('auth.form.confirm_password_ph')"
                minlength="8"
                required
              />
              <button
                type="button"
                class="pwd-toggle-btn"
                tabindex="-1"
                @click="showPasswordConfirmation = !showPasswordConfirmation"
                :title="$t('auth.form.toggle_password')" :aria-label="$t('auth.form.toggle_password')"
              >
                <i :class="showPasswordConfirmation ? 'fa fa-eye-slash' : 'fa fa-eye'"></i>
              </button>
            </div>
          </div>
          <div class="form-group">
            <input type="checkbox" id="terms_of_use" v-model="terms_of_use" name="terms_of_use" value="1">
            <label for="terms_of_use" style="display: inline; font-weight: normal;">{{ $t('auth.register.agree_with') }}</label>
            <span class="cursor_pointer text-warning" @click="open_term_of_use_modal()">{{ $t('global.footer.terms_of_use') }}</span>
          </div>
          <div class="form-group">
            <input type="checkbox" id="privacy_policy" v-model="privacy_policy" name="privacy_policy" value="1">
            <label for="privacy_policy" style="display: inline; font-weight: normal;">{{ $t('auth.register.agree_with') }}</label>
            <span class="cursor_pointer text-warning" @click="open_privacy_policy_modal()">{{ $t('global.footer.privacy_policy') }}</span>
          </div>

          <div class="alert alert-warning" v-if="captcha_error">
            <i class="fa fa-exclamation-triangle"></i>
            {{ $t('auth.form.captcha_failed') }}
          </div>

          <div class="row">
            <div class="col-md-12">
              <div class="form-group">
                <button
                  type="submit"
                  class="btn btn-primary main-btn"
                  form="register_form"
                  :disabled="!terms_of_use || !privacy_policy || captcha_error"
                >
                  {{ $t('auth.form.register_btn') }}
                </button>
              </div>
            </div>
          </div>
        </form>
      </div>

      <div class="row justify-content-center" v-else-if="is_loading">
        <div class="col-md-4">
          <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" alt="">
          <p class="text-center">{{ $t('auth.form.please_wait') }}</p>
        </div>
      </div>

    </div>

    <stack-modal
      v-model="is_term_of_use_modal"
      :title="$t('global.footer.terms_of_use')"
      size="lg"
      @close="close_term_of_use_modal()"
      :saveButton="{ visible: true, title: $t('auth.register.accept_btn') }"
      @save="accept_term_of_use()"
      :cancelButton="{
        title: $t('common.close'),
        btnClass: { 'btn btn-primary': true },
      }"
    >
      <legalDocument :slugs="['user_terms_of_use', 'terms_of_use']" />
    </stack-modal>

    <stack-modal
      v-model="is_privacy_policy_modal"
      :title="$t('global.footer.privacy_policy')"
      size="lg"
      @close="close_privacy_policy_modal()"
      :saveButton="{ visible: true, title: $t('auth.register.accept_btn') }"
      @save="accept_privacy_policy()"
      :cancelButton="{
        title: $t('common.close'),
        btnClass: { 'btn btn-primary': true },
      }"
    >
      <legalDocument :slugs="['user_privacy_policy', 'privacy_policy']" />
    </stack-modal>

    </div>
  </div>
</template>

<script>
import { track } from '../../services/analytics.js';
  import AuthAside from './AuthAsideComponent.vue'
import legalDocument from '../global_components/LegalDocumentComponent.vue'

export default {
  name: 'Register page',
  components: {
      AuthAside, legalDocument },
  data() {
    return {
      name: null,
      surname: null,
      email: null,
      phone_number: null,
      country: null,
      city: null,
      birthday: null,
      password: null,
      password_confirmation: null,
      showPassword: false,
      showPasswordConfirmation: false,

      is_loading: false,
      terms_of_use: false,
      error: {},
      success_message: null,
      captcha_error: false,
      is_term_of_use_modal: false,
      privacy_policy: false,
      is_privacy_policy_modal: false,
    };
  },
  computed: {
    // local YYYY-MM-DD — the birthday must be before today
    today() {
      const d = new Date();
      return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    },
  },
  mounted() {
    document.querySelector('body').style.marginLeft = '0';
    document.querySelector('.admin_page_header_navbar').style.marginLeft = '0';
    if (!window.grecaptcha) {
        const key = process.env.MIX_GOOGLE_CAPTCHA_V3_SITE_KEY
        if (key) {
            const s = document.createElement('script')
            s.src = `https://www.google.com/recaptcha/api.js?render=${key}`
            document.head.appendChild(s)
        }
    }
  },
  methods: {
    open_term_of_use_modal() {
      this.is_term_of_use_modal = true;
    },
    close_term_of_use_modal() {
      this.is_term_of_use_modal = false;
    },
    accept_term_of_use() {
      this.terms_of_use = true;
      this.is_term_of_use_modal = false;
    },
    open_privacy_policy_modal() {
      this.is_privacy_policy_modal = true;
    },
    close_privacy_policy_modal() {
      this.is_privacy_policy_modal = false;
    },
    accept_privacy_policy() {
      this.privacy_policy = true;
      this.is_privacy_policy_modal = false;
    },
    async get_recaptcha_token(action = 'register') {
        const key = process.env.MIX_GOOGLE_CAPTCHA_V3_SITE_KEY
        if (!key || !window.grecaptcha) return null
        try {
            await new Promise(resolve => window.grecaptcha.ready(resolve))
            return await window.grecaptcha.execute(key, { action })
        } catch { return null }
    },

    async register() {
      this.error = {};
      this.success_message = null;
      this.is_loading = true;

      const recaptcha_token = await this.get_recaptcha_token('register')
      // no token (blocked script / broken key): send anyway — the server decides (ReCaptchaV3Service::isConfigured)

      axios.get('/sanctum/csrf-cookie')
        .then(() => {
          axios.post('register', {
            name: this.name,
            surname: this.surname,
            email: this.email,
            phone_number: this.phone_number,
            country: this.country,
            city: this.city,
            birthday: this.birthday,
            password: this.password,
            password_confirmation: this.password_confirmation,
            lang: localStorage.getItem('lang') || 'us',
            recaptcha_token,
          })
          .then(res => {
            track('sign_up', { method: 'email', source: 'register_page' });
            if (res.data.token) {
              localStorage.setItem('auth_token', res.data.token);
            }
            const xsrf = res.config.headers['X-XSRF-TOKEN'] || document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1];
            localStorage.setItem('x_xsrf_token', xsrf || '1');

            this.success_message = this.$t('auth.form.register_done');
            this.$bus.$emit('logged-in');

            setTimeout(() => {
              this.$router.push({ name: 'home' });
            }, 2000);
          })
          .catch(error => {
            if (error.response?.status === 422) {
              if (error.response.data?.message?.toLowerCase().includes('recaptcha')) {
                this.captcha_error = true;
              } else {
                this.error = error.response.data.errors || {};
              }
            }
          })
          .finally(() => {
            this.is_loading = false;
          });
        })
        .catch(() => {
          this.is_loading = false;
        });
    },
  },
};
</script>
