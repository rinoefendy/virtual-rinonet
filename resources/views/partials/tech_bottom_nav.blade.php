@php
  $magicIdx = match (true) {
      request()->routeIs('ops.inventory*') => 1,
      request()->routeIs('ops.leaves*') => 3,
      request()->routeIs('ops.attendance*') => 4,
      default => 0,
  };
@endphp

<nav aria-label="Navigasi cepat teknisi" class="lg:hidden vr-magic-nav" data-magic-nav style="--idx: {{ $magicIdx }};">
  <div class="vr-magic-indicator" aria-hidden="true">
    <div class="vr-magic-orb"></div>
  </div>

  <ul class="vr-magic-list">
    {{-- 1. Tugas / Operasional --}}
    <li class="vr-magic-item {{ $magicIdx === 0 ? 'is-active' : '' }}" data-magic-idx="0">
      <a href="{{ route('ops.home') }}" class="vr-magic-btn" aria-current="{{ $magicIdx === 0 ? 'page' : 'false' }}">
        <span class="vr-magic-icon" aria-hidden="true">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.1">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6.5h-5V21H4a1 1 0 01-1-1v-9.5z" />
          </svg>
        </span>
        <span class="vr-magic-label">Tugas</span>
      </a>
    </li>

    {{-- 2. Stok / Tas --}}
    <li class="vr-magic-item {{ $magicIdx === 1 ? 'is-active' : '' }}" data-magic-idx="1">
      <a href="{{ route('ops.inventory') }}" class="vr-magic-btn" aria-current="{{ $magicIdx === 1 ? 'page' : 'false' }}">
        <span class="vr-magic-icon" aria-hidden="true">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.1">
            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
          </svg>
        </span>
        <span class="vr-magic-label">Stok</span>
      </a>
    </li>

    {{-- 3. Tengah: Lapor Cepat / Kamera Tugas --}}
    <li class="vr-magic-item" data-magic-idx="2">
      <button type="button" data-open-quick-report class="vr-magic-btn" aria-label="Lapor cepat tugas dengan kamera">
        <span class="vr-magic-icon" aria-hidden="true">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.1">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h2.2l1.2-2h7.2l1.2 2H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
            <circle cx="12" cy="13.5" r="3.2" />
          </svg>
        </span>
        <span class="vr-magic-label">Lapor</span>
      </button>
    </li>

    {{-- 4. Jadwal Libur & Izin --}}
    <li class="vr-magic-item {{ $magicIdx === 3 ? 'is-active' : '' }}" data-magic-idx="3">
      <a href="{{ route('ops.leaves') }}" class="vr-magic-btn" aria-current="{{ $magicIdx === 3 ? 'page' : 'false' }}">
        <span class="vr-magic-icon" aria-hidden="true">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.1">
            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
          </svg>
        </span>
        <span class="vr-magic-label">Libur</span>
      </a>
    </li>

    {{-- 5. Absen Foto Langsung --}}
    <li class="vr-magic-item {{ $magicIdx === 4 ? 'is-active' : '' }}" data-magic-idx="4">
      <a href="{{ route('ops.attendance', ['open_cam' => 1]) }}" class="vr-magic-btn" aria-current="{{ $magicIdx === 4 ? 'page' : 'false' }}">
        <span class="vr-magic-icon" aria-hidden="true">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.1">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" />
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 7h2l1.5-2h9L18 7h2a2 2 0 012 2v9a2 2 0 01-2 2H4a2 2 0 01-2-2V9a2 2 0 012-2z" />
          </svg>
        </span>
        <span class="vr-magic-label">Absen</span>
      </a>
    </li>
  </ul>
</nav>

{{-- Modal Lapor Cepat Tugas (Pilih Tugas -> Foto Kamera Opsional + Keterangan Manual) --}}
<dialog id="dlg-quick-report" class="vr-dialog vr-dialog-center" closedby="closerequest">
  <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-xl p-5 space-y-4">
    <div class="flex items-start justify-between gap-2">
      <div>
        <h3 class="text-base font-bold text-slate-900 dark:text-white">Lapor Cepat Tugas</h3>
        <p class="text-xs text-slate-500 mt-0.5">Pilih tugas aktif, ambil foto jika perlu, lalu tulis keterangan.</p>
      </div>
      <button type="button" commandfor="dlg-quick-report" command="close" aria-label="Tutup"
        class="min-h-[38px] min-w-[38px] rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">✕</button>
    </div>

    <div id="vr-qr-loading" class="py-5 text-center text-xs text-slate-500">Memuat daftar tugas aktif...</div>

    <div id="vr-qr-empty" class="hidden py-5 text-center space-y-2 text-xs text-slate-500">
      <p>Tidak ada tugas aktif (Instalasi / Maintenance) saat ini.</p>
      <a href="{{ route('ops.logbook', ['tab' => 'ambil_modem']) }}" class="inline-flex items-center px-3.5 min-h-[38px] rounded-xl bg-slate-100 dark:bg-slate-800 font-semibold text-[#052659] dark:text-sky-300">
        Buka Daftar Ambil Modem
      </a>
    </div>

    <form id="vr-qr-form" method="POST" action="" enctype="multipart/form-data" class="hidden space-y-3.5 text-xs">
      @csrf
      <div>
        <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1.5">1. Pilih Tugas Aktif</label>
        <div id="vr-qr-task-list" class="space-y-1.5 max-h-44 overflow-y-auto pr-0.5"></div>
      </div>

      <div>
        <label for="vr-qr-photo" class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">2. Foto Kamera (Opsional)</label>
        <input id="vr-qr-photo" type="file" name="photo" accept="image/*" capture="environment" data-compress-photo
          class="w-full min-h-[44px] rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/70 px-3 py-2 text-xs">
      </div>

      <div>
        <label for="vr-qr-notes" class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">3. Keterangan Hasil</label>
        <textarea id="vr-qr-notes" name="completion_notes" rows="3" required placeholder="Tulis penanganan atau kondisi di lapangan..."
          class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/70 p-3 text-xs text-slate-900 dark:text-white"></textarea>
      </div>

      <div class="flex justify-end gap-2 pt-1">
        <button type="button" commandfor="dlg-quick-report" command="close" class="min-h-[44px] px-4 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold cursor-pointer">Batal</button>
        <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold cursor-pointer">Tandai Selesai</button>
      </div>
    </form>
  </div>
</dialog>
