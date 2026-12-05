<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdminLoginRequest;
use App\Http\Requests\UserLoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AdminSessionController extends Controller
{
    public function create(Request $request): Response
    {
        return response()->view('admin-login', ['userSignIn' => $request->routeIs('user.login')])->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function store(AdminLoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        return $this->redirectAfterLogin($request, 'admin');
    }

    public function storeUser(UserLoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        return $this->redirectAfterLogin($request, 'user');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $loginRoute = $request->user()->is_admin ? 'admin.login' : 'user.login';
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($loginRoute)->with('status', 'You have been signed out.');
    }

    private function redirectAfterLogin(Request $request, string $workspace): RedirectResponse
    {
        $dashboard = route($workspace.'.dashboard');
        $intended = $request->session()->pull('url.intended');
        $allowed = is_string($intended) && ($intended === $dashboard
            || str_starts_with($intended, $dashboard.'/') || str_starts_with($intended, $dashboard.'?'));

        return redirect()->to($allowed ? $intended : $dashboard);
    }
}
