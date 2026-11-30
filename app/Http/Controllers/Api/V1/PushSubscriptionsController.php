<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\Chat\PushSubscriptionInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The parent app turns web push on or off for this phone (the browser's PushSubscription).
 * Stored on the guardian, so notices reach every phone they turned it on for.
 */
class PushSubscriptionsController extends ParentController
{
    public function store(Request $request): JsonResponse
    {
        $input = PushSubscriptionInput::validate($request);
        $this->guardian($request)->updatePushSubscription($input['endpoint'], $input['key'], $input['token'], 'aes128gcm');

        return response()->json(['data' => ['subscribed' => true]], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->guardian($request)->deletePushSubscription((string) $request->input('endpoint', ''));

        return response()->json(['data' => ['subscribed' => false]]);
    }
}
