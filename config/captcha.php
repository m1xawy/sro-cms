<?php

return [
    'enabled' => (bool) env('RECAPTCHA_ENABLED', false),
    'sitekey' => env('RECAPTCHA_SITEKEY'),
    'secret' => env('RECAPTCHA_SECRET'),
    'options' => [
        'timeout' => (int) env('RECAPTCHA_TIMEOUT', 30),
    ],
];
