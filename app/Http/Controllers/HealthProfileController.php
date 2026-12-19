<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateHealthProfileRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class HealthProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return view('pages::settings.health-profile', [
            'profile' => $user->profile()->first(),
            'firstVisit' => $user->requires_health_profile,
            'demoAccount' => $request->session()->get('demo_user_id') === $user->id,
        ]);
    }

    public function update(UpdateHealthProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $firstVisit = $user->requires_health_profile;

        DB::transaction(function () use ($request, $user, $firstVisit): void {
            $user->profile()->updateOrCreate([], $request->validated());

            if ($firstVisit) {
                $user->update(['requires_health_profile' => false]);
            }
        });

        return $firstVisit
            ? redirect()->intended(route('dashboard', absolute: false))
            : redirect()->route('profile.edit')->with('health_profile_saved', true);
    }
}
