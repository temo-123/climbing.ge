<?php

/*
 * Shop invoice issuer (OrderService). Read through config so `php artisan config:cache`
 * keeps working — env() returns null outside config files once the config is cached.
 * Separate from config/organization.php, which may be a different entity.
 */
return [
    'legal_name' => env('COMPANY_LEGAL_NAME', 'climbing.ge'),
    'tax_id' => env('COMPANY_TAX_ID', ''),
    'address' => env('COMPANY_ADDRESS', ''),
    'phone' => env('COMPANY_PHONE', ''),
    'email' => env('COMPANY_EMAIL', ''),
    'bank_name' => env('COMPANY_BANK_NAME', ''),
    'bank_iban' => env('COMPANY_BANK_IBAN', ''),
    'bank_account_name' => env('COMPANY_BANK_ACCOUNT_NAME', ''),
    'bank_code' => env('COMPANY_BANK_CODE', ''),
];
