<?php
return [
    'domain' => env('SAAS_DOMAIN', 'saas.test'),
    'authority_seed_email' => env('AUTHORITY_SEED_EMAIL'),
    'authority_seed_password' => env('AUTHORITY_SEED_PASSWORD'),
    'reserved_subdomains' => ['admin', 'authority', 'www', 'api', 'mail', 'support'],
];
