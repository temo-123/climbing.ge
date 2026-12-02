// RSA public key the login password is encrypted with (LoginRsaService on the server).
// Fetched instead of hard-coded, so the server can rotate its key pair without a
// frontend release. Cached for the page's lifetime; a failed fetch is retried next time.
let key_promise = null

export function get_login_public_key() {
    if (!key_promise) {
        key_promise = axios.get('login/public_key')
            .then(r => r.data.public_key)
            .catch(e => { key_promise = null; throw e })
    }
    return key_promise
}
