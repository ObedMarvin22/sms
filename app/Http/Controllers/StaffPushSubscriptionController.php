<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Chat\PushSubscriptionInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A teacher turns web push for parents' messages on or off for this browser (staff app).
 */
class StaffPushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $input = PushSubscriptionInput::validate($request);
        $this->user($request)->updatePushSubscription($input['endpoint'], $input['key'], $input['token'], 'aes128gcm');

        return response()->json(['data' => ['subscribed' => true]], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->user($request)->deletePushSubscription((string) $request->input('endpoint', ''));

        return response()->json(['data' => ['subscribed' => false]]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
