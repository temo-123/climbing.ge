<template>
    <div class="login cg-auth">
      <auth-aside />
      <div class="cg-auth__main">
      <div class="card">
        <div class="card-header">
          <h1>{{ $t('auth.form.reset_title') }}</h1>
        </div>

        <div class="card-body" v-if="!is_pass_updeating_loader && !success">
          <form id="reset_password" v-on:submit.prevent="on_submit">
            <div class="form-group">
              <label for="password">{{ $t('auth.form.new_password') }}</label>
              <input
                type="password"
                class="form-control"
                id="password"
                v-model="data.password"
                :placeholder="$t('auth.form.password_ph')"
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
              {{ $t('auth.form.save_new_password') }}
            </button>
          </form>
        </div>

        <div class="card-body" v-else-if="success">
          <div class="alert alert-success" role="alert">
            {{ $t('auth.form.password_saved') }}
          </div>
          <router-link :to="{name: 'login'}" exact class="btn btn-primary mt-2">
            {{ $t('auth.form.go_to_login') }}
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
  import AuthAside from '../AuthAsideComponent.vue'
    export default {
    components: { AuthAside },
      name: "Reset password page",
      data: function() {
        return {
          data: {
            password: null,
            password_confirmation: null,
            token: this.$route.params.token,
            id: this.$route.params.user_id,
          },
          error: '',
          success: false,
          is_pass_updeating_loader: false,
        };
      },
      beforeRouteLeave(to, from, next) {
        if (this.success) {
          next()
        } else if (window.confirm(this.$t('auth.form.confirm_leave'))) {
          next()
        } else {
          next(false)
        }
      },
      methods: {
        on_submit(){
          this.is_pass_updeating_loader = true
          this.error = ''
          axios
          .post('password/reset_password', { data: this.data })
          .then(() => {
            this.success = true
          })
          .catch((error) => {
            this.error = error.response?.data?.message || this.$t('auth.form.err_generic')
          })
          .finally(() => this.is_pass_updeating_loader = false)
        },
      }
    };
  </script>
