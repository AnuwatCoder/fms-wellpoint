<?php

namespace App\Http\Controllers;

use App\Actions\Steps\EvidenceInput;
use App\Actions\Steps\SubmitStepEvidence;
use App\Models\ChallengeParticipant;
use App\Models\ChallengeProgress;
use App\Models\PointTransaction;
use App\Models\StepEvidence;
use App\Models\User;
use App\Models\UserBadge;
use App\Services\DashboardMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class OfflineController extends Controller
{
    public function snapshot(Request $request, DashboardMetrics $metrics): JsonResponse
    {
        $user = $this->member($request);
        $dashboard = $metrics->forUser($user);
        $zone = config('wellpoint.display_timezone');
        $points = $user->can('points.view');
        $challenges = $user->can('challenges.view');

        return response()->json([
            'owner' => $user->offlineKey(),
            'csrf' => $request->session()->token(),
            'snapshot' => [
                'asOf' => now()->toIso8601String(),
                'zone' => $zone,
                'steps' => $dashboard['chart'],
                'goal' => $dashboard['dailyGoal'],
                'balance' => $points ? $dashboard['availablePoints'] : null,
                'pending' => $dashboard['pendingEvidenceCount'],
                'providers' => $user->can('steps.submit') ? config('wellpoint.evidence.providers') : null,
                'maxSteps' => config('wellpoint.evidence.max_steps'),
                'maxBytes' => (int) config('wellpoint.evidence.max_size_kilobytes') * 1024,
                'points' => $points ? $user->pointTransactions()->latest('id')->limit(15)
                    ->get(['type', 'amount', 'balance_after', 'effective_at'])
                    ->map(fn (PointTransaction $row) => [
                        'type' => $row->type->value, 'amount' => $row->amount, 'balance' => $row->balance_after,
                        'date' => CarbonImmutable::parse($row->effective_at)->timezone($zone)->format('d/m/Y'),
                    ]) : [],
                'challenges' => $challenges ? $this->challenges($user) : [],
                'badges' => $challenges ? UserBadge::query()->where('user_id', $user->id)->whereHas('badge')->with('badge:id,name')
                    ->latest('awarded_at')->latest('id')->limit(15)->get()
                    ->map(fn (UserBadge $award) => ['name' => $award->badge?->name, 'date' => CarbonImmutable::parse($award->awarded_at)->timezone($zone)->format('d/m/Y')]) : [],
                'news' => DB::table('project_announcements')->where('is_published', true)->where('publish_at', '<=', now())
                    ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->latest('publish_at')->latest('id')->limit(15)->get(['title', 'body', 'publish_at', 'expires_at'])
                    ->map(fn (object $row) => [
                        'title' => $row->title, 'body' => $row->body,
                        'date' => CarbonImmutable::parse($row->publish_at)->timezone($zone)->format('d/m/Y'),
                        'expires' => $row->expires_at ? CarbonImmutable::parse($row->expires_at)->toIso8601String() : null,
                    ]),
            ],
        ], headers: ['Cache-Control' => 'private, no-store']);
    }

    /** @return list<array{name:?string, current:int, target:int, completed:bool}> */
    private function challenges(User $user): array
    {
        $entries = ChallengeParticipant::query()->where('user_id', $user->id)->whereHas('challenge')
            ->with('challenge:id,name,target_value')->latest('joined_at')->latest('id')->limit(15)->get();
        $progress = ChallengeProgress::query()->whereIn('challenge_participant_id', $entries->modelKeys())
            ->latest('period_start')->get(['challenge_participant_id', 'current_value'])->unique('challenge_participant_id')
            ->pluck('current_value', 'challenge_participant_id');
        $result = [];
        foreach ($entries as $entry) {
            $result[] = [
                'name' => $entry->challenge?->name, 'current' => (int) ($progress[$entry->id] ?? 0),
                'target' => (int) $entry->challenge?->target_value, 'completed' => $entry->status === 'completed',
            ];
        }

        return $result;
    }

    public function evidence(Request $request, SubmitStepEvidence $submit): JsonResponse
    {
        $user = $this->member($request);
        Gate::authorize('create', StepEvidence::class);
        abort_unless($user->offlineKey() === $request->input('owner'), 409);
        $data = EvidenceInput::normalize($request->validate(EvidenceInput::rules(), [], EvidenceInput::attributes()));
        $photo = $request->file('photo');
        abort_unless($photo instanceof UploadedFile, 422);

        try {
            $evidence = $submit->handle($user, $photo, $data);
        } catch (ValidationException $exception) {
            // A committed upload may have lost its response before the browser removed the queued file.
            $evidence = $user->stepEvidences()->where('file_sha256', hash_file('sha256', $photo->getPathname()))
                ->where('provider', $data['provider'])->whereDate('evidence_date', $data['evidence_date'])
                ->where('confirmed_steps', $data['confirmed_steps'])->first();
            if ($evidence === null) {
                throw $exception;
            }
        }

        return response()->json(['owner' => $user->offlineKey(), 'id' => $evidence->id], $evidence->wasRecentlyCreated ? 201 : 200);
    }
}
