<?php

return [
    'dna_translation' => ['key' => env('DNA_TRANSLATION_API_KEY')],
    'recaptcha' => [
        'mode' => env('ADMIN_LOGIN_CAPTCHA', 'google'),
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY'),
    ],
];