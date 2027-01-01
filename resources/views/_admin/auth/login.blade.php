<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#052659">
  <title>Masuk - Virtual RinoNet</title>
  <link rel="manifest" href="{{ asset('favicon/site.webmanifest') }}">
  <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('favicon/apple-touch-icon.png') }}">
  <script>
    if (localStorage.getItem('vr_theme') === 'dark') document.documentElement.classList.add('dark');
  </script>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen flex items-center justify-center p-4 bg-[#EBF4FC] dark:bg-[#020817]">
  <main class="w-full max-w-md vr-glass rounded-3xl p-7 sm:p-8 space-y-6">
    <div class="flex items-center gap-3.5">
      <img src="{{ asset('images/rinonet-logo.png') }}" alt="Logo RinoNet" class="h-11 w-11 rounded-2xl object-contain bg-white p-1 shadow-sm border border-slate-200/70">
      <div>
        <h1 class="text-xl font-extrabold text-[#052659] dark:text-white tracking-tight">Virtual RinoNet</h1>
        <p class="text-xs text-slate-600 dark:text-slate-400">Operasional Tim, Absensi, Logbook & Gudang</p>
      </div>
    </div>

    @if ($errors->any())
      <div role="alert" class="rounded-2xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 px-4 py-3 text-sm text-rose-800 dark:text-rose-200">
        {{ $errors->first() }}
      </div>
    @endif

    <form method="POST" action="{{ route('login.post') }}" class="space-y-4">
      @csrf
      <div>
        <label for="email" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">Username atau Email</label>
        <input id="email" name="email" type="text" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="Masukkan username atau email"
          class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white">
      </div>

      <div>
        <label for="password" class="block text-xs font-semibold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">Password</label>
        <div style="position:relative;">
          <input id="password" name="password" type="password" required autocomplete="current-password" placeholder="Masukkan password"
            style="padding-right:48px;"
            class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3.5 py-2.5 text-sm text-slate-900 dark:text-white">
          <button type="button" id="toggle-password" aria-label="Tampilkan password" aria-pressed="false"
            style="position:absolute;right:2px;top:50%;transform:translateY(-50%);width:44px;height:44px;display:inline-flex;align-items:center;justify-content:center;border:0;background:transparent;padding:0;cursor:pointer;"
            class="rounded-lg text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white">
            <svg data-eye-open width="20" height="20" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
              <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
            </svg>
            <svg data-eye-closed width="20" height="20" style="display:none;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
              <path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
            </svg>
          </button>
        </div>
      </div>

      <label class="inline-flex items-center gap-2 min-h-[44px] text-xs text-slate-600 dark:text-slate-300 cursor-pointer select-none">
        <input type="hidden" name="remember" value="0">
        <input type="checkbox" name="remember" value="1" checked class="w-4 h-4 rounded border-slate-300 text-blue-700">
        Ingatkan masuk
      </label>

      <button type="submit" class="w-full min-h-[46px] rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white font-semibold text-sm shadow-lg shadow-blue-950/20 transition cursor-pointer">
        Masuk ke Virtual RinoNet
      </button>
    </form>
  </main>
  <script>
    (function () {
      const btn = document.getElementById('toggle-password');
      const input = document.getElementById('password');
      if (!btn || !input) return;
      btn.addEventListener('click', function () {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-pressed', show ? 'true' : 'false');
        btn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
        btn.querySelector('[data-eye-open]').style.display = show ? 'none' : 'block';
        btn.querySelector('[data-eye-closed]').style.display = show ? 'block' : 'none';
      });
    })();
  </script>
</body>
</html>
