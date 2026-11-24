<template>
    <!-- A climbing bolt: hanger plate with the bolt head (hex nut) on top and the
         carabiner hole below. Line icon in currentColor, sized like the text
         (1em) — the donation sign (docs/FUNCTIONS_DOCS/shop/donation_products.md). -->
    <svg class="cg-bolt-icon" viewBox="0 0 24 24" width="1em" height="1em" fill="none" stroke="currentColor"
         stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
        <path d="M12 1.8a5.2 5.2 0 0 1 5.2 5.2v9.6a5.2 5.2 0 0 1-10.4 0V7A5.2 5.2 0 0 1 12 1.8z" />
        <path d="M14.6 7l-1.3 2.25h-2.6L9.4 7l1.3-2.25h2.6z" />
        <circle cx="12" cy="7" r=".55" fill="currentColor" stroke="none" />
        <circle cx="12" cy="16.4" r="2.5" />
    </svg>
</template>

<script>
export default { name: 'BoltHangerIcon' }
</script>
