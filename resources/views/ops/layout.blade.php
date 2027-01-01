@php
  use App\Usecase\Ops\CentralAuthUsecase;
  use App\Usecase\Ops\LocationMonitorUsecase;
  $canTeam = CentralAuthUsecase::can('payroll.manage') || CentralAuthUsecase::can('attendance.manage') || CentralAuthUsecase::can('logbook.manage');
  $canManageTasks = CentralAuthUsecase::can('logbook.manage');
  $canLogbook = CentralAuthUsecase::can('logbook.work') || CentralAuthUsecase::can('logbook.manage') || CentralAuthUsecase::can('finance.full_view');
  $canInventory = CentralAuthUsecase::can('inventory.view_basic') || CentralAuthUsecase::can('inventory.manage') || CentralAuthUsecase::can('finance.full_view');
  $canMonitorLocation = LocationMonitorUsecase::canMonitor();
  $invLabel = CentralAuthUsecase::can('inventory.manage') ? 'Gudang & Barcode' : (CentralAuthUsecase::can('finance.full_view') ? 'Gudang & Nota' : 'Tas & Stok');
  $roleLabel = session('vr_role', auth()->user()?->access_type === 1 ? 'superadmin' : 'staff');
  $isHomePage = request()->routeIs('ops.home');
  $isTechMobileNav = $roleLabel === 'teknisi';
  $enableLocHeartbeat = ! session()->has('impersonation') && ! in_array($roleLabel, ['superadmin', 'finance'], true);
  $navItems = [
    ['route' => 'ops.home', 'match' => ['ops.home', 'ops.logbook*'], 'label' => 'Operasional', 'short' => 'Operasional', 'show' => true],
    ['route' => 'ops.inventory', 'match' => ['ops.inventory*'], 'label' => $invLabel, 'short' => 'Gudang', 'show' => $canInventory],
    ['route' => 'ops.attendance', 'match' => ['ops.attendance*', 'ops.leaves*'], 'label' => 'Absensi & Libur', 'short' => 'Absensi', 'show' => true],
    ['route' => 'ops.location', 'match' => ['ops.location*'], 'label' => 'Pantau Lokasi', 'short' => 'Lokasi', 'show' => $canMonitorLocation],
    ['route' => 'ops.team', 'match' => ['ops.team*'], 'label' => 'Tim, Area & Kantor', 'short' => 'Tim & Area', 'show' => $canTeam],
  ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <meta name="theme-color" content="#052659">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Virtual RinoNet') - RinoNet</title>
  <link rel="manifest" href="{{ asset('favicon/site.webmanifest') }}">
  <link rel="icon" type="image/png" sizes="96x96" href="{{ asset('favicon/favicon-96x96.png') }}">
  <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('favicon/apple-touch-icon.png') }}">
  <script>
    if (localStorage.getItem('vr_theme') === 'dark') document.documentElement.classList.add('dark');
  </script>
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen antialiased" @if ($enableLocHeartbeat) data-vr-loc-heartbeat="1" @endif>
  @include('partials.impersonation_guard')
  @include('partials.password_change_prompt')
  <div class="min-h-screen lg:grid lg:grid-cols-[248px_1fr]">
    {{-- Desktop Deep Navy Sidebar --}}
    <aside class="hidden lg:flex lg:flex-col vr-sidebar text-white sticky top-0 h-screen py-6 pl-5">
      <div class="flex items-center gap-3 pr-5 mb-8">
        <img src="{{ asset('images/rinonet-logo.png') }}" alt="Logo RinoNet" class="h-10 w-10 rounded-xl bg-white p-1 object-contain shadow-sm">
        <div>
          <div class="font-extrabold text-base tracking-tight leading-tight">Virtual RinoNet</div>
          <div class="text-[11px] text-sky-200/80">Operasional Lapangan</div>
        </div>
      </div>

      <nav aria-label="Menu utama" class="flex-1 space-y-1.5">
        @foreach ($navItems as $item)
          @continue(! $item['show'])
          @php $active = request()->routeIs(...$item['match']); @endphp
          <a href="{{ route($item['route']) }}"
             class="flex items-center gap-3 px-4 min-h-[46px] text-sm transition {{ $active ? 'vr-nav-active' : 'text-sky-100/85 hover:bg-white/10 rounded-l-full' }}">
            <span>{{ $item['label'] }}</span>
          </a>
        @endforeach

        <div class="pt-4 pr-5">
          <div class="text-[10px] uppercase tracking-wider text-sky-300/60 px-3 mb-1.5">Fase Berikutnya</div>
          <div class="px-3 py-1.5 text-xs text-sky-200/50">Slip Gaji & Catatan (Fase 4)</div>
        </div>
      </nav>

      <div class="pr-5 pt-4 border-t border-white/15 space-y-3">
        <div class="text-xs text-sky-200/90">
          <div class="font-semibold text-white">{{ auth()->user()->name }}</div>
          <div class="text-[11px] opacity-80">Role: {{ $roleLabel }}</div>
        </div>
        <div class="flex gap-2">
          <button type="button" data-vr-theme-toggle class="flex-1 min-h-[38px] rounded-xl bg-white/10 hover:bg-white/20 text-xs font-semibold text-white cursor-pointer">
            Tema
          </button>
          <form method="POST" action="{{ route('logout') }}" class="flex-1">
            @csrf
            <button type="submit" class="w-full min-h-[38px] rounded-xl bg-white/10 hover:bg-white/20 text-xs font-semibold text-white cursor-pointer">
              Keluar
            </button>
          </form>
        </div>
      </div>
    </aside>

    {{-- Mobile Slide-Out Navy Drawer --}}
    <dialog id="vr-mobile-drawer" class="vr-drawer lg:hidden">
      <div class="h-full vr-sidebar text-white flex flex-col py-5 pl-5 pr-4">
        <div class="flex items-center justify-between gap-2 mb-6">
          <div class="flex items-center gap-2.5">
            <img src="{{ asset('images/rinonet-logo.png') }}" alt="Logo" class="h-9 w-9 rounded-xl bg-white p-1 object-contain">
            <div>
              <div class="font-extrabold text-sm leading-tight">Virtual RinoNet</div>
              <div class="text-[11px] text-sky-200/80">{{ auth()->user()->name }} · {{ $roleLabel }}</div>
            </div>
          </div>
          <button type="button" commandfor="vr-mobile-drawer" command="close" aria-label="Tutup menu"
            class="min-h-[38px] min-w-[38px] rounded-full bg-white/10 text-white font-bold cursor-pointer">✕</button>
        </div>

        <nav aria-label="Menu mobile drawer" class="flex-1 space-y-1.5">
          @foreach ($navItems as $item)
            @continue(! $item['show'])
            @php $active = request()->routeIs(...$item['match']); @endphp
            <a href="{{ route($item['route']) }}"
               class="flex items-center px-4 min-h-[46px] rounded-2xl text-sm font-semibold transition {{ $active ? 'bg-white text-[#052659]' : 'text-sky-100/90 hover:bg-white/10' }}">
              {{ $item['label'] }}
            </a>
          @endforeach
        </nav>

        <div class="pt-4 border-t border-white/15 flex gap-2">
          <button type="button" data-vr-theme-toggle class="flex-1 min-h-[42px] rounded-xl bg-white/10 text-xs font-semibold text-white cursor-pointer">
            Ganti Tema
          </button>
          <form method="POST" action="{{ route('logout') }}" class="flex-1">
            @csrf
            <button type="submit" class="w-full min-h-[42px] rounded-xl bg-rose-500/25 border border-rose-300/30 text-xs font-semibold text-white cursor-pointer">
              Keluar
            </button>
          </form>
        </div>
      </div>
    </dialog>

    {{-- Main Column --}}
    <div class="min-w-0 flex flex-col">
      {{-- Mobile Thin Top Bar on sub-pages: tombol menu ☰ konsisten di KIRI di semua halaman --}}
      @unless ($isHomePage)
        <header class="lg:hidden sticky top-0 z-30 bg-[#EBF4FC]/95 dark:bg-[#020817]/95 backdrop-blur-md border-b border-slate-200/70 dark:border-slate-800 px-3 h-14 flex items-center justify-between gap-2">
          <div class="flex items-center gap-2.5 min-w-0">
            <button type="button" commandfor="vr-mobile-drawer" command="show-modal" aria-label="Buka menu navigasi" class="vr-hdr-btn">
              <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 6h16M4 12h16M4 18h16" />
              </svg>
            </button>
            <h1 class="text-sm font-extrabold text-[#052659] dark:text-white truncate">@yield('page_title', 'Virtual RinoNet')</h1>
          </div>
          <div class="flex items-center gap-1.5 shrink-0">
            @if ($canManageTasks)
              <button type="button" commandfor="dlg-new-task" command="show-modal"
                class="min-h-[36px] px-3 rounded-xl bg-[#052659] text-white text-[11px] font-bold cursor-pointer">
                + Tugas
              </button>
            @endif
            <span data-vr-conn-pill class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white dark:bg-slate-800 border border-slate-200/80 dark:border-slate-700 text-[10px] font-bold text-slate-700 dark:text-slate-200">
              <span data-vr-conn-dot class="w-2 h-2 rounded-full bg-emerald-500"></span>
              <span data-vr-conn-text>Online</span>
            </span>
          </div>
        </header>
      @endunless

      {{-- Desktop Header --}}
      <header class="hidden lg:block sticky top-0 z-30 px-6 pt-3">
        <div class="vr-glass rounded-2xl px-4 py-2.5 flex items-center justify-between gap-3">
          <h1 class="text-lg font-extrabold text-[#052659] dark:text-white truncate">@yield('page_title', 'Virtual RinoNet')</h1>
          <div class="flex items-center gap-2">
            <span data-vr-conn-pill class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-slate-100 dark:bg-slate-800 text-[11px] font-semibold text-slate-700 dark:text-slate-200">
              <span data-vr-conn-dot class="w-2 h-2 rounded-full bg-emerald-500"></span>
              <span data-vr-conn-text>Terhubung</span>
            </span>
            @if ($canManageTasks)
              <button type="button" commandfor="dlg-new-task" command="show-modal"
                class="min-h-[40px] rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white px-3.5 text-xs font-bold shadow-sm cursor-pointer">
                + Tugas
              </button>
            @endif
            @yield('header_actions')
          </div>
        </div>
      </header>

      <main class="flex-1 p-3 sm:p-5 lg:p-6 {{ $isTechMobileNav ? 'pb-24 lg:pb-6' : '' }} space-y-4 max-w-[1440px] w-full mx-auto">
        {{-- Mobile action bar on sub-pages when actions exist --}}
        @unless ($isHomePage)
          @hasSection('header_actions')
            <div class="flex lg:hidden flex-wrap items-center gap-2">
              @yield('header_actions')
            </div>
          @endif
        @endunless

        @if (session('success'))
          <div role="status" class="rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 px-4 py-3 text-xs sm:text-sm font-medium text-emerald-900 dark:text-emerald-200">
            {{ session('success') }}
          </div>
        @endif

        @if (session('error'))
          <div role="alert" class="rounded-2xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 px-4 py-3 text-xs sm:text-sm font-medium text-rose-900 dark:text-rose-200">
            {{ session('error') }}
          </div>
        @endif

        @if ($errors->any())
          <div role="alert" class="rounded-2xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 px-4 py-3 text-xs sm:text-sm text-rose-900 dark:text-rose-200">
            <ul class="list-disc pl-4 space-y-0.5">
              @foreach ($errors->all() as $err)
                <li>{{ $err }}</li>
              @endforeach
            </ul>
          </div>
        @endif

        @yield('content')
      </main>
    </div>
  </div>
  @if ($isTechMobileNav)
    @include('partials.tech_bottom_nav')
  @endif

  @if ($enableLocHeartbeat)
    {{-- Modal Blokir GPS Mati (hanya tampil jika saklar tracking ON & GPS HP mati/ditolak) --}}
    <dialog id="dlg-gps-required" class="vr-dialog vr-dialog-center">
      <div class="bg-white dark:bg-slate-900 border border-rose-300 dark:border-rose-800 rounded-2xl shadow-2xl p-5 space-y-4">
        <div class="space-y-1">
          <h3 class="text-base font-extrabold text-rose-700 dark:text-rose-300">GPS Wajib Aktif</h3>
          <p id="vr-gps-block-msg" class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
            Lokasi / GPS di perangkat Anda sedang mati atau izin lokasi ditolak. Aktifkan GPS terlebih dahulu untuk melanjutkan menggunakan Virtual RinoNet.
          </p>
        </div>

        <div id="vr-gps-fix-guide" class="hidden rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 p-3 space-y-2 text-xs text-slate-700 dark:text-slate-200">
          <div class="font-bold text-[#052659] dark:text-sky-300">Cara Memperbaiki (2 Langkah):</div>
          <ol class="list-decimal pl-4 space-y-1">
            <li>Tarik panel atas HP Anda dan pastikan tombol <strong>Lokasi / GPS</strong> sudah <strong>ON</strong>.</li>
            <li>Di browser (Chrome/Safari), ketuk ikon <strong>Pengaturan / Gembok</strong> di sebelah kiri alamat <code>vr.megadigital.pro</code> &rarr; pilih <strong>Izin (Permissions)</strong> &rarr; aktifkan <strong>Lokasi (Location)</strong>.</li>
          </ol>
        </div>

        <div class="flex flex-wrap items-center gap-2 pt-1">
          <button type="button" id="vr-gps-fix-btn"
            class="flex-1 min-h-[44px] px-4 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs font-bold text-slate-800 dark:text-white cursor-pointer">
            Perbaiki
          </button>
          <button type="button" id="vr-gps-retry-btn"
            class="flex-1 min-h-[44px] px-4 rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white text-xs font-bold cursor-pointer">
            Cek Ulang GPS
          </button>
        </div>
      </div>
    </dialog>
  @endif

  @if ($canManageTasks)
    {{-- Dialog Global Buat Tugas Baru (tersedia di semua halaman untuk Admin/Owner; dikunci dari klik luar) --}}
    <dialog id="dlg-new-task" class="vr-dialog vr-dialog-center" closedby="closerequest">
      <div class="vr-glass rounded-3xl p-5 sm:p-6 space-y-4 max-h-[88dvh] overflow-y-auto">
        <div class="flex items-center justify-between gap-2">
          <div>
            <h3 class="text-base font-bold text-[#052659] dark:text-white">Buat Tugas Baru</h3>
            <p class="text-xs text-slate-500">Tugas baru otomatis masuk status Baru untuk diambil teknisi.</p>
          </div>
          <button type="button" commandfor="dlg-new-task" command="close" aria-label="Tutup form tugas"
            class="min-h-[40px] min-w-[40px] rounded-xl text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">✕</button>
        </div>

        <form method="POST" action="{{ route('ops.logbook.store') }}" enctype="multipart/form-data" class="space-y-3 text-xs">
          @csrf
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
            <div>
              <label for="vr-job-type-select" class="block font-semibold mb-1">Jenis Pekerjaan</label>
              <select id="vr-job-type-select" name="sub_type" required class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="">-- Pilih Pekerjaan --</option>
                @foreach ($globalSubTypeGroups ?? [] as $groupCode => $items)
                  <optgroup label="{{ str_replace('_', ' ', $groupCode) }}">
                    @foreach ($items as $sub)
                      <option value="{{ $sub }}" data-cat="{{ $groupCode }}">{{ $sub }}</option>
                    @endforeach
                  </optgroup>
                @endforeach
              </select>
            </div>
            <div>
              <label for="vr-new-work-date" class="block font-semibold mb-1">Tanggal</label>
              <input id="vr-new-work-date" name="work_date" type="date" value="{{ now('Asia/Jakarta')->toDateString() }}" class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
            <div>
              <label for="vr-new-session" class="block font-semibold mb-1">Sesi</label>
              <select id="vr-new-session" name="session" class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="pagi" @selected(now('Asia/Jakarta')->hour < 12)>Pagi</option>
                <option value="siang" @selected(now('Asia/Jakarta')->hour >= 12)>Siang</option>
              </select>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div class="relative">
              <label for="vr-new-customer-name" class="block font-semibold mb-1">Nama Pelanggan</label>
              <input id="vr-new-customer-name" name="customer_name" type="text" required autocomplete="off"
                placeholder="Ketik nama (otomatis cari data lama)..."
                class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
              <div id="vr-customer-suggest" class="hidden absolute z-30 left-0 right-0 mt-1 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 shadow-lg max-h-48 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800"></div>
            </div>
            <div>
              <label for="vr-new-area-id" class="block font-semibold mb-1">Area</label>
              <select id="vr-new-area-id" name="area_id" class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="">Pilih area...</option>
                @foreach ($globalTaskAreas ?? [] as $ar)
                  <option value="{{ $ar->id }}">{{ $ar->name }}</option>
                @endforeach
              </select>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div>
              <label for="vr-gmaps-input" class="block font-semibold mb-1">Link Google Maps <span id="vr-inst-req-1" class="hidden text-rose-600">*Wajib</span></label>
              <input id="vr-gmaps-input" name="gmaps_url" type="text" placeholder="Paste link / share lokasi Maps..." class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
            <div>
              <label for="vr-wa-input" class="block font-semibold mb-1">Nomor WA Pelanggan <span id="vr-inst-req-2" class="hidden text-rose-600">*Wajib</span></label>
              <input id="vr-wa-input" name="whatsapp" type="text" placeholder="0812... atau link wa.me/..." class="w-full min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
          </div>

          <div>
            <label for="vr-new-notes" class="block font-semibold mb-1">Keterangan / Kendala</label>
            <textarea id="vr-new-notes" name="notes" rows="2" placeholder="Contoh: LOS merah, WiFi lemot, atau Admin/Free..." class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 p-3"></textarea>
          </div>

          {{-- Kolom Khusus Whatsapp (keluhan selesai via WA oleh Admin -> langsung masuk Logbook) --}}
          <div id="vr-wa-solution-wrap" class="hidden rounded-2xl border border-emerald-300/80 dark:border-emerald-800 bg-emerald-50/50 dark:bg-emerald-950/20 p-3.5 space-y-2">
            <div class="text-xs font-extrabold text-emerald-900 dark:text-emerald-200">Penanganan via WhatsApp (Selesai oleh Admin)</div>
            <p class="text-[11px] text-slate-600 dark:text-slate-300">Catatan ini otomatis berstatus Selesai dan langsung masuk ke Logbook (tidak muncul di daftar Tugas teknisi). Link Maps &amp; Nomor WA bersifat opsional.</p>
            <div>
              <label for="vr-wa-completion-notes" class="block font-semibold mb-1 text-slate-700 dark:text-slate-200">Penanganan / Solusi Admin (Opsional)</label>
              <textarea id="vr-wa-completion-notes" name="completion_notes" rows="2" placeholder="Contoh: Pandu restart modem via WA, koneksi kembali normal..."
                class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 p-2.5"></textarea>
            </div>
          </div>

          {{-- Blok Analisa Awal Khusus Maintenance --}}
          <input type="hidden" name="has_maintenance_meta" id="vr-has-maint-meta" value="0">
          <div id="vr-maint-fields" class="hidden rounded-2xl border border-amber-300/80 dark:border-amber-800 bg-amber-50/50 dark:bg-amber-950/20 p-3.5 space-y-3">
            <div class="flex items-center justify-between gap-2">
              <div class="text-xs font-extrabold text-amber-900 dark:text-amber-200">Analisa Awal Admin (Khusus Maintenance)</div>
            </div>

            {{-- Tagihan & Tanggal Lunas --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              <div>
                <span class="block font-semibold mb-1 text-slate-700 dark:text-slate-200">Status Tagihan</span>
                <div class="grid grid-cols-2 gap-1.5">
                  <label class="flex items-center justify-center gap-1.5 min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 cursor-pointer has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50 dark:has-[:checked]:bg-emerald-950/40">
                    <input type="radio" name="billing_status" value="lunas" class="text-emerald-600">
                    <span class="font-bold">Lunas</span>
                  </label>
                  <label class="flex items-center justify-center gap-1.5 min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 cursor-pointer has-[:checked]:border-rose-600 has-[:checked]:bg-rose-50 dark:has-[:checked]:bg-rose-950/40">
                    <input type="radio" name="billing_status" value="belum_lunas" class="text-rose-600">
                    <span class="font-bold">Belum Lunas</span>
                  </label>
                </div>
              </div>
              <div id="vr-billing-date-wrap" class="hidden">
                <label for="vr-billing-paid-date" class="block font-semibold mb-1 text-slate-700 dark:text-slate-200">Tanggal Lunas</label>
                <input id="vr-billing-paid-date" name="billing_paid_date" type="date"
                  class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
              </div>
            </div>

            {{-- OLT Status & Redaman Fiber Optik --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
              <div>
                <span class="block font-semibold mb-1 text-slate-700 dark:text-slate-200">Status OLT</span>
                <div class="grid grid-cols-2 gap-1.5">
                  <label class="flex items-center justify-center gap-1.5 min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 cursor-pointer has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50 dark:has-[:checked]:bg-emerald-950/40">
                    <input type="radio" name="olt_status" value="online" class="text-emerald-600">
                    <span class="font-bold">Online</span>
                  </label>
                  <label class="flex items-center justify-center gap-1.5 min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 cursor-pointer has-[:checked]:border-rose-600 has-[:checked]:bg-rose-50 dark:has-[:checked]:bg-rose-950/40">
                    <input type="radio" name="olt_status" value="offline" class="text-rose-600">
                    <span class="font-bold">Offline</span>
                  </label>
                </div>
              </div>
              <div>
                <label for="vr-olt-rx-input" class="flex items-center justify-between font-semibold mb-1 text-slate-700 dark:text-slate-200">
                  <span>Redaman Optik</span>
                  <span id="vr-olt-rx-preview" class="text-[11px] font-mono font-bold text-[#052659] dark:text-sky-300"></span>
                </label>
                <div class="relative flex items-center">
                  <span class="absolute left-3 font-mono font-bold text-slate-500">-</span>
                  <input id="vr-olt-rx-input" name="olt_rx_raw" type="text" inputmode="decimal" placeholder="Ketik angka, mis. 25 atau 23.5"
                    class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 pl-6 pr-12">
                  <span class="absolute right-3 text-[11px] font-semibold text-slate-400">dBm</span>
                </div>
              </div>
            </div>

            {{-- Centang Traffic & Ping --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
              <label class="flex items-center justify-between gap-2 min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 cursor-pointer">
                <span class="inline-flex items-center gap-2">
                  <input id="vr-cb-traffic" type="checkbox" name="traffic_normal" value="1" class="rounded border-slate-300 text-emerald-600 w-4 h-4">
                  <span class="font-bold text-slate-800 dark:text-slate-100">Traffic</span>
                </span>
                <span id="vr-traffic-preview" class="text-[11px] font-semibold text-rose-600 dark:text-rose-300">Traffic Tidak Normal</span>
              </label>
              <label class="flex items-center justify-between gap-2 min-h-[44px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 cursor-pointer">
                <span class="inline-flex items-center gap-2">
                  <input id="vr-cb-ping" type="checkbox" name="ping_normal" value="1" class="rounded border-slate-300 text-emerald-600 w-4 h-4">
                  <span class="font-bold text-slate-800 dark:text-slate-100">Ping</span>
                </span>
                <span id="vr-ping-preview" class="text-[11px] font-semibold text-rose-600 dark:text-rose-300">Ping Tidak Normal</span>
              </label>
            </div>

            {{-- 2 Foto Screenshot Percakapan --}}
            <div>
              <label for="vr-chat-photos" class="block font-semibold mb-1 text-slate-700 dark:text-slate-200">Screenshot Percakapan (Maks. 2 Foto, opsional)</label>
              <input id="vr-chat-photos" type="file" name="chat_photos[]" accept="image/*" multiple data-compress-photo
                class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs">
              <p class="text-[11px] text-slate-500 mt-1">Foto otomatis dihapus 40 hari setelah maintenance selesai dikerjakan.</p>
            </div>

            {{-- Note Tambahan --}}
            <div>
              <label for="vr-extra-note" class="block font-semibold mb-1 text-slate-700 dark:text-slate-200">Note Tambahan (Opsional)</label>
              <textarea id="vr-extra-note" name="extra_note" rows="2" placeholder="Catatan ekstra untuk teknisi (jam kunjungan, patokan rumah, dll)..."
                class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 p-2.5"></textarea>
            </div>
          </div>

          <div class="flex justify-end gap-2 pt-1">
            <button type="button" commandfor="dlg-new-task" command="close" class="min-h-[44px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
            <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-[#052659] text-white font-bold cursor-pointer">Simpan Tugas</button>
          </div>
        </form>
      </div>
    </dialog>
  @endif

  {{-- Shared Photo Lightbox (untuk memperbesar foto screenshot chat maintenance) --}}
  <dialog id="dlg-photo-zoom" class="vr-dialog vr-dialog-center" closedby="any">
    <div class="vr-glass rounded-3xl p-3 sm:p-4 space-y-2.5">
      <div class="flex items-center justify-between gap-2">
        <span id="vr-zoom-title" class="text-xs font-bold text-[#052659] dark:text-white">Screenshot Percakapan</span>
        <button type="button" commandfor="dlg-photo-zoom" command="close" aria-label="Tutup foto"
          class="min-h-[38px] min-w-[38px] rounded-xl text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">✕</button>
      </div>
      <img id="vr-zoom-img" src="" alt="Screenshot percakapan pelanggan" class="max-h-[75dvh] w-auto mx-auto rounded-2xl object-contain">
    </div>
  </dialog>

  <script defer src="{{ asset('js/a2hs-popover.js') }}"></script>
</body>
</html>
