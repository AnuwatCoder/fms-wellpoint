<?php

namespace App\Http\Controllers;

use App\Actions\Authentik\ResolveAuthentikUser;
use App\Models\User;
use App\Services\ProjectSettings;
use App\UserRole;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Laravel\Socialite\Facades\Socialite;
use LogicException;
use SocialiteProviders\OpenIDConnect\Provider;
use Throwable;

class AuthentikSessionController extends Controller
{
    public function create(Request $request): View
    {
        return view($this->demoEnabled($request) ? 'pages::auth.demo-login' : 'pages::auth.login');
    }

    public function demo(Request $request): RedirectResponse
    {
        abort_unless($this->demoEnabled($request), 404);

        [$email, $employeeNo, $role] = match ($request->post('account', 'staff')) {
            'staff' => ['staff@demo.test', 'DEMO-STAFF', UserRole::Staff],
            'super-admin' => ['super@demo.test', 'DEMO-SUPER', UserRole::SuperAdmin],
            default => abort(404),
        };

        $user = User::query()
            ->where('email', $email)
            ->where('employee_no', $employeeNo)
            ->whereNull('authentik_id')
            ->where('status', 'active')
            ->whereNotNull('approved_at')
            ->whereNotNull('email_verified_at')
            ->first();

        if (! $user || ! $user->hasExactRoles($role->value) || $user->permissions()->exists()) {
            return redirect()->route('login')->with([
                'status' => 'บัญชีจำลองที่เลือกไม่พร้อมใช้งาน กรุณาตรวจสอบข้อมูลจาก DemoSeeder',
                'status_variant' => 'error',
            ]);
        }

        if ($role === UserRole::Staff && ! $user->requires_health_profile && ! $user->profile()->whereNotNull('leaderboard_alias')->exists()) {
            $user->update(['requires_health_profile' => true]);
        }

        $request->session()->forget('authentik_id_token');
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('demo_user_id', $user->id);

        return $this->afterLogin($user);
    }

    public function redirect(Request $request): RedirectResponse
    {
        if ($this->demoEnabled($request)) {
            return redirect()->route('login');
        }

        try {
            return $this->provider()->redirect();
        } catch (InvalidArgumentException $exception) {
            report($exception);

            return $this->failedAuthenticationResponse();
        }
    }

    public function callback(Request $request, ResolveAuthentikUser $resolveAuthentikUser): RedirectResponse
    {
        try {
            $identity = $this->provider()->user();

            $idToken = $identity->accessTokenResponseBody['id_token'] ?? null;

            if (! is_string($idToken) || $idToken === '') {
                throw new LogicException('The OIDC provider returned no ID token.');
            }

            $user = $resolveAuthentikUser->handle($identity);

            if ($user->approved_at === null) {
                $request->session()->forget('authentik_id_token');

                return redirect()->route('login')->with([
                    'status' => 'ได้รับคำขอเข้าร่วมแล้ว กรุณารอผู้ดูแลระบบอนุมัติ แล้วเข้าสู่ระบบอีกครั้ง',
                    'status_variant' => 'warning',
                ]);
            }

            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            $request->session()->put('authentik_id_token', $idToken);

            return $this->afterLogin($user);
        } catch (DomainException) {
            return $this->failedAuthenticationResponse();
        } catch (Throwable $exception) {
            report($exception);

            return $this->failedAuthenticationResponse();
        }
    }

    public function destroy(Request $request): RedirectResponse
    {
        $idToken = $request->session()->pull('authentik_id_token');

        Auth::guard('web')->logout();

        if (is_string($idToken) && $idToken !== '') {
            try {
                $response = $this->provider()->logout($idToken, route('authentik.logged-out'));
                $request->session()->regenerateToken();

                return $response;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function loggedOut(Request $request): RedirectResponse
    {
        abort_unless($this->provider()->validateLogoutState($request), 403);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function afterLogin(User $user): RedirectResponse
    {
        return $user->requires_health_profile
            ? redirect()->route('health-profile.edit')
            : redirect()->intended(route('dashboard', absolute: false));
    }

    private function demoEnabled(Request $request): bool
    {
        return app()->isLocal()
            && config('wellpoint.demo_login') === true
            && in_array($request->ip(), ['127.0.0.1', '::1'], true);
    }

    private function provider(): Provider
    {
        foreach (ProjectSettings::timeouts() as $key => $seconds) {
            config(["services.oidc_authentik.{$key}" => $seconds]);
        }
        $provider = Socialite::driver('oidc_authentik');

        if (! $provider instanceof Provider) {
            throw new LogicException('The Authentik OIDC provider is not configured correctly.');
        }

        return $provider;
    }

    private function failedAuthenticationResponse(): RedirectResponse
    {
        Auth::guard('web')->logout();

        return redirect()->route('login')->with([
            'status' => 'ไม่สามารถเข้าสู่ระบบด้วย Authentik ได้ โปรดลองอีกครั้งหรือติดต่อผู้ดูแลระบบ',
            'status_variant' => 'error',
        ]);
    }
}
