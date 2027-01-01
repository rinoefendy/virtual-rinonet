<?php

namespace App\Http\Middleware;

use App\Usecase\Ops\CentralAuthUsecase;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ImpersonationGuard
{
    public function __construct(private readonly CentralAuthUsecase $centralAuth) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        // Saat auto-login dari cookie Remember-Me, validasi ulang status aktif & role ke central_auth
        if (Auth::viaRemember() && ! $request->session()->has('impersonated_by')) {
            if (! $this->centralAuth->refreshSessionFromCentral(Auth::user())) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'login_error' => 'Akun Anda telah dinonaktifkan atau akses Virtual RinoNet telah dicabut.',
                ]);
            }
        }

        if (! $request->session()->has('impersonated_by')) {
            return $next($request);
        }

        $expiresAt = (int) $request->session()->get('impersonate_expires_at', 0);
        if ($expiresAt <= 0 || now()->timestamp > $expiresAt) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Sesi uji coba berakhir otomatis karena melewati batas waktu.',
                ], 401);
            }

            return redirect()->route('login')->withErrors([
                'login_error' => 'Sesi uji coba berakhir otomatis karena melewati batas waktu.',
            ]);
        }

        $mode = (string) $request->session()->get('impersonate_mode', 'readonly');
        $isReadMethod = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);

        if ($mode === 'readonly' && ! $isReadMethod) {
            if ($request->routeIs('logout', 'impersonate.extend')) {
                return $next($request);
            }

            $message = 'Mode Lihat Saja (Tanpa Simpan): aksi simpan diblokir, database tidak berubah.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            return back()->with('error', $message);
        }

        return $next($request);
    }
}
