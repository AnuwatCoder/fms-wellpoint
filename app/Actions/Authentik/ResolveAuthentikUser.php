<?php

namespace App\Actions\Authentik;

use App\Models\User;
use App\Services\ProjectAudit;
use App\Services\ProjectSettings;
use App\UserRole;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SocialiteProviders\Manager\OAuth2\User as OpenIdUser;
use Spatie\Permission\Models\Role;

class ResolveAuthentikUser
{
    /**
     * Provision or link the local user represented by a verified OIDC identity.
     */
    public function handle(OpenIdUser $identity): User
    {
        $authentikId = trim((string) $identity->getId());
        $email = Str::lower(trim((string) $identity->getEmail()));
        $name = trim((string) $identity->getName());

        if ($authentikId === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainException('Authentik did not return a usable subject and email.');
        }

        if ($name === '') {
            $name = Str::before($email, '@');
        }

        $name = Str::substr($name, 0, 255);

        return DB::transaction(function () use ($authentikId, $email, $name): User {
            $userBySubject = User::query()
                ->where('authentik_id', $authentikId)
                ->lockForUpdate()
                ->first();

            $userByEmail = User::query()
                ->whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first();

            if ($userByEmail !== null && (
                ($userBySubject !== null && ! $userBySubject->is($userByEmail))
                || ($userByEmail->authentik_id !== null && $userByEmail->authentik_id !== $authentikId)
            )) {
                throw new DomainException('The Authentik subject and email resolve to different users.');
            }

            $user = $userBySubject ?? $userByEmail;
            $wasProvisioned = $user === null;
            $wasLinked = $user !== null && $user->authentik_id === null;

            if ($user !== null && $user->status !== 'active') {
                throw new DomainException('The local user is not active.');
            }

            if ($user === null) {
                $user = User::query()->create([
                    'authentik_id' => $authentikId,
                    'requires_health_profile' => true,
                    'name' => $name,
                    'email' => $email,
                    'password' => null,
                    'email_verified_at' => now(),
                    'approved_at' => null,
                    'daily_step_goal' => ProjectSettings::current()['goal'],
                    'status' => 'active',
                ]);
            } else {
                $user->forceFill([
                    'authentik_id' => $authentikId,
                    'name' => $name,
                    'email' => $email,
                    'password' => null,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ]);

                if ($user->approved_at !== null) {
                    $user->joined_project_at ??= now();
                    $user->last_login_at = now();
                }

                $user->save();
            }

            $user->profile()->firstOrCreate([], ['locale' => 'th']);

            if ($user->roles()->doesntExist() && Role::query()->where([
                'name' => UserRole::Staff->value,
                'guard_name' => 'web',
            ])->exists()) {
                $user->assignRole(UserRole::Staff->value);
            }

            if ($wasProvisioned || $wasLinked) {
                ProjectAudit::record(
                    $user,
                    $user,
                    $wasProvisioned ? 'authentik.user_provisioned' : 'authentik.user_linked',
                    ['provider' => 'authentik'],
                );
            }

            return $user;
        }, attempts: 3);
    }
}
