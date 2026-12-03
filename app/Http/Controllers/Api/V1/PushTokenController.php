<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\PushToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The mobile app registers its Firebase (FCM) token here after sign-in and whenever it changes. */
class PushTokenController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:4096'],
            'platform' => ['required', 'in:android,ios'],
        ]);

        // A phone that changes account moves its token to the new user.
        PushToken::updateOrCreate(
            ['token_hash' => hash('sha256', $data['token'])],
            ['user_id' => $request->user()->id, 'token' => $data['token'], 'platform' => $data['platform']],
        );

        return response()->json(['message' => 'Push token registered.'], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->validate(['token' => ['required', 'string']]);
        $request->user()->pushTokens()->where('token_hash', hash('sha256', $request->string('token')))->delete();

        return response()->json(['message' => 'Push token removed.']);
    }
}
