<?php

namespace App\Http\Controllers;

use App\Actions\Steps\StoreWalkingSession;
use App\Http\Requests\StoreWalkingSessionRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class WalkingSessionController extends Controller
{
    public function store(StoreWalkingSessionRequest $request, StoreWalkingSession $storeWalkingSession): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        $walkingSession = $storeWalkingSession->handle($user, [
            'client_session_id' => $request->string('client_session_id')->toString(),
            'started_at' => $request->string('started_at')->toString(),
            'ended_at' => $request->string('ended_at')->toString(),
            'active_seconds' => $request->integer('active_seconds'),
            'estimated_steps' => $request->integer('estimated_steps'),
            'sensor_summary' => [
                'algorithm_version' => $request->string('sensor_summary.algorithm_version')->toString(),
                'sample_count' => $request->integer('sensor_summary.sample_count'),
                'detected_peaks' => $request->integer('sensor_summary.detected_peaks'),
                'permission_state' => $request->string('sensor_summary.permission_state')->toString(),
                'automatically_paused_count' => $request->integer('sensor_summary.automatically_paused_count'),
            ],
        ]);
        $status = $walkingSession->wasRecentlyCreated
            ? Response::HTTP_CREATED
            : Response::HTTP_OK;

        return response()->json([
            'data' => [
                'client_session_id' => $walkingSession->client_session_id,
                'status' => $walkingSession->status,
                'synced_at' => $walkingSession->synced_at?->toIso8601String(),
                'already_synced' => ! $walkingSession->wasRecentlyCreated,
                'is_estimate' => true,
            ],
        ], $status, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
