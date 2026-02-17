<?php

return [
    /*
    |--------------------------------------------------------------------------
    | CRM Base URL
    |--------------------------------------------------------------------------
    |
    | URL base de la otra plataforma (CRM) desde la que se obtendrán
    | los apartamentos activos en Channex.
    |
    */

    'base_url' => env('CRM_BASE_URL', 'https://tu-crm.test'),

    /*
    |--------------------------------------------------------------------------
    | CRM API Token
    |--------------------------------------------------------------------------
    |
    | Token de autenticación (por ejemplo Bearer) para consumir el endpoint
    | /api/apartamentos de la otra plataforma. Si no se necesita autenticación,
    | se puede dejar vacío.
    |
    */

    'token' => env('CRM_API_TOKEN'),
];

