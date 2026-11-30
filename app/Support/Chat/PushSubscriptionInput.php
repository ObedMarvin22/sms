<?php

namespace App\Support\Chat;

use Illuminate\Http\Request;

/**
 * A browser's push subscription as the apps send it: { endpoint, keys: { p256dh, auth } }.
 * Only https endpoints are accepted (every browser push service uses https).
 */
final class PushSubscriptionInput
{
    /**
     * @return array{endpoint: string, key: string, token: string}
     */
    public static function validate(Request $request): array
    {
        $data = $request->validate([
            'endpoint' => ['required', 'string', 'url:https', 'max:500'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        return ['endpoint' => $data['endpoint'], 'key' => $data['keys']['p256dh'], 'token' => $data['keys']['auth']];
    }
}
