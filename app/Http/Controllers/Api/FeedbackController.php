<?php

namespace App\Http\Controllers\Api;

use App\Models\DesktopConnection;
use App\Models\Feedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Feedback sent from the Mac app, whose own database never reaches the cloud unless
 * it syncs. A Mac that syncs sends its token, so the feedback is tied to its account.
 */
class FeedbackController
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            ...Feedback::rules(),
            'page' => ['nullable', 'string', 'max:255'],
            'app_version' => ['nullable', 'string', 'max:50'],
        ]);

        $connection = $request->bearerToken() ? DesktopConnection::forToken($request->bearerToken()) : null;

        Feedback::create([
            ...$validated,
            'user_id' => $connection?->user_id,
            'source' => 'desktop',
        ]);

        return response()->json(['received' => true], 201);
    }
}
