<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Dev Tools
    |--------------------------------------------------------------------------
    |
    | Test users, "sign in as" and test-league helpers for end-to-end testing on
    | the Dev environment. Off unless DEV_TOOLS_ENABLED=true, and always off when
    | APP_ENV=production whatever this flag says (see App\Support\DevTools\DevTools).
    | Production sign-up stays Discord only.
    |
    */

    'enabled' => (bool) env('DEV_TOOLS_ENABLED', false),

    /*
    | Shared secret that unlocks the dev tools page for a browser session that is
    | not signed in as a site admin. Leave empty to allow site admins only.
    */

    'token' => env('DEV_TOOLS_TOKEN'),

    /*
    | Every test user gets an email at this domain; only these accounts can be
    | signed into through dev tools. The .invalid TLD can never receive mail.
    */

    'email_domain' => 'test.pillarbois.invalid',

];
