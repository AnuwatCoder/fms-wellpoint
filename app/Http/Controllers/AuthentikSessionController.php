<?php

namespace App\Http\Controllers;

use App\Actions\Authentik\ResolveAuthentikUser;
use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use LogicException;
use SocialiteProviders\OpenIDConnect\Provider;
use Throwable;

class AuthentikSessionController extends Controller
{
    public function create(): View
    {
        return view('pages::auth.login');
    }

    public function redirect(): RedirectResponse
    {
        return $this->provider()->redirect();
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

            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            $request->session()->put('authentik_id_token', $idToken);

            return redirect()->intended(route('dashboard', absolute: false));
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

    private function provider(): Provider
    {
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
