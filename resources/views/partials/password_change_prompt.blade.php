@if (session('vr_must_change_password') && ! session('impersonated_by'))
<dialog id="dlg-must-change-pw" class="rounded-2xl p-0 w-[min(92vw,420px)] shadow-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 backdrop:bg-slate-950/60">
  <form method="POST" action="{{ route('auth.change_password') }}" class="p-5 space-y-4">
    @csrf
    <div>
      <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200">
        Rekomendasi Keamanan
      </span>
      <h2 class="mt-2 text-base font-bold text-[#052659] dark:text-white">Ganti Password Default Anda</h2>
      <p class="mt-1 text-xs text-slate-600 dark:text-slate-300">
        Akun Anda masih memakai password awal hasil migrasi. Disarankan segera menggantinya agar akun pribadi Anda tetap aman.
      </p>
    </div>

    @if ($errors->has('new_password'))
      <div class="rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 px-3 py-2 text-xs text-rose-700 dark:text-rose-200">
        {{ $errors->first('new_password') }}
      </div>
    @endif

    <div class="space-y-3">
      <div>
        <label for="vr-new-pw" class="block text-xs font-semibold text-slate-700 dark:text-slate-200 mb-1">Password Baru (min. 8 karakter)</label>
        <input id="vr-new-pw" name="new_password" type="password" required minlength="8" autocomplete="new-password"
          class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 text-sm text-slate-900 dark:text-white">
      </div>
      <div>
        <label for="vr-new-pw-confirm" class="block text-xs font-semibold text-slate-700 dark:text-slate-200 mb-1">Ulangi Password Baru</label>
        <input id="vr-new-pw-confirm" name="new_password_confirmation" type="password" required minlength="8" autocomplete="new-password"
          class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-3 text-sm text-slate-900 dark:text-white">
      </div>
    </div>

    <div class="flex items-center justify-end gap-2 pt-1">
      <button type="button" id="btn-skip-change-pw"
        class="min-h-[44px] px-4 rounded-xl border border-slate-300 dark:border-slate-600 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
        Nanti Saja
      </button>
      <button type="submit"
        class="min-h-[44px] px-4 rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white text-xs font-semibold cursor-pointer">
        Simpan Password Baru
      </button>
    </div>
  </form>
</dialog>
<script>
  (function () {
    const dlg = document.getElementById('dlg-must-change-pw');
    if (!dlg) return;
    const dismissedKey = 'vr_pw_prompt_dismissed';
    if (!sessionStorage.getItem(dismissedKey) && typeof dlg.showModal === 'function') {
      dlg.showModal();
    }
    const skip = document.getElementById('btn-skip-change-pw');
    if (skip) {
      skip.addEventListener('click', function () {
        sessionStorage.setItem(dismissedKey, '1');
        dlg.close();
      });
    }
  })();
</script>
@endif
