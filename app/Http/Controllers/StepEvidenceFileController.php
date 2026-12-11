<?php

namespace App\Http\Controllers;

use App\Models\StepEvidence;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StepEvidenceFileController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(Request $request, int $evidence): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);

        $query = StepEvidence::query();

        if (! $user->can('evidences.review')) {
            $query->whereBelongsTo($user);
        }

        $stepEvidence = $query->findOrFail($evidence);
        Gate::forUser($user)->authorize('view', $stepEvidence);

        abort_unless(Storage::disk('local')->exists($stepEvidence->file_path), Response::HTTP_NOT_FOUND);

        return Storage::disk('local')->response(
            $stepEvidence->file_path,
            $stepEvidence->original_name ?? 'step-evidence',
            [
                'Content-Type' => $stepEvidence->mime_type ?? 'application/octet-stream',
                'Cache-Control' => 'private, no-store, max-age=0',
                'Content-Disposition' => 'inline',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }
}
