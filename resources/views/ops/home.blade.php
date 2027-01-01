@extends('ops.layout')

@php
  use App\Usecase\Ops\CentralAuthUsecase;
  $user = auth()->user();
  $roleLabel = session('vr_role', $user?->access_type === 1 ? 'superadmin' : 'teknisi');
  $canManageLogbook = CentralAuthUsecase::can('logbook.manage');
  $canWorkLogbook = CentralAuthUsecase::can('logbook.work');
  $notifCount = (int) ($unreadNotifCount ?? 0);
@endphp

@section('title', 'Operasional - Tugas')
@section('page_title', 'Operasional')

@section('header_actions')
  <div class="flex items-center gap-2">
    <button type="button" commandfor="dlg-announcements" command="show-modal" aria-label="Buka pengumuman"
      class="relative min-h-[40px] min-w-[40px] rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 inline-flex items-center justify-center text-[#052659] dark:text-sky-200 cursor-pointer">
      <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
      </svg>
      <span data-vr-bell-badge class="{{ $notifCount > 0 ? 'inline-flex' : 'hidden' }} absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-extrabold items-center justify-center">{{ $notifCount }}</span>
    </button>
  </div>
@endsection

@section('content')
  <div class="space-y-4">
    {{-- Mobile Header dengan Ikon Lonceng Pengumuman (ala Virtual Sencha) --}}
    <header class="lg:hidden flex items-center justify-between gap-2.5 pt-0.5">
      <div class="flex items-center gap-2.5 min-w-0">
        <button type="button" commandfor="vr-mobile-drawer" command="show-modal" aria-label="Buka menu navigasi" class="vr-hdr-btn">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 6h16M4 12h16M4 18h16" />
          </svg>
        </button>
        <div class="min-w-0">
          <h1 class="text-base font-extrabold text-[#052659] dark:text-white leading-tight truncate">
            Halo, {{ $myEmployee->full_name ?? $user->name }}
          </h1>
          <p class="text-[11px] font-medium text-slate-500 dark:text-slate-400">
            {{ \Carbon\Carbon::now('Asia/Jakarta')->locale('id')->translatedFormat('l, d F') }} · {{ $roleLabel }}
          </p>
        </div>
      </div>
      <div class="flex items-center gap-1.5 shrink-0">
        @if ($canManageLogbook)
          <button type="button" commandfor="dlg-new-task" command="show-modal"
            class="min-h-[38px] px-3 rounded-xl bg-[#052659] text-white text-[11px] font-bold cursor-pointer">
            + Tugas
          </button>
        @endif
        <span data-vr-conn-pill class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-[10px] font-bold">
          <span data-vr-conn-dot class="w-2 h-2 rounded-full bg-emerald-500"></span>
          <span data-vr-conn-text>Online</span>
        </span>
        <button type="button" commandfor="dlg-announcements" command="show-modal" aria-label="Buka pengumuman"
          class="relative vr-hdr-btn">
          <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
          </svg>
          <span data-vr-bell-badge class="{{ $notifCount > 0 ? 'inline-flex' : 'hidden' }} absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-extrabold items-center justify-center border-2 border-[#EBF4FC]">{{ $notifCount }}</span>
        </button>
      </div>
    </header>

    {{-- 3 Tab Header Utama: Tugas | Logbook | Ambil Modem --}}
    @include('partials.ops_tabs', ['opsTab' => 'tugas'])

    {{-- Kartu Statistik Pelanggan (tanpa kata LIVE, pill = Pertumbuhan Bulan Ini) --}}
    @if (! empty($growth))
      @php
        $prevNet = (int) ($growth['prev_net'] ?? 0);
        $prevNetStr = $prevNet > 0 ? '+' . $prevNet : (string) $prevNet;
        $curNet = (int) ($growth['cur_net'] ?? 0);
        $curNetStr = $curNet > 0 ? '+' . $curNet : (string) $curNet;
      @endphp
      <section aria-label="Statistik pelanggan" class="vr-hero px-5 py-5 text-center space-y-4">
        <div>
          <div class="text-[10px] font-bold uppercase tracking-widest text-sky-200/85">Statistik Pelanggan</div>
          <div class="text-5xl sm:text-6xl font-black tracking-tight text-white mt-1">{{ number_format((int) $growth['live_total'], 0, ',', '.') }}</div>
          <div class="mt-2.5 inline-flex items-center px-5 py-1 rounded-full bg-white/15 border border-white/20 text-[11px] font-bold uppercase tracking-wider text-white">
            Pertumbuhan Bulan Ini: {{ $curNetStr }}
          </div>
        </div>

        <div class="grid grid-cols-3 divide-x divide-white/15 pt-3 border-t border-white/15">
          <div class="px-2 py-1">
            <div class="text-[10px] font-bold uppercase tracking-wider text-sky-200/80">Pertumbuhan (Lalu)</div>
            <div class="text-xl sm:text-2xl font-extrabold text-white mt-1">{{ $prevNetStr }}</div>
          </div>
          <button type="button" commandfor="dlg-growth-stopped" command="show-modal"
            class="px-2 py-1 hover:bg-white/10 rounded-xl transition cursor-pointer">
            <div class="text-[10px] font-bold uppercase tracking-wider text-sky-200/80">Berhenti (Ini)</div>
            <div class="text-xl sm:text-2xl font-extrabold text-white mt-1">-{{ $growth['cur_stopped'] }}</div>
          </button>
          <button type="button" commandfor="dlg-growth-installed" command="show-modal"
            class="px-2 py-1 hover:bg-white/10 rounded-xl transition cursor-pointer">
            <div class="text-[10px] font-bold uppercase tracking-wider text-sky-200/80">Pasang Baru (Ini)</div>
            <div class="text-xl sm:text-2xl font-extrabold text-white mt-1">+{{ $growth['cur_installed'] }}</div>
          </button>
        </div>
      </section>

      <dialog id="dlg-growth-installed" class="vr-dialog vr-dialog-center" closedby="any">
        <div class="vr-glass rounded-3xl p-5 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <div>
              <h3 class="text-base font-bold text-[#052659] dark:text-white">Terpasang {{ $growth['cur_month_label'] }} (+{{ $growth['cur_installed'] }})</h3>
              <p class="text-xs text-slate-500">Pasang Baru & Berlangganan Kembali</p>
            </div>
            <button type="button" commandfor="dlg-growth-installed" command="close" class="min-h-[40px] min-w-[40px] rounded-xl text-slate-500 focus:outline-none cursor-pointer">✕</button>
          </div>
          <div class="space-y-2 max-h-[60dvh] overflow-y-auto text-xs">
            @forelse ($growth['installed_list'] as $item)
              <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-3">
                <div class="flex items-center justify-between gap-2">
                  <strong class="text-slate-900 dark:text-white">{{ $item->customer_name }}</strong>
                  <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">{{ $item->sub_type }}</span>
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">{{ $item->work_date }} · {{ $item->area_name ?: '-' }}</div>
                @if ($item->notes)
                  <div class="text-slate-600 dark:text-slate-300 mt-1">{{ $item->notes }}</div>
                @endif
              </div>
            @empty
              <p class="text-center text-slate-500 py-4">Belum ada pemasangan bulan ini.</p>
            @endforelse
          </div>
        </div>
      </dialog>

      <dialog id="dlg-growth-stopped" class="vr-dialog vr-dialog-center" closedby="any">
        <div class="vr-glass rounded-3xl p-5 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <div>
              <h3 class="text-base font-bold text-rose-700 dark:text-rose-300">Berhenti {{ $growth['cur_month_label'] }} (-{{ $growth['cur_stopped'] }})</h3>
              <p class="text-xs text-slate-500">Berhenti Berlangganan & Berhenti Sementara</p>
            </div>
            <button type="button" commandfor="dlg-growth-stopped" command="close" class="min-h-[40px] min-w-[40px] rounded-xl text-slate-500 focus:outline-none cursor-pointer">✕</button>
          </div>
          <div class="space-y-2 max-h-[60dvh] overflow-y-auto text-xs">
            @forelse ($growth['stopped_list'] as $item)
              <div class="rounded-2xl border border-rose-200/70 dark:border-rose-900 bg-white dark:bg-slate-900 p-3">
                <div class="flex items-center justify-between gap-2">
                  <strong class="text-slate-900 dark:text-white">{{ $item->customer_name }}</strong>
                  <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 text-[10px] font-bold">{{ $item->sub_type }}</span>
                </div>
                <div class="text-[11px] text-slate-500 mt-0.5">{{ $item->work_date }} · {{ $item->area_name ?: '-' }}</div>
                @if ($item->notes)
                  <div class="text-slate-600 dark:text-slate-300 mt-1">{{ $item->notes }}</div>
                @endif
              </div>
            @empty
              <p class="text-center text-slate-500 py-4">Tidak ada pelanggan berhenti bulan ini.</p>
            @endforelse
          </div>
        </div>
      </dialog>
    @endif

    {{-- Kolom Pencarian Pelanggan Live (langsung muncul saat diketik, tanpa klik Cari) --}}
    <form method="GET" action="{{ route('ops.home') }}" class="flex items-center gap-2" data-live-search-form>
      <div class="relative flex-1">
        <input type="search" name="q" value="{{ $search ?? '' }}" placeholder="Cari Pelanggan (ketik langsung, mis. may)..."
          data-live-search autocomplete="off"
          class="w-full min-h-[46px] rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 pl-4 pr-10 text-sm text-slate-900 dark:text-white shadow-sm">
      </div>
      @if (! empty($search))
        <a href="{{ route('ops.home') }}" class="min-h-[46px] inline-flex items-center px-3.5 rounded-2xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-bold text-slate-600 dark:text-slate-300">Reset</a>
      @endif
    </form>

    {{-- Daftar Tugas Hari Ini / Hasil Pencarian Pelanggan (live swap container) --}}
    <div data-live-results="home" class="space-y-4">
    @php
      $groupedTasks = collect($activeLogs)->groupBy('job_type');
      $homeTaskLookup = [];
      foreach ($activeLogs as $tl) {
          $picName = collect($tl->technicians ?? [])->firstWhere('is_pic', true)?->full_name
              ?? ($tl->technicians[0]->full_name ?? null);
          $homeTaskLookup[(int) $tl->id] = [
              'id' => (int) $tl->id,
              'customer_name' => $tl->customer_name,
              'area_name' => $tl->area_name,
              'sub_type' => $tl->sub_type,
              'job_type' => $tl->job_type,
              'status' => $tl->status,
              'display_notes' => $tl->display_notes ?? null,
              'safe_gmaps' => $tl->safe_gmaps ?? null,
              'wa_clean' => $tl->wa_clean ?? null,
              'pic_name' => $picName,
              'can_work' => $canWorkLogbook,
              'can_manage' => $canManageLogbook,
              'maintenance_info' => $tl->maintenance_info ?? null,
          ];
      }
    @endphp
    <script type="application/json" id="vr-home-tasks-data">@json($homeTaskLookup)</script>
    <section aria-label="Daftar tugas dan pencarian pelanggan" class="space-y-4">
      @if (! empty($search))
        <div class="flex items-center justify-between px-1 text-xs text-slate-500">
          <span>Hasil pencarian "<strong class="text-slate-800 dark:text-white">{{ $search }}</strong>" ({{ count($activeLogs) }})</span>
          <span>Ketuk kartu untuk timeline</span>
        </div>
      @endif

      @forelse ($groupedTasks as $catCode => $catLogs)
        @php
          $borderCls = match ($catCode) {
            'INSTALASI' => 'border-blue-400/80 dark:border-blue-600',
            'MAINTENANCE' => 'border-amber-400/80 dark:border-amber-600',
            'STATUS_PELANGGAN' => 'border-rose-400/80 dark:border-rose-600',
            'AMBIL_MODEM' => 'border-violet-400/80 dark:border-violet-600',
            default => 'border-sky-400/80 dark:border-sky-600',
          };
          $pillCls = match ($catCode) {
            'INSTALASI' => 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-sky-200',
            'MAINTENANCE' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
            'STATUS_PELANGGAN' => 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200',
            'AMBIL_MODEM' => 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
            default => 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
          };
        @endphp

        <div class="space-y-2.5">
          <div class="flex items-center gap-2 px-1">
            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider {{ $pillCls }}">
              {{ str_replace('_', ' ', $catCode) }}
            </span>
            <div class="flex-1 h-px bg-slate-200/80 dark:bg-slate-800"></div>
          </div>

          @foreach ($catLogs as $log)
            @php
              $assignedIds = array_map(fn ($t) => (int) $t->employee_id, $log->technicians ?? []);
              $picName = collect($log->technicians ?? [])->firstWhere('is_pic', true)?->full_name
                  ?? ($log->technicians[0]->full_name ?? null);
              $mi = $log->maintenance_info ?? null;
            @endphp
            <article data-row-customer="{{ $log->customer_name }}" data-task-id="{{ $log->id }}"
              class="rounded-2xl bg-white dark:bg-slate-900 border-2 {{ $borderCls }} p-4 space-y-3 shadow-sm cursor-pointer active:scale-[0.99] transition">
              <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <div class="flex items-center gap-2 flex-wrap">
                    <h3 class="text-base font-extrabold text-slate-900 dark:text-white">{{ $log->customer_name }}</h3>
                    @if (($log->history_count ?? 1) > 1)
                      <span class="px-2 py-0.5 rounded-full bg-blue-100 dark:bg-blue-950 text-blue-800 dark:text-sky-200 text-[10px] font-bold">{{ $log->history_count }}x</span>
                    @endif
                  </div>
                  <div class="flex items-center gap-1.5 mt-1 text-[11px] text-slate-500">
                    @if ($log->area_name)
                      <span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 font-bold uppercase text-slate-700 dark:text-slate-200">{{ $log->area_name }}</span>
                    @endif
                    <span>&middot; {{ \Carbon\Carbon::parse($log->work_date)->locale('id')->translatedFormat('d M') }}</span>
                    @if ($log->reported_at)
                      <span>&middot; {{ \Carbon\Carbon::parse($log->reported_at)->timezone('Asia/Jakarta')->format('H:i') }}</span>
                    @endif
                  </div>
                </div>
                <span class="shrink-0 px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $log->status === 'completed' ? 'bg-emerald-100 text-emerald-800' : ($log->status === 'in_progress' ? 'bg-amber-500 text-white' : 'bg-blue-600 text-white') }}">
                  {{ $log->status === 'completed' ? 'Selesai' : ($log->status === 'in_progress' ? ('Dikerjakan' . ($picName ? ' · ' . $picName : '')) : 'Baru') }}
                </span>
              </div>

              @if (! empty($log->display_notes))
                <p class="text-xs text-slate-700 dark:text-slate-300 leading-relaxed">"{{ $log->display_notes }}"</p>
              @endif

              {{-- Ringkasan 1 baris Analisa Awal Khusus Maintenance --}}
              @if ($mi)
                <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-bold">
                  @if (! empty($mi['billing_label']))
                    <span class="px-2 py-0.5 rounded-md {{ $mi['billing_status'] === 'lunas' ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-200' }}">
                      {{ $mi['billing_label'] }}
                    </span>
                  @endif
                  @if (! empty($mi['olt_label']) || ! empty($mi['olt_rx_label']))
                    <span class="px-2 py-0.5 rounded-md {{ ($mi['olt_status'] === 'offline' || ! empty($mi['olt_rx_warning'])) ? 'bg-rose-50 text-rose-700 dark:bg-rose-950/60 dark:text-rose-200' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-200' }}">
                      {{ $mi['olt_label'] ?? 'OLT' }}{{ ! empty($mi['olt_rx_label']) ? ' (' . $mi['olt_rx_label'] . ')' : '' }}
                    </span>
                  @endif
                  <span class="px-2 py-0.5 rounded-md {{ $mi['traffic_normal'] ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200' : 'bg-amber-50 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200' }}">
                    {{ $mi['traffic_label'] }}
                  </span>
                  <span class="px-2 py-0.5 rounded-md {{ $mi['ping_normal'] ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-200' : 'bg-amber-50 text-amber-800 dark:bg-amber-950/60 dark:text-amber-200' }}">
                    {{ $mi['ping_label'] }}
                  </span>
                  @if (($mi['chat_photo_count'] ?? 0) > 0)
                    <span class="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 dark:bg-blue-950/60 dark:text-sky-200">
                      {{ $mi['chat_photo_count'] }} Foto Chat
                    </span>
                  @endif
                </div>
              @endif

              {{-- Tombol MAPS & WA (aksi Terima / Batal Ambil / Selesai ada di popup detail saat kartu diklik) --}}
              <div class="grid grid-cols-2 gap-2" data-no-row-click>
                @if ($log->safe_gmaps)
                  <a href="{{ $log->safe_gmaps }}" target="_blank" rel="noopener noreferrer"
                     class="min-h-[42px] rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-extrabold inline-flex items-center justify-center gap-1.5">
                    MAPS
                  </a>
                @else
                  <span class="min-h-[38px] rounded-xl border border-slate-200 dark:border-slate-800 text-slate-400 text-[11px] italic inline-flex items-center justify-center">Tanpa Lokasi</span>
                @endif

                @if ($log->wa_clean)
                  <a href="https://wa.me/{{ $log->wa_clean }}" target="_blank" rel="noopener noreferrer"
                     class="min-h-[42px] rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold inline-flex items-center justify-center gap-1.5">
                    WA
                  </a>
                @else
                  <span class="min-h-[38px] rounded-xl border border-slate-200 dark:border-slate-800 text-slate-400 text-[11px] italic inline-flex items-center justify-center">Tanpa Kontak</span>
                @endif
              </div>
            </article>

            @if ($canWorkLogbook && $log->status === 'in_progress')
              <dialog id="dlg-home-complete-{{ $log->id }}" class="vr-dialog vr-dialog-center" closedby="closerequest">
                <div class="vr-glass rounded-3xl p-5 space-y-4">
                  <div class="flex items-center justify-between gap-2">
                    <div>
                      <h3 class="text-base font-bold text-[#052659] dark:text-white">Selesaikan Pekerjaan</h3>
                      <p class="text-xs text-slate-500">{{ $log->customer_name }}</p>
                    </div>
                    <button type="button" commandfor="dlg-home-complete-{{ $log->id }}" command="close" class="min-h-[40px] min-w-[40px] rounded-xl text-slate-500 focus:outline-none cursor-pointer">✕</button>
                  </div>
                  <form method="POST" action="{{ route('ops.logbook.complete', $log->id) }}" enctype="multipart/form-data" class="space-y-3 text-xs">
                    @csrf
                    <div>
                      <label class="block font-semibold mb-1">Foto Dokumentasi (Kamera HP, opsional)</label>
                      <input type="file" name="photo" accept="image/*" capture="environment" data-compress-photo
                        class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs">
                    </div>
                    <div>
                      <label class="block font-semibold mb-1.5">Centang Rekan Tim yang Ikut Mengerjakan</label>
                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-40 overflow-y-auto p-1">
                        @foreach ($technicians as $tech)
                          @php $checked = in_array((int) $tech->id, $assignedIds, true) || (int) $tech->id === (int) $myEmployeeId; @endphp
                          <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 min-h-[42px] cursor-pointer">
                            <span class="inline-flex items-center gap-2">
                              <input type="checkbox" name="technician_ids[]" value="{{ $tech->id }}" @checked($checked) class="rounded border-slate-300 text-blue-700">
                              <span class="font-semibold">{{ $tech->full_name }}</span>
                            </span>
                            <span class="text-[10px] text-slate-500">{{ $tech->today_badge }}</span>
                          </label>
                        @endforeach
                      </div>
                    </div>
                    <div>
                      <label class="block font-semibold mb-1">Penanganan / Hasil (Wajib)</label>
                      <textarea name="completion_notes" rows="3" required placeholder="Contoh: Sambung ulang dropcore, redaman normal -18 dBm..."
                        class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 p-3 text-xs"></textarea>
                    </div>
                    <div class="flex justify-end gap-2">
                      <button type="button" commandfor="dlg-home-complete-{{ $log->id }}" command="close" class="min-h-[44px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
                      <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-emerald-700 text-white font-bold cursor-pointer">Tandai Selesai</button>
                    </div>
                  </form>
                </div>
              </dialog>
            @endif
          @endforeach
        </div>
      @empty
        <div class="vr-glass rounded-2xl p-6 text-center text-xs text-slate-500">
          @if (! empty($search))
            Tidak ditemukan pelanggan dengan kata kunci "{{ $search }}".
          @else
            Belum ada tugas aktif hari ini. Ketik nama pelanggan di atas untuk cek riwayat penanganan.
          @endif
        </div>
      @endforelse
    </section>
    </div>

    {{-- Feed Aktivitas Absensi Hari Ini (khusus absensi personel operasional, tanpa Owner & Finance) --}}
    <section aria-label="Aktivitas absensi hari ini" class="vr-glass rounded-2xl p-4 space-y-2.5">
      <div class="flex items-center justify-between">
        <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Aktivitas Absensi Hari Ini</h2>
        <span class="text-[11px] font-bold text-emerald-700 dark:text-emerald-300">
          {{ $summary['hadir'] + $summary['terlambat'] }} hadir · {{ $summary['libur_izin'] }} libur/izin
        </span>
      </div>
      <div class="divide-y divide-slate-200/70 dark:divide-slate-800 text-xs">
        @foreach ($teamStatus as $row)
          @php
            $stateText = match ($row->state) {
              'present', 'hadir' => 'Hadir' . ($row->log?->clock_in_at ? ' · ' . \Carbon\Carbon::parse($row->log->clock_in_at)->timezone('Asia/Jakarta')->format('H:i') : ''),
              'late', 'terlambat' => 'Terlambat' . ($row->log?->clock_in_at ? ' · ' . \Carbon\Carbon::parse($row->log->clock_in_at)->timezone('Asia/Jakarta')->format('H:i') : ''),
              'libur' => 'Libur',
              'sakit' => 'Sakit',
              'izin' => 'Izin',
              default => 'Belum absen',
            };
            $stateColor = match ($row->state) {
              'present', 'hadir' => 'text-emerald-700 dark:text-emerald-300 font-bold',
              'late', 'terlambat' => 'text-amber-700 dark:text-amber-300 font-bold',
              'libur', 'sakit', 'izin' => 'text-sky-700 dark:text-sky-300 font-semibold',
              default => 'text-slate-400',
            };
          @endphp
          <div class="py-2 flex items-center justify-between gap-2">
            <span class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $row->employee->full_name }}</span>
            <span class="text-[11px] shrink-0 {{ $stateColor }}">{{ $stateText }}</span>
          </div>
        @endforeach
      </div>
    </section>
  </div>

  {{-- Modal Pengumuman (daftar cuplikan -> klik untuk detail lengkap & tandai sudah dibaca) --}}
  @include('partials.announcements_modal')

  {{-- Shared Modal Detail Tugas & Timeline Riwayat Pelanggan (klik kartu dari Tab Tugas!) --}}
  <dialog id="dlg-customer-history" class="vr-dialog vr-dialog-center" closedby="any">
    <div class="vr-glass rounded-3xl p-5 sm:p-6 space-y-4">
      <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
          <h3 id="vr-hist-title" class="text-lg font-extrabold text-[#052659] dark:text-white leading-tight truncate">Riwayat Pelanggan</h3>
          <p id="vr-hist-sub" class="text-xs font-medium text-slate-500 dark:text-slate-400 mt-0.5">Riwayat Penanganan</p>
        </div>
        <button type="button" commandfor="dlg-customer-history" command="close" aria-label="Tutup riwayat"
          class="min-h-[40px] min-w-[40px] rounded-xl text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 cursor-pointer shrink-0">✕</button>
      </div>
      <div id="vr-hist-maint" class="hidden"></div>
      <div id="vr-hist-body" class="max-h-[52dvh] overflow-y-auto pr-1 text-xs"></div>
      <div id="vr-hist-actions" class="hidden pt-3 border-t border-slate-200/80 dark:border-slate-700/80"></div>
    </div>
  </dialog>
@endsection
