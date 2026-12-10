<template>
    <div class="login cg-auth">
      <auth-aside />
      <div class="cg-auth__main">
      <div class="card">
        <div class="card-header">
          <h1>{{ $t('auth.form.reset_title') }}</h1>
        </div>

        <div class="card-body" v-if="!is_mail_sending && !mail_sent">
          <form id="reset_password" v-on:submit.prevent="on_submit">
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
              <div class="alert alert-danger mt-2" role="alert" v-if="error.length">
                {{ error }}
              </div>
            </div>

            <button type="submit" form="reset_password" class="btn btn-warning">
              {{ $t('auth.form.reset_send') }}
            </button>
          </form>
          <hr>
          <router-link :to="{name: 'login'}" exact class="btn btn-primary mt-2">
            {{ $t('auth.form.login_btn') }}
          </router-link>
          <router-link :to="{name: 'register'}" exact class="btn btn-success mt-2">
            {{ $t('auth.form.register_btn') }}
          </router-link>
        </div>

        <div class="card-body" v-else-if="mail_sent">
          <div class="alert alert-success" role="alert">
            <i18n-t keypath="auth.form.reset_sent" tag="span"><template #email><strong>{{ email }}</strong></template></i18n-t>
          </div>
          <div class="alert alert-warning" role="alert">
            ⏱️ <strong>{{ $t('auth.form.reset_valid') }}</strong> {{ $t('auth.form.reset_valid_hint') }}
          </div>
          <router-link :to="{name: 'login'}" exact class="btn btn-primary mt-2">
            {{ $t('auth.form.back_to_login') }}
          </router-link>
        </div>

        <div class="card-body text-center" v-else-if="is_mail_sending">
          <p>{{ $t('auth.form.sending') }}</p>
        </div>

      </div>
      </div>
    </div>
  </template>

  <script>
  import AuthAside from '../AuthAsideComponent.vue'
    export default {
    components: { AuthAside },
      name: "Reset password page",
      data: function() {
        return {
          email: null,
          error: '',
          mail_sent: false,
          is_mail_sending: false
        };
      },
      methods: {
        on_submit(){
          this.is_mail_sending = true
          this.error = ''
          axios
          .post('password/send_forget_mail', { email: this.email })
          .then(() => {
            this.mail_sent = true
          })
          .catch((error) => {
            this.error = error.response?.data?.message || this.$t('auth.form.err_generic')
          })
          .finally(() => this.is_mail_sending = false)
        },
      }
    };
  </script>
