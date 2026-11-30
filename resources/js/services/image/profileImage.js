// users.image is normally a file name in public/images/user_profil_img/, but an account
// that signed up with Google / Facebook can still hold the provider's photo URL (old
// sign-ups, or the photo could not be downloaded at sign-up). Show both; '' when none.
export function profile_img(image) {
    if (!image) return '';
    return /^(https?:)?\/\//i.test(image) ? image : '/public/images/user_profil_img/' + image;
}
