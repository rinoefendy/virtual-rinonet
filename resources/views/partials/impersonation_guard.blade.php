@if (session('impersonated_by'))
  @php
    $impMode = (string) session('impersonate_mode', 'readonly');
    $impIsReadonly = $impMode === 'readonly';
    $impActor = (string) session('impersonated_by');
    $impRole = (string) session('impersonate_role', session('vr_role', session('central_role', 'user')));
    $impExpiresAt = (int) session('impersonate_expires_at', now()->addMinutes(32)->timestamp);
    $impTargetName = auth()->user()?->name ?? auth()->user()?->email ?? 'User';
    $impStorageKey = 'imp_exp_' . md5(config('session.cookie', 'app') . '|' . (string) auth()->id());
  @endphp

  <div id="imp-guard-bar"
       role="status"
       style="position:sticky;top:0;z-index:120;background:{{ $impIsReadonly ? '#0c4a6e' : '#9a3412' }};color:#ffffff;padding:8px 14px;font-size:12px;line-height:1.4;border-bottom:1px solid rgba(255,255,255,0.2);">
    <div style="max-width:1440px;margin:0 auto;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;">
      <div style="display:flex;flex-wrap:wrap;align-items:center;gap:8px;">
        <span style="display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-weight:700;font-size:11px;background:rgba(255,255,255,0.18);">
          {{ $impIsReadonly ? 'Lihat Saja (Tanpa Simpan)' : 'Akses Penuh (Simpan ke DB)' }}
        </span>
        <span>
          Masuk sebagai <strong>{{ $impTargetName }}</strong> ({{ $impRole }}) oleh {{ $impActor }}
        </span>
        <span style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-weight:700;opacity:0.95;">
          · Sisa <span id="imp-countdown-bar">--:--</span>
        </span>
      </div>
      <form id="imp-logout-form" method="POST" action="{{ route('logout') }}" style="margin:0;">
        @csrf
        <button type="submit"
                style="min-height:32px;padding:4px 12px;border-radius:8px;border:1px solid rgba(255,255,255,0.35);background:rgba(255,255,255,0.14);color:#ffffff;font-weight:700;font-size:12px;cursor:pointer;">
          Keluar
        </button>
      </form>
    </div>
  </div>

  <dialog id="imp-timeout-dialog"
          style="padding:0;border:none;border-radius:20px;max-width:420px;width:calc(100% - 24px);box-shadow:0 24px 60px rgba(2,16,36,0.35);background:#ffffff;color:#0f172a;margin:auto;">
    <div style="padding:20px 22px;display:flex;flex-direction:column;gap:14px;">
      <div>
        <div style="font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:0.06em;color:#b45309;">Konfirmasi Sesi Uji Coba</div>
        <h3 style="margin:4px 0 0;font-size:17px;font-weight:800;color:#052659;">Lanjutkan Sesi?</h3>
      </div>
      <p style="margin:0;font-size:13px;color:#334155;line-height:1.5;">
        Anda sedang masuk sebagai <strong>{{ $impTargetName }}</strong> ({{ $impIsReadonly ? 'Lihat Saja' : 'Akses Penuh' }}).
        Sesi akan otomatis keluar dalam
        <strong id="imp-countdown-modal" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;color:#b91c1c;">02:00</strong>
        jika tidak ada respons.
      </p>
      <div style="display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;padding-top:4px;">
        <button type="button" id="imp-btn-logout-now"
                style="min-height:42px;padding:0 14px;border-radius:12px;border:1px solid #cbd5e1;background:#ffffff;color:#334155;font-weight:700;font-size:12px;cursor:pointer;">
          Keluar Sekarang
        </button>
        <button type="button" id="imp-btn-extend"
                style="min-height:42px;padding:0 16px;border-radius:12px;border:none;background:#052659;color:#ffffff;font-weight:700;font-size:12px;cursor:pointer;">
          Lanjut 30 Menit
        </button>
      </div>
    </div>
  </dialog>

  <script>
    (function () {
      const storageKey = @json($impStorageKey);
      const extendUrl = @json(route('impersonate.extend'));
      const csrfToken = @json(csrf_token());
      const barCountdown = document.getElementById('imp-countdown-bar');
      const modalCountdown = document.getElementById('imp-countdown-modal');
      const dialog = document.getElementById('imp-timeout-dialog');
      const logoutForm = document.getElementById('imp-logout-form');
      const btnExtend = document.getElementById('imp-btn-extend');
      const btnLogoutNow = document.getElementById('imp-btn-logout-now');

      let expiresAtMs = {{ $impExpiresAt }} * 1000;
      let loggingOut = false;

      try {
        const stored = Number(localStorage.getItem(storageKey) || 0);
        if (stored > expiresAtMs) expiresAtMs = stored;
        localStorage.setItem(storageKey, String(expiresAtMs));
      } catch (_) {}

      const fmt = (ms) => {
        const total = Math.max(0, Math.ceil(ms / 1000));
        const m = String(Math.floor(total / 60)).padStart(2, '0');
        const s = String(total % 60).padStart(2, '0');
        return `${m}:${s}`;
      };

      const doAutoLogout = () => {
        if (loggingOut) return;
        loggingOut = true;
        try { localStorage.removeItem(storageKey); } catch (_) {}
        if (logoutForm) logoutForm.submit();
      };

      const tick = () => {
        const remaining = expiresAtMs - Date.now();
        if (barCountdown) barCountdown.textContent = fmt(remaining);
        if (modalCountdown) modalCountdown.textContent = fmt(remaining);

        if (remaining <= 0) {
          doAutoLogout();
          return;
        }

        if (remaining <= 120000 && dialog && !dialog.open && typeof dialog.showModal === 'function') {
          dialog.showModal();
        }
      };

      if (btnLogoutNow) {
        btnLogoutNow.addEventListener('click', doAutoLogout);
      }

      if (btnExtend) {
        btnExtend.addEventListener('click', async () => {
          btnExtend.disabled = true;
          btnExtend.textContent = 'Memperpanjang...';
          try {
            const res = await fetch(extendUrl, {
              method: 'POST',
              headers: {
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json',
              },
            });
            if (!res.ok) {
              doAutoLogout();
              return;
            }
            const data = await res.json();
            if (data && data.expires_at) {
              expiresAtMs = Number(data.expires_at) * 1000;
              try { localStorage.setItem(storageKey, String(expiresAtMs)); } catch (_) {}
              if (dialog && dialog.open) dialog.close();
              tick();
            }
          } catch (_) {
            doAutoLogout();
          } finally {
            btnExtend.disabled = false;
            btnExtend.textContent = 'Lanjut 30 Menit';
          }
        });
      }

      window.addEventListener('storage', (e) => {
        if (e.key === storageKey && e.newValue) {
          const synced = Number(e.newValue);
          if (synced > expiresAtMs) {
            expiresAtMs = synced;
            if (dialog && dialog.open && (expiresAtMs - Date.now()) > 120000) {
              dialog.close();
            }
            tick();
          }
        }
      });

      tick();
      setInterval(tick, 1000);
    })();
  </script>
@endif
