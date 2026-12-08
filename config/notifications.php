<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Notification Sending
    |--------------------------------------------------------------------------
    |
    | Controls whether outbound notifications (Discord webhooks, broadcast,
    | mail) are actually sent. Leave unset (null) to use the environment based
    | default: enabled everywhere except the Laravel Cloud dev instance
    | (APP_ENV=staging). Set NOTIFICATIONS_ENABLED=true|false to override.
    |
    */

    'enabled' => env('NOTIFICATIONS_ENABLED'),

];
