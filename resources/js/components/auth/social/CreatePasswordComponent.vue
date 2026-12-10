<template>
    <div class="login cg-auth">
      <auth-aside />
      <div class="cg-auth__main">
      <div class="card">
        <div class="card-header">
          <h1>{{ $t('auth.form.create_title') }}</h1>
          <p>{{ $t('auth.form.create_text') }}</p>
        </div>

        <div class="card-body" v-if="!is_pass_updeating_loader && !success">
          <form id="reset_password" v-on:submit.prevent="on_submit">
            <div class="form-group">
              <label for="password">{{ $t('auth.form.password_req') }}</label>
              <input
                type="password"
                class="form-control"
                id="password"
                v-model="data.password"
                :placeholder="$t('auth.form.password_min_ph')"
                minlength="8"
                required
              />
            </div>
            <div class="form-group">
              <label for="password_confirmation">{{ $t('auth.form.confirm_password') }}</label>
              <input
                type="password"
                class="form-control"
                id="password_confirmation"
                v-model="data.password_confirmation"
                :placeholder="$t('auth.form.confirm_password_ph')"
                minlength="8"
                required
              />
            </div>
            <div class="alert alert-danger mt-2" role="alert" v-if="error">
              {{ error }}
            </div>

            <button type="submit" form="reset_password" class="btn btn-warning">
              {{ $t('auth.form.create_btn') }}
            </button>
          </form>
        </div>

        <div class="card-body" v-else-if="success">
          <div class="alert alert-success" role="alert">
            {{ $t('auth.form.created') }}
          </div>
          <router-link :to="{name: 'home'}" exact class="btn btn-primary mt-2">
            {{ $t('auth.form.continue_dashboard') }}
          </router-link>
        </div>

        <div class="card-body text-center" v-else-if="is_pass_updeating_loader">
          <p>{{ $t('auth.form.please_wait') }}</p>
        </div>

      </div>
      </div>
    </div>
  </template>

  <script>
import { track } from '../../../services/analytics.js';
  import AuthAside from '../AuthAsideComponent.vue'
    export default {
    components: { AuthAside },
      data: function() {
        return {
          data: {
            password: null,
            password_confirmation: null,
          },
          error: '',
          success: false,
          is_pass_updeating_loader: false,
        };
      },
      beforeRouteLeave(to, from, next) {
        if (this.success) {
          next()
        } else if (window.confirm(this.$t('auth.form.create_confirm_leave'))) {
          next()
        } else {
          next(false)
        }
      },
      methods: {
        on_submit(){
          this.is_pass_updeating_loader = true
          this.error = ''
          // saved by CallbackComponent right after the Google / Facebook sign-up
          let setup = {}
          try { setup = JSON.parse(sessionStorage.getItem('cg_social_setup') || '{}') || {} } catch (e) { setup = {} }
          axios
          .post('login/social/create_password/' + this.$route.params.email, { data: this.data, setup_key: setup.key || '' })
          .then((response) => {
            // a new Google / Facebook account is complete once its password is set
            track('sign_up', { method: 'social' })
            localStorage.setItem('auth_token', response.data.token)
            try { sessionStorage.removeItem('cg_social_setup') } catch (e) { /* ignore */ }
            this.success = true
            setTimeout(() => { window.location.href = setup.return_url || '/' }, 1500)
          })
          .catch((error) => {
            this.error = error.response?.data?.message || this.$t('auth.form.err_generic')
          })
          .finally(() => this.is_pass_updeating_loader = false)
        },
      }
    };
  </script>
