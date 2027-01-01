<?php

namespace App\Http\Controllers;

use App\Usecase\Ops\CentralAuthUsecase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(private readonly CentralAuthUsecase $centralAuth) {}

    public function login()
    {
        if (Auth::check()) {
            return redirect()->route('ops.home');
        }

        return view('_admin.auth.login');
    }

    public function doLogin(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = $this->centralAuth->authenticateAndSyncShadow($credentials['email'], $credentials['password']);
        if ($user) {
            $remember = $request->has('remember') ? $request->boolean('remember') : true;
            Auth::login($user, $remember);
            $request->session()->regenerate();

            $mustChange = (bool) DB::connection('central_auth')
                ->table('users')
                ->whereRaw('LOWER(email) = ?', [strtolower((string) $user->email)])
                ->value('must_change_password');
            $request->session()->put('vr_must_change_password', $mustChange);

            return redirect()->intended(route('ops.home'));
        }

        return back()->withErrors([
            'login_error' => 'Username/Email atau Password tidak sesuai, atau akun belum memiliki akses Virtual RinoNet.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function impersonate(Request $request)
    {
        $token = (string) $request->query('token', '');
        $result = $this->centralAuth->consumeImpersonationToken($token);

        if (! $result) {
            return redirect()->route('login')->withErrors([
                'login_error' => 'Link masuk sementara tidak valid, sudah dipakai, atau kedaluwarsa (30 detik).',
            ]);
        }

        Auth::login($result['user'], false);
        $request->session()->regenerate();
        $request->session()->put([
            'vr_role' => $result['role'],
            'vr_permissions' => $result['permissions'],
            'impersonated_by' => $result['actor_username'],
            'impersonate_mode' => $result['mode'],
            'impersonate_role' => $result['role'],
            'impersonate_expires_at' => now()->addMinutes(32)->timestamp,
        ]);

        return redirect()->route('ops.home');
    }

    public function extendImpersonation(Request $request)
    {
        if (! $request->session()->has('impersonated_by')) {
            return response()->json(['message' => 'Bukan sesi uji coba.'], 400);
        }

        $newExpiresAt = now()->addMinutes(32)->timestamp;
        $request->session()->put('impersonate_expires_at', $newExpiresAt);

        return response()->json([
            'ok' => true,
            'expires_at' => $newExpiresAt,
        ]);
    }

    public function changePassword(Request $request)
    {
        if ($request->session()->has('impersonated_by')) {
            abort(403, 'Tidak dapat mengganti password saat mode masuk sementara.');
        }

        $data = $request->validate([
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'new_password.min' => 'Password baru minimal 8 karakter.',
            'new_password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        $user = Auth::user();
        DB::connection('central_auth')
            ->table('users')
            ->whereRaw('LOWER(email) = ?', [strtolower((string) $user->email)])
            ->whereNull('deleted_at')
            ->update([
                'password' => Hash::make($data['new_password']),
                'must_change_password' => false,
                'updated_at' => now(),
            ]);

        $request->session()->forget('vr_must_change_password');

        return back()->with('success', 'Password baru berhasil disimpan ke Central Auth.');
    }
}
