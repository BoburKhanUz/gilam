<?php

return [

    'auth' => [
        // API tokens expire this many minutes after issue (stored on the token,
        // returned to the client as expires_at). Default: 30 days.
        'token_ttl_minutes' => (int) env('AUTH_TOKEN_TTL_MINUTES', 43200),
    ],

    /*
    | Initial Super Admin (decision D7). Read only by SuperAdminSeeder.
    | Provide via environment/secrets at provisioning time; never commit
    | values, and remove SUPER_ADMIN_PASSWORD from the environment afterwards.
    */
    'super_admin' => [
        'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
        'email' => env('SUPER_ADMIN_EMAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

];
