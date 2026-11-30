<?php

return [
    // jwt | client_credentials | refresh_token
    'auth' => env('SF_AUTH', 'jwt'),
    'login_url' => env('SF_LOGIN_URL', 'https://login.salesforce.com'),
    'api_version' => env('SF_API_VERSION', 'v65.0'),
    'max_retries' => 3,

    'client_id' => env('SF_CLIENT_ID'),
    'client_secret' => env('SF_CLIENT_SECRET'),
    'username' => env('SF_USERNAME'),
    'private_key' => env('SF_PRIVATE_KEY_PATH'),   // caminho do .pem ou o conteúdo
    'refresh_token' => env('SF_REFRESH_TOKEN'),
];
