<template>
  <div class="login cg-auth">
    <auth-aside />
    <div class="cg-auth__main">
    <div class="card">
      <div class="card-header">
        <h1>{{ $t('auth.form.login_title') }}</h1>
      </div>
      <div class="row justify-content-center" v-show="is_loading">
          <div class="col-md-4">
              <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" alt="">
          </div>
      </div>
      <div class="social-btns mt-3 px-3" v-show="!is_loading && (social_available.google || social_available.facebook)">
        <div class="d-flex gap-2 justify-content-center">
          <button type="button" class="btn btn-social btn-google-outline" @click="social_login('google')" v-if="social_available.google">
            <i class="fa fa-google" aria-hidden="true"></i> Google
          </button>
          <button type="button" class="btn btn-social btn-facebook-outline" @click="social_login('facebook')" v-if="social_available.facebook">
            <i class="fa fa-facebook" aria-hidden="true"></i> Facebook
          </button>
        </div>
        <div class="divider-or"><span>{{ $t('auth.form.or') }}</span></div>
      </div>
      <div class="card-body" v-show="!is_loading">
        <form id="login_form" v-on:submit.prevent="login">
          <div class="form-group">
            <label for="email">{{ $t('auth.form.email') }}</label>
            <input
              type="email"
              class="form-control"
              id="email"
              v-model="email"
              :placeholder="$t('auth.form.email_ph')"
              autocomplete="on"
              required
            />
            <div class="alert alert-danger" role="alert" v-if="error.email">
              {{ $t('auth.form.email_required') }}
            </div>
          </div>

          <div class="form-group">
            <label for="password">{{ $t('auth.form.password') }}</label>
              (
                <router-link :to="{name: 'forget_pass'}">
                  {{ $t('auth.form.forgot_password') }}
                </router-link>
              )
            <div style="position: relative;">
              <input
                :type="showPassword ? 'text' : 'password'"
                class="form-control"
                style="padding-right: 42px;"
                id="password"
                v-model="password"
                :placeholder="$t('auth.form.password_ph')"
                autocomplete="on"
                required
              />
              <button
                type="button"
                class="pwd-toggle-btn"
                tabindex="-1"
                @click="togglePassword()"
                :title="$t('auth.form.toggle_password')" :aria-label="$t('auth.form.toggle_password')"
              >
                <i :class="showPassword ? 'fa fa-eye-slash' : 'fa fa-eye'"></i>
              </button>
            </div>
            <div class="alert alert-danger" role="alert" v-if="error.password">
              {{ $t('auth.form.password_required') }}
            </div>
          </div>
          <div class="form-check form-group">
            <input type="checkbox" class="form-check-input" id="remember_me" v-model="remember" name="One time code" value="One time code">
            <label class="form-check-label" for="remember_me">{{ $t('auth.form.remember') }}</label>
          </div>
          <div class="alert alert-danger" role="alert" v-if="auth_error">
            {{ auth_error }}
          </div>
          <div class="alert alert-warning" v-if="captcha_error">
            <i class="fa fa-exclamation-triangle"></i>
            {{ $t('auth.form.captcha_failed') }}
          </div>
          <button type="button" @click.prevent="login" class="btn btn-primary btn-lg w-100" :disabled="captcha_error">
            <i class="fa fa-sign-in" aria-hidden="true"></i> {{ $t('auth.form.login_btn') }}
          </button>
        </form>
        <hr>
        <router-link :to="{name: 'register'}" exact class="btn btn-outline-primary w-100">
          <i class="fa fa-user-plus" aria-hidden="true"></i> {{ $t('auth.form.register_btn') }}
        </router-link>
      </div>
    </div>
    </div>
  </div>
</template>

<script>
import { track } from '../../services/analytics.js';
import { get_login_public_key } from '../../services/auth/loginKey.js';
  import AuthAside from './AuthAsideComponent.vue'
// Dynamic import for JSEncrypt with CDN fallback for production environment
let JSEncrypt = null;

async function loadJSEncrypt() {
    // Try to load from npm package first (works in most cases)
    try {
        const module = await import('jsencrypt');
        JSEncrypt = module.default || module.JSEncrypt || module;
        if (typeof JSEncrypt === 'function') {
            return JSEncrypt;
        }
    } catch (e) {
        console.warn('JSEncrypt npm package not available, falling back to CDN');
    }
    
    // Fallback: Load from CDN for production environments
    return new Promise((resolve, reject) => {
        // Check if already loaded
        if (window.JSEncrypt) {
            JSEncrypt = window.JSEncrypt;
            resolve(JSEncrypt);
            return;
        }
        
        const script = document.createElement('script');
        script.src = 'https://cdnjs.cloudflare.com/ajax/libs/jsencrypt/3.5.4/jsencrypt.min.js';
        script.onload = () => {
            JSEncrypt = window.JSEncrypt;
            resolve(JSEncrypt);
        };
        script.onerror = () => {
            console.error('Failed to load JSEncrypt from CDN');
            reject(new Error('Failed to load JSEncrypt'));
        };
        document.head.appendChild(script);
    });
}

export default {
    components: { AuthAside },
    name: "Login",
    data: function() {
      return {
        email: null,
        password: null,
        showPassword: false,
        remember: false,

        is_loading: false,

        error: [],
        auth_error: '',
        captcha_error: false,
        JSEncryptLoaded: false,

        social_available: {
          google: false,
          facebook: false,
        },

        MIX_USER_PAGE_URL: process.env.MIX_USER_PAGE_URL,
        MIX_APP_SSH: process.env.MIX_APP_SSH,
        MIX_BASE_URL_SSH: process.env.MIX_BASE_URL_SSH,
        
      };
    },
    async mounted() {
      // Redirect already-authenticated users to home
      try {
          const res = await axios.get('auth_user')
          if (res.data && res.data.id) {
              this.$router.push({ name: 'home' })
              return
          }
      } catch (e) {}

      document.body.classList.remove('sidebar-open');

      axios.get('login/status')
        .then(response => {
          this.social_available = response.data
        })
        .catch(() => {});

      if (!window.grecaptcha) {
          const key = process.env.MIX_GOOGLE_CAPTCHA_V3_SITE_KEY
          if (key) {
              const s = document.createElement('script')
              s.src = `https://www.google.com/recaptcha/api.js?render=${key}`
              document.head.appendChild(s)
          }
      }

      try {
          await loadJSEncrypt();
          this.JSEncryptLoaded = true;
      } catch (e) {
          this.auth_error = this.$t('auth.form.err_encryption');
      }
    },
    methods: {
      getJSEncrypt() {
          if (!this.JSEncryptLoaded || !JSEncrypt) {
              throw new Error('JSEncrypt not loaded');
          }
          return JSEncrypt;
      },
      
      async get_recaptcha_token(action = 'login') {
          const key = process.env.MIX_GOOGLE_CAPTCHA_V3_SITE_KEY
          if (!key || !window.grecaptcha) return null
          try {
              // grecaptcha.ready() never calls back if the script was blocked
              // (ad-blockers/privacy extensions) or never finished loading,
              // which left this awaiting forever with no error surfaced.
              // Racing against a timeout guarantees it always resolves.
              const ready = new Promise(resolve => window.grecaptcha.ready(resolve))
              const timeout = new Promise((_, reject) => setTimeout(() => reject(new Error('reCAPTCHA timed out')), 8000))
              await Promise.race([ready, timeout])
              return await window.grecaptcha.execute(key, { action })
          } catch (e) {
              console.error('reCAPTCHA error:', e)
              return null
          }
      },

      social_login(service){
        this.is_loading = true

        // a guarded page sent us here with ?redirect= — go back there after Google / Facebook
        const redirect = this.$route.query.redirect
        const params = (typeof redirect === 'string' && redirect.startsWith('/') && !redirect.startsWith('//'))
          ? { return: window.location.origin + redirect }
          : {}
        axios.get('login/' + service, { params })
        .then(response => {
          if(response.data.url){
            window.location.href = response.data.url
          } else {
            this.auth_error = this.$t('auth.form.err_social')
          }
        }).catch(() => {
          this.auth_error = this.$t('auth.form.err_social')
        })
        .finally(() => this.is_loading = false);
      },

      async login(){
        this.is_loading = true
        axios
          .get(window.location.origin + '/sanctum/csrf-cookie', {
            headers: {
              'Accept': 'application/json'
            }
          })
          .then(response => {
            this.login_action()
          }).catch(error => {
            console.error('CSRF cookie error:', error);
            this.auth_error = this.$t('auth.form.err_init')
            this.is_loading = false
          });
      },

      async login_action(){
          this.error = []
          this.auth_error = ''
          this.is_loading = true

          try {
              // Ensure JSEncrypt is loaded
              if (!this.JSEncryptLoaded || !JSEncrypt) {
                  await loadJSEncrypt();
                  this.JSEncryptLoaded = true;
              }
              
              // Encrypt password before sending
              const EncryptClass = this.getJSEncrypt();
              const encrypt = new EncryptClass();
              encrypt.setPublicKey(await get_login_public_key())
              const encryptedPassword = encrypt.encrypt(this.password)

              if (!encryptedPassword) {
                this.auth_error = this.$t('auth.form.err_encryption')
                this.is_loading = false
                return
              }

              const recaptcha_token = await this.get_recaptcha_token('login')
              // no token (blocked script / broken key): send anyway — the server decides (ReCaptchaV3Service::isConfigured)

              axios
                .post('login', {
                  email: this.email,
                  password: encryptedPassword,
                  remember: this.remember,
                  recaptcha_token,
                }, {
                  headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json'
                  }
                })
                .then((response) => {
                  track('login', { method: 'email', source: 'login_page' })
                  localStorage.setItem('auth_token', response.data.token)
                  localStorage.setItem('x_xsrf_token', response.config.headers['X-XSRF-TOKEN'])
                  
                  // Fetch permissions immediately after successful login
                  return axios
                    .get('get_user/get_auth_user_permissions/', {
                      headers: {
                        'Accept': 'application/json',
                        'Authorization': 'Bearer ' + response.data.token
                      }
                    })
                    .then((permResponse) => {
                      // Store permissions in localStorage for persistence
                      localStorage.setItem('user_permissions', JSON.stringify(permResponse.data))
                      
                      // Update CASL ability if it's available globally
                      if (this.$ability) {
                        this.$ability.update(permResponse.data)
                      }
                      
                      // Emit global event so all components can update
                      this.$bus.$emit('permissions-loaded', permResponse.data)
                      
                      const redirect = this.$route.query.redirect;
                      this.$router.push(redirect || { name: 'home' });
                    })
                })
                .catch((error) => {
                  console.log('Login error:', error.response || error);
                  const data = error.response && error.response.data;
                  // Recaptcha rejections are also a 422 but carry no `errors` key —
                  // check for them first, otherwise the branch below used to run
                  // instead and set this.error to undefined, crashing the
                  // error.email/error.password checks in the template.
                  if (data && data.message && data.message.toLowerCase().includes('recaptcha')) {
                    this.captcha_error = true
                  } else if (error.response && error.response.status === 422) {
                    if (data.message == 'auth.failed') {
                      this.auth_error = this.$t('auth.form.err_invalid')
                    } else {
                      this.error = data.errors || {}
                    }
                  } else if (data && data.message) {
                    this.auth_error = data.message
                  } else if (error.response && error.response.status === 302) {
                    // Handle redirect - try direct API call
                    this.auth_error = this.$t('auth.form.err_invalid')
                  } else {
                    this.auth_error = this.$t('auth.form.err_login')
                  }
                })
                .finally(() => this.is_loading = false);
          } catch (e) {
              console.error('Login encryption error:', e);
              this.auth_error = this.$t('auth.form.err_encryption');
              this.is_loading = false;
          }
        },
        togglePassword() {
          this.showPassword = !this.showPassword;
        }
      }

  };
</script>
