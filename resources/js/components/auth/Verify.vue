<template>
  <div class="verify text-center mt-5">
    <div v-if="status === 'loading'">
      <h2>{{ $t('auth.form.verifying') }}</h2>
      <img loading="eager" decoding="async" :src="'/images/site_img/loading.gif'" alt="">
    </div>

    <div v-else-if="status === 'success'" class="card mx-auto" style="max-width: 480px;">
      <div class="card-body">
        <i class="fa fa-check-circle text-success" style="font-size: 3em;"></i>
        <h3 class="mt-3">{{ $t('auth.form.verified') }}</h3>
        <p class="text-muted">{{ $t('auth.form.verified_text') }}</p>
        <router-link v-if="isLoggedInHere" :to="{ name: 'home' }" class="btn btn-success mt-2">{{ $t('auth.form.go_dashboard') }}</router-link>
        <router-link v-else :to="{ name: 'login' }" class="btn btn-success mt-2">{{ $t('auth.form.login_continue') }}</router-link>
      </div>
    </div>

    <div v-else-if="status === 'already'" class="card mx-auto" style="max-width: 480px;">
      <div class="card-body">
        <i class="fa fa-info-circle text-info" style="font-size: 3em;"></i>
        <h3 class="mt-3">{{ $t('auth.form.already_verified') }}</h3>
        <p class="text-muted">{{ $t('auth.form.already_verified_text') }}</p>
        <router-link v-if="isLoggedInHere" :to="{ name: 'home' }" class="btn btn-primary mt-2">{{ $t('auth.form.go_dashboard') }}</router-link>
        <router-link v-else :to="{ name: 'login' }" class="btn btn-primary mt-2">{{ $t('auth.form.login_continue') }}</router-link>
      </div>
    </div>

    <div v-else-if="status === 'error'" class="card mx-auto" style="max-width: 480px;">
      <div class="card-body">
        <i class="fa fa-times-circle text-danger" style="font-size: 3em;"></i>
        <h3 class="mt-3">{{ $t('auth.form.verify_failed') }}</h3>
        <p class="text-muted">{{ errorMessage || $t('auth.form.verify_invalid') }}</p>
        <button class="btn btn-warning mt-2" @click="resend" :disabled="resending">
          {{ resending ? $t('auth.form.sending') : $t('auth.form.resend') }}
        </button>
        <router-link :to="{ name: 'login' }" class="btn btn-secondary mt-2 ms-2">{{ $t('auth.form.back_to_login') }}</router-link>
      </div>
    </div>
  </div>
</template>

<script>
import { forget_auth_user } from '../../services/authUser.js';

export default {
  data() {
    return {
      status: 'loading',
      errorMessage: '',
      resending: false,
      isLoggedInHere: !!(localStorage.getItem('auth_token') || localStorage.getItem('x_xsrf_token')),
    };
  },
  mounted() {
    document.querySelector('body').style.marginLeft = '0';
    const navbar = document.querySelector('.admin_page_header_navbar');
    if (navbar) navbar.style.marginLeft = '0';

    this.verify();
  },
  methods: {
    verify() {
      axios.get('email/verify/' + this.$route.params.user_id + '/' + this.$route.params.hash)
        .then(response => {
          if (response.data.message === 'Email already verified') {
            this.status = 'already';
          } else {
            this.status = 'success';
          }
          // the "verify your e-mail" bar / cached auth user must not linger
          forget_auth_user();
          this.$bus.$emit('email-verified');
          // Same device that's already signed in (e.g. verifying right after
          // registration) — take them straight in instead of showing a login prompt.
          if (this.isLoggedInHere) {
            this.$router.push({ name: 'home' });
          }
        })
        .catch(error => {
          this.status = 'error';
          if (error.response && error.response.data && error.response.data.message) {
            this.errorMessage = error.response.data.message;
          }
        });
    },
    resend() {
      this.resending = true;
      axios.get('email/resend')
        .then(() => {
          alert(this.$t('auth.form.resend_done'));
        })
        .catch(() => {
          alert(this.$t('auth.form.resend_failed'));
        })
        .finally(() => {
          this.resending = false;
        });
    },
  },
};
</script>
