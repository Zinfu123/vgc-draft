<?php

namespace App\Listeners;

use Illuminate\Notifications\Events\NotificationSending;

class SuppressNotificationsInDev
{
    /**
     * Cancel outbound notifications when sending is disabled.
     *
     * Returning false from a NotificationSending listener prevents the
     * notification from being sent on every channel.
     */
    public function handle(NotificationSending $event): bool
    {
        $flag = config('notifications.enabled');

        if ($flag !== null) {
            return filter_var($flag, FILTER_VALIDATE_BOOLEAN);
        }

        return ! app()->environment('staging');
    }
}
