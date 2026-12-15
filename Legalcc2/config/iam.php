<?php

return [
    // Vacío: la aplicación sigue autenticando en su propia base.
    'url' => env('IAM_BASE_URL'),
    'service_token' => env('IAM_SERVICE_TOKEN'),
    'timeout' => (int) env('IAM_TIMEOUT', 5),
];
