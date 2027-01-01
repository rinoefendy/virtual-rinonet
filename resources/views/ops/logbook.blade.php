@extends('ops.layout')

@php
  use App\Usecase\Ops\CentralAuthUsecase;
  $canManage = CentralAuthUsecase::can('logbook.manage');
  $canWork = CentralAuthUsecase::can('logbook.work');
  $notifCount = (int) ($unreadNotifCount ?? 0);
  $baseQuery = array_filter([
      'month' => $month,
      'status' => $status,
      'area_id' => $areaId,
      'technician_id' => $technicianId,
      'sort' => $sort !== 'newest' ? $sort : null,
      'q' => $search,
  ], fn ($v) => $v !== null && $v !== '');
@endphp

@section('title', ($activeTab ?? 'logbook') === 'ambil_modem' ? 'Operasional - Ambil Modem' : 'Operasional - Logbook')
@section('page_title', 'Operasional')

@section('header_actions')
  <div class="flex flex-wrap items-center gap-2">
    <button type="button" commandfor="dlg-announcements" command="show-modal" aria-label="Buka pengumuman"
      class="relative min-h-[40px] min-w-[40px] rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 inline-flex items-center justify-center text-[#052659] dark:text-sky-200 cursor-pointer">
      <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
      </svg>
      <span data-vr-bell-badge class="{{ $notifCount > 0 ? 'inline-flex' : 'hidden' }} absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-600 text-white text-[10px] font-extrabold items-center justify-center">{{ $notifCount }}</span>
    </button>
    @if ($canManage && ($activeTab ?? 'logbook') === 'ambil_modem')
      <button type="button" commandfor="dlg-new-modem" command="show-modal"
        class="min-h-[40px] rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white px-3.5 text-xs font-bold shadow-sm cursor-pointer">
        + Tambah Ambil Modem
      </button>
    @endif
  </div>
@endsection

@section('content')
  {{-- 3 Tab Header Utama: Tugas | Logbook | Ambil Modem --}}
  @include('partials.ops_tabs', ['opsTab' => ($activeTab ?? 'logbook')])

  @if (($activeTab ?? 'logbook') === 'ambil_modem')
    @include('ops.partials.ambil_modem_panel')
  @else
  {{-- Ringkasan KPI --}}
  <section aria-label="Ringkasan logbook" class="grid grid-cols-2 lg:grid-cols-4 gap-3">
    <a href="{{ route('ops.logbook', array_merge($baseQuery, ['status' => 'active'])) }}" class="vr-glass rounded-2xl p-3.5 sm:p-4 hover:ring-2 hover:ring-amber-400/60 transition">
      <div class="text-[11px] font-semibold text-slate-500">Tugas Aktif</div>
      <div class="text-2xl font-extrabold text-amber-700 dark:text-amber-400 mt-0.5">{{ (int) ($monthStats->active_count ?? 0) }}</div>
    </a>
    <a href="{{ route('ops.logbook', array_merge($baseQuery, ['status' => 'completed'])) }}" class="vr-glass rounded-2xl p-3.5 sm:p-4 hover:ring-2 hover:ring-emerald-400/60 transition">
      <div class="text-[11px] font-semibold text-slate-500">Selesai ({{ $month === 'all' ? 'Semua' : $month }})</div>
      <div class="text-2xl font-extrabold text-emerald-700 dark:text-emerald-400 mt-0.5">{{ number_format((int) ($monthStats->completed_count ?? 0), 0, ',', '.') }}</div>
    </a>
    <div class="vr-glass rounded-2xl p-3.5 sm:p-4">
      <div class="text-[11px] font-semibold text-slate-500">Rata-Rata Respon</div>
      <div class="text-xl sm:text-2xl font-extrabold text-[#052659] dark:text-white mt-0.5">
        {{ $monthStats && $monthStats->avg_response !== null ? round((float) $monthStats->avg_response).' mnt' : '-' }}
      </div>
    </div>
    <div class="vr-glass rounded-2xl p-3.5 sm:p-4">
      <div class="text-[11px] font-semibold text-slate-500">Rata-Rata Eksekusi</div>
      <div class="text-xl sm:text-2xl font-extrabold text-[#052659] dark:text-white mt-0.5">
        {{ $monthStats && $monthStats->avg_execution !== null ? round((float) $monthStats->avg_execution).' mnt' : '-' }}
      </div>
    </div>
  </section>

  @php
    $activeFilterCount = collect([
        $areaId,
        $jobType,
        $technicianId,
        $status,
        $sort !== 'newest' ? $sort : null,
        $month === 'all' ? 'all' : null,
    ])->filter(fn ($v) => $v !== null && $v !== '')->count();
    $activeAreaName = $areaId ? collect($areas)->firstWhere('id', (int) $areaId)?->name : null;
    $activeTechName = $technicianId ? collect($allEmployees)->firstWhere('id', (int) $technicianId)?->full_name : null;
  @endphp

  {{-- 1. FILTER RINGKAS MOBILE (1 Baris Live Search + Tombol Filter) --}}
  <section class="lg:hidden space-y-2">
    <form method="GET" action="{{ route('ops.logbook') }}" class="flex items-center gap-2" data-live-search-form>
      <input type="search" name="q" value="{{ $search }}" placeholder="Cari pelanggan, area, teknisi..."
        data-live-search autocomplete="off"
        class="flex-1 min-w-0 min-h-[44px] rounded-2xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3.5 text-xs shadow-sm">
      @if (($activeTab ?? 'logbook') === 'ambil_modem')
        <input type="hidden" name="tab" value="ambil_modem">
      @endif
      <input type="hidden" name="area_id" value="{{ $areaId }}">
      <input type="hidden" name="job_type" value="{{ $jobType }}">
      <input type="hidden" name="technician_id" value="{{ $technicianId }}">
      <input type="hidden" name="month" value="{{ $month }}">
      <input type="hidden" name="status" value="{{ $status }}">
      <input type="hidden" name="sort" value="{{ $sort }}">
      <button type="button" commandfor="dlg-logbook-filter" command="show-modal"
        class="shrink-0 min-h-[44px] inline-flex items-center gap-1.5 px-3.5 rounded-2xl bg-[#052659] text-white text-xs font-bold shadow-sm cursor-pointer">
        <span>Filter</span>
        @if ($activeFilterCount > 0)
          <span class="px-1.5 py-0.5 rounded-full bg-white text-[#052659] text-[10px] font-extrabold leading-none">{{ $activeFilterCount }}</span>
        @endif
      </button>
    </form>

    @if ($activeFilterCount > 0 || $search)
      <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
        @if ($activeAreaName)
          <span class="px-2.5 py-1 rounded-full bg-blue-100 dark:bg-blue-950 text-blue-900 dark:text-sky-200 font-semibold">Area: {{ $activeAreaName }}</span>
        @endif
        @if ($jobType)
          <span class="px-2.5 py-1 rounded-full bg-blue-100 dark:bg-blue-950 text-blue-900 dark:text-sky-200 font-semibold">{{ $jobTypes[$jobType] ?? $jobType }}</span>
        @endif
        @if ($activeTechName)
          <span class="px-2.5 py-1 rounded-full bg-blue-100 dark:bg-blue-950 text-blue-900 dark:text-sky-200 font-semibold">{{ $activeTechName }}</span>
        @endif
        @if ($month === 'all')
          <span class="px-2.5 py-1 rounded-full bg-sky-100 dark:bg-sky-950 text-sky-900 dark:text-sky-200 font-semibold">Semua Bulan</span>
        @endif
        <a href="{{ route('ops.logbook') }}" class="px-2.5 py-1 rounded-full bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 font-bold">Reset</a>
      </div>
    @endif
  </section>

  {{-- Modal Filter Mobile (Centered Card, Klik Luar Tutup) --}}
  <dialog id="dlg-logbook-filter" class="vr-dialog vr-dialog-center lg:hidden" closedby="any">
    <div class="vr-glass rounded-3xl p-5 space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="text-base font-extrabold text-[#052659] dark:text-white">Filter Logbook</h3>
        <button type="button" commandfor="dlg-logbook-filter" command="close" aria-label="Tutup filter"
          class="min-h-[40px] min-w-[40px] rounded-xl text-slate-500 focus:outline-none cursor-pointer">✕</button>
      </div>
      <form method="GET" action="{{ route('ops.logbook') }}" class="space-y-3 text-xs">
        <input type="hidden" name="q" value="{{ $search }}">
        <div class="grid grid-cols-2 gap-2.5">
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Area</label>
            <select name="area_id" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5">
              <option value="">Semua Area</option>
              @foreach ($areas as $ar)
                <option value="{{ $ar->id }}" @selected((int) $areaId === (int) $ar->id)>{{ $ar->name }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Jenis Pekerjaan</label>
            <select name="job_type" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5">
              <option value="">Semua Jenis</option>
              @foreach ($jobTypes as $code => $label)
                <option value="{{ $code }}" @selected($jobType === $code)>{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Teknisi</label>
            <select name="technician_id" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5">
              <option value="">Semua Teknisi</option>
              @foreach ($allEmployees as $emp)
                <option value="{{ $emp->id }}" @selected((int) $technicianId === (int) $emp->id)>{{ $emp->full_name }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Urutkan</label>
            <select name="sort" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5">
              <option value="newest" @selected($sort === 'newest')>Terbaru</option>
              <option value="oldest" @selected($sort === 'oldest')>Terlama</option>
              <option value="customer" @selected($sort === 'customer')>Pelanggan (A-Z)</option>
              <option value="history_desc" @selected($sort === 'history_desc')>Riwayat Terbanyak</option>
              <option value="history_asc" @selected($sort === 'history_asc')>Riwayat Terdikit</option>
            </select>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Bulan</label>
            <input type="month" name="month" value="{{ $month === 'all' ? '' : $month }}"
              class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2">
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Status</label>
            <select name="status" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5">
              <option value="">Semua Status</option>
              <option value="active" @selected($status === 'active')>Aktif</option>
              <option value="completed" @selected($status === 'completed')>Selesai</option>
            </select>
          </div>
        </div>
        <div class="flex items-center justify-between gap-2 pt-2">
          <a href="{{ route('ops.logbook', ['month' => 'all']) }}" class="min-h-[42px] inline-flex items-center px-3 rounded-xl border border-slate-300 dark:border-slate-700 font-semibold text-slate-700 dark:text-slate-200">Semua Bulan</a>
          <div class="flex items-center gap-2">
            <a href="{{ route('ops.logbook') }}" class="min-h-[42px] inline-flex items-center px-3.5 rounded-xl border border-slate-300 dark:border-slate-700 font-semibold text-slate-700 dark:text-slate-200">Reset</a>
            <button type="submit" class="min-h-[42px] px-4 rounded-xl bg-[#052659] text-white font-bold cursor-pointer">Terapkan</button>
          </div>
        </div>
      </form>
    </div>
  </dialog>

  {{-- 2. FILTER BAR DESKTOP (PC >= 1024px, Live Search + Dropdown Jenis) --}}
  <section class="hidden lg:block vr-glass rounded-2xl p-3.5">
    <form method="GET" action="{{ route('ops.logbook') }}" class="grid grid-cols-12 gap-2 items-end" data-live-search-form>
      @if (($activeTab ?? 'logbook') === 'ambil_modem')
        <input type="hidden" name="tab" value="ambil_modem">
      @endif
      <div class="col-span-3">
        <label for="f-q" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Pencarian Cepat</label>
        <input id="f-q" type="search" name="q" value="{{ $search }}" placeholder="Ketik langsung nama, area, teknisi..."
          data-live-search autocomplete="off"
          class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 text-xs">
      </div>
      <div class="col-span-2">
        <label for="f-area" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Area</label>
        <select id="f-area" name="area_id" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 text-xs">
          <option value="">Semua Area</option>
          @foreach ($areas as $ar)
            <option value="{{ $ar->id }}" @selected((int) $areaId === (int) $ar->id)>{{ $ar->name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-span-2">
        <label for="f-job" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Jenis Pekerjaan</label>
        <select id="f-job" name="job_type" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 text-xs">
          <option value="">Semua Jenis</option>
          @foreach ($jobTypes as $code => $label)
            <option value="{{ $code }}" @selected($jobType === $code)>{{ $label }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-span-2">
        <label for="f-tech" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Teknisi</label>
        <select id="f-tech" name="technician_id" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 text-xs">
          <option value="">Semua Teknisi</option>
          @foreach ($allEmployees as $emp)
            <option value="{{ $emp->id }}" @selected((int) $technicianId === (int) $emp->id)>{{ $emp->full_name }}</option>
          @endforeach
        </select>
      </div>
      <div class="col-span-1">
        <label for="f-month" class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 mb-1">Bulan</label>
        <input id="f-month" type="month" name="month" value="{{ $month === 'all' ? '' : $month }}"
          class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-1.5 text-xs">
      </div>
      <div class="col-span-2 flex items-center gap-1.5">
        <select name="sort" aria-label="Urutkan" class="flex-1 min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 text-xs">
          <option value="newest" @selected($sort === 'newest')>Terbaru</option>
          <option value="oldest" @selected($sort === 'oldest')>Terlama</option>
          <option value="customer" @selected($sort === 'customer')>A-Z</option>
          <option value="history_desc" @selected($sort === 'history_desc')>Terbanyak</option>
        </select>
        <button type="submit" class="min-h-[40px] px-3.5 rounded-xl bg-[#052659] text-white text-xs font-bold cursor-pointer">Cari</button>
        <a href="{{ route('ops.logbook') }}" title="Reset Filter" class="min-h-[40px] inline-flex items-center px-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-semibold text-slate-600 dark:text-slate-300">↺</a>
      </div>
    </form>
  </section>

  @php
    $logLookup = [];
    foreach ($logs as $l) {
        $logLookup[(int) $l->id] = [
            'id' => (int) $l->id,
            'work_date' => $l->work_date,
            'session' => $l->session,
            'job_type' => $l->job_type,
            'sub_type' => $l->sub_type,
            'customer_name' => $l->customer_name,
            'area_id' => $l->area_id,
            'gmaps_url' => $l->gmaps_url,
            'whatsapp' => $l->whatsapp,
            'status' => $l->status,
            'notes' => $l->notes,
            'completion_notes' => $l->completion_notes,
            'technician_ids' => array_map(fn ($t) => (int) $t->employee_id, $l->technicians),
        ];
    }
  @endphp

  <div data-live-results="logbook" class="space-y-3">
  <script type="application/json" id="vr-logbook-data">@json($logLookup)</script>

  {{-- Info Klik & Jumlah Data --}}
  <div class="flex flex-wrap items-center justify-between gap-2 px-1 text-xs text-slate-500 dark:text-slate-400">
    <div>
      Menampilkan <strong class="text-slate-800 dark:text-white">{{ $paginator->firstItem() ?? 0 }}-{{ $paginator->lastItem() ?? 0 }}</strong>
      dari <strong class="text-slate-800 dark:text-white">{{ number_format($paginator->total(), 0, ',', '.') }}</strong> pekerjaan.
      <span class="hidden sm:inline">Klik baris atau nama pelanggan untuk melihat Timeline Riwayat Penanganan.</span>
    </div>
  </div>

  {{-- 1. TAMPILAN TABEL DESKTOP (PC >= 1024px, padat seperti AdminRinoNet) --}}
  <section aria-label="Tabel riwayat pekerjaan" class="hidden lg:block vr-glass rounded-3xl overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse">
        <thead>
          @php
            $nextHistSort = $sort === 'history_desc' ? 'history_asc' : 'history_desc';
            $histArrow = $sort === 'history_desc' ? '↓' : ($sort === 'history_asc' ? '↑' : '↕');
          @endphp
          <tr class="border-b border-slate-200 dark:border-slate-700 bg-slate-50/80 dark:bg-slate-900/60 text-[11px] uppercase tracking-wider text-slate-500">
            <th class="py-3 pl-4 pr-3 font-bold">Tanggal</th>
            <th class="py-3 px-2.5 font-bold">Sesi</th>
            <th class="py-3 px-3 font-bold">Pelanggan</th>
            <th class="py-3 px-2.5 font-bold whitespace-nowrap">
              <a href="{{ route('ops.logbook', array_merge($baseQuery, ['sort' => $nextHistSort])) }}"
                 title="Urutkan jumlah riwayat pelanggan terbanyak ke terendah"
                 class="inline-flex items-center gap-1 hover:text-[#052659] dark:hover:text-sky-300 {{ in_array($sort, ['history_desc', 'history_asc'], true) ? 'text-[#052659] dark:text-sky-300' : '' }}">
                <span>Riwayat</span>
                <span aria-hidden="true">{{ $histArrow }}</span>
              </a>
            </th>
            <th class="py-3 px-2.5 font-bold">Pekerjaan</th>
            <th class="py-3 px-2.5 font-bold">Area</th>
            <th class="py-3 px-3 font-bold">Keterangan</th>
            <th class="py-3 px-2.5 font-bold">Teknisi</th>
            <th class="py-3 pl-2.5 pr-4 text-right font-bold">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
          @forelse ($logs as $log)
            @php
              $typeBadge = match ($log->job_type) {
                'INSTALASI' => 'bg-blue-100 text-blue-900 dark:bg-blue-950/70 dark:text-sky-200',
                'SCHEDULE' => 'bg-sky-100 text-sky-900 dark:bg-sky-950/70 dark:text-sky-200',
                'MAINTENANCE' => 'bg-amber-100 text-amber-900 dark:bg-amber-950/70 dark:text-amber-200',
                'STATUS_PELANGGAN' => 'bg-rose-100 text-rose-900 dark:bg-rose-950/70 dark:text-rose-200',
                'AMBIL_MODEM' => 'bg-violet-100 text-violet-900 dark:bg-violet-950/70 dark:text-violet-200',
                default => 'bg-slate-100 text-slate-700',
              };
            @endphp
            <tr data-row-customer="{{ $log->customer_name }}"
                class="hover:bg-sky-50/70 dark:hover:bg-slate-800/70 transition cursor-pointer">
              <td class="py-3 pl-4 pr-3 whitespace-nowrap font-semibold text-slate-800 dark:text-slate-100">
                {{ \Carbon\Carbon::parse($log->work_date)->locale('id')->translatedFormat('d M y') }}
              </td>
              <td class="py-3 px-2.5 whitespace-nowrap">
                <span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300">
                  {{ $log->session }}
                </span>
              </td>
              <td class="py-3 px-3">
                <button type="button" data-customer-history="{{ $log->customer_name }}"
                  class="text-left font-bold text-[#052659] dark:text-sky-200 hover:underline cursor-pointer">
                  {{ $log->customer_name }}
                </button>
                @if ($log->status !== 'completed')
                  <span class="block mt-0.5 text-[10px] font-bold {{ $log->status === 'in_progress' ? 'text-amber-700' : 'text-rose-600' }}">
                    {{ $log->status === 'in_progress' ? 'Proses' : 'Menunggu Teknisi' }}
                  </span>
                @endif
              </td>
              <td class="py-3 px-2.5 whitespace-nowrap">
                @php
                  $hCnt = (int) ($log->history_count ?? 1);
                  $r30 = (int) ($log->recent_30d_count ?? 0);
                  $isRepeatAlert = $r30 >= 2;
                @endphp
                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold tabular-nums {{ $isRepeatAlert ? 'bg-amber-100 text-amber-900 dark:bg-amber-950/80 dark:text-amber-200' : 'bg-blue-50 text-blue-800 dark:bg-blue-950/70 dark:text-sky-200' }}"
                      title="{{ $hCnt }}x total riwayat ({{ $r30 }}x dalam 30 hari terakhir)">
                  {{ $hCnt }}x
                  @if ($isRepeatAlert)
                    <span class="text-[9px] font-semibold opacity-80">({{ $r30 }}/bln)</span>
                  @endif
                </span>
              </td>
              <td class="py-3 px-2.5 whitespace-nowrap">
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $typeBadge }}">
                  {{ $log->sub_type ?: ($jobTypes[$log->job_type] ?? $log->job_type) }}
                </span>
              </td>
              <td class="py-3 px-2.5 text-slate-700 dark:text-slate-300 whitespace-nowrap">{{ $log->area_name ?: '-' }}</td>
              <td class="py-3 px-3 max-w-[300px]">
                <div class="truncate text-slate-700 dark:text-slate-300" title="{{ $log->display_notes ?: $log->notes }}">
                  {{ $log->display_notes ?: '-' }}
                </div>
                @if ($log->completion_notes)
                  <div class="truncate text-[11px] text-emerald-700 dark:text-emerald-300" title="{{ $log->completion_notes }}">
                    Hasil: {{ $log->completion_notes }}
                  </div>
                @endif
              </td>
              <td class="py-3 px-2.5 whitespace-nowrap">
                <div class="flex items-center gap-1">
                  @forelse ($log->technicians as $t)
                    @php $init = strtoupper(mb_substr(trim($t->full_name), 0, 1)); @endphp
                    <span title="{{ $t->full_name }}{{ $t->is_pic ? ' (PIC)' : '' }}"
                          class="w-7 h-7 rounded-full inline-flex items-center justify-center text-[11px] font-bold {{ $t->is_pic ? 'bg-[#052659] text-white' : 'bg-blue-100 text-blue-800 dark:bg-blue-950 dark:text-sky-200' }}">
                      {{ $init }}
                    </span>
                  @empty
                    <span class="text-slate-400">-</span>
                  @endforelse
                </div>
              </td>
              <td class="py-3 pl-2.5 pr-4 text-right whitespace-nowrap" data-no-row-click>
                <div class="inline-flex items-center gap-1.5">
                  @if ($canWork && $log->status === 'open')
                    <form method="POST" action="{{ route('ops.logbook.arrive', $log->id) }}">
                      @csrf
                      <button type="submit" class="min-h-[32px] px-2.5 rounded-lg bg-[#052659] text-white text-[11px] font-bold cursor-pointer">Sampai</button>
                    </form>
                  @elseif ($canWork && $log->status === 'in_progress')
                    <button type="button" data-complete-log-id="{{ $log->id }}"
                      class="min-h-[32px] px-2.5 rounded-lg bg-emerald-700 text-white text-[11px] font-bold cursor-pointer">Selesai</button>
                  @endif
                  @if ($canManage)
                    <button type="button" data-edit-log-id="{{ $log->id }}"
                      class="min-h-[32px] px-2.5 rounded-lg border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 text-[11px] font-semibold cursor-pointer">
                      Edit
                    </button>
                    <form method="POST" action="{{ route('ops.logbook.destroy', $log->id) }}" onsubmit="return confirm('Hapus tugas {{ $log->customer_name }}?')">
                      @csrf
                      @method('DELETE')
                      <button type="submit" class="min-h-[32px] px-2.5 rounded-lg border border-rose-200 dark:border-rose-900 text-rose-700 dark:text-rose-300 text-[11px] font-semibold cursor-pointer">
                        Hapus
                      </button>
                    </form>
                  @endif
                </div>
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="9" class="py-10 text-center text-slate-500">
                Belum ada pekerjaan logbook untuk filter ini.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  {{-- 2. TAMPILAN KARTU MOBILE (HP < 1024px, tap kartu langsung buka Timeline!) --}}
  <section aria-label="Daftar kartu pekerjaan" class="lg:hidden grid grid-cols-1 gap-3.5">
    @forelse ($logs as $log)
      @php
        $typeBadge = match ($log->job_type) {
          'INSTALASI' => 'bg-blue-100 text-blue-900 dark:bg-blue-950/70 dark:text-sky-200',
          'SCHEDULE' => 'bg-sky-100 text-sky-900 dark:bg-sky-950/70 dark:text-sky-200',
          'MAINTENANCE' => 'bg-amber-100 text-amber-900 dark:bg-amber-950/70 dark:text-amber-200',
          'STATUS_PELANGGAN' => 'bg-rose-100 text-rose-900 dark:bg-rose-950/70 dark:text-rose-200',
          'AMBIL_MODEM' => 'bg-violet-100 text-violet-900 dark:bg-violet-950/70 dark:text-violet-200',
          default => 'bg-slate-100 text-slate-700',
        };
        $statusBadge = match ($log->status) {
          'in_progress' => ['Sedang Dikerjakan', 'bg-amber-500 text-white'],
          'completed' => ['Selesai', 'bg-emerald-600 text-white'],
          'cancelled' => ['Dibatalkan', 'bg-slate-400 text-white'],
          default => ['Menunggu Teknisi', 'bg-rose-600 text-white'],
        };
      @endphp

      <article data-row-customer="{{ $log->customer_name }}"
        class="vr-glass rounded-3xl p-4 flex flex-col justify-between gap-3 cursor-pointer active:scale-[0.99] transition">
        <div class="space-y-2.5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-1.5">
              <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $typeBadge }}">{{ $log->sub_type ?: ($jobTypes[$log->job_type] ?? $log->job_type) }}</span>
              <span class="text-[11px] font-mono text-slate-500">{{ $log->work_date }} · {{ ucfirst($log->session) }}</span>
            </div>
            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $statusBadge[1] }}">{{ $statusBadge[0] }}</span>
          </div>

          <div class="flex items-start justify-between gap-2">
            <div>
              <div class="flex items-center gap-2">
                <span class="text-base font-extrabold text-[#052659] dark:text-white">{{ $log->customer_name }}</span>
                @if (($log->history_count ?? 1) > 1)
                  <span class="px-2 py-0.5 rounded-full bg-blue-100 dark:bg-blue-950 text-blue-800 dark:text-sky-200 text-[10px] font-bold">
                    {{ $log->history_count }}x riwayat
                  </span>
                @endif
              </div>
              <div class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Area: <strong class="text-slate-700 dark:text-slate-200">{{ $log->area_name ?: '-' }}</strong>
              </div>
            </div>
            <span class="text-[11px] font-semibold text-blue-700 dark:text-sky-300 shrink-0">Riwayat &rsaquo;</span>
          </div>

          @if ($log->display_notes)
            <p class="text-xs text-slate-700 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/70 rounded-xl p-2.5 whitespace-pre-line">{{ $log->display_notes }}</p>
          @endif

          @if ($log->completion_notes)
            <div class="text-xs text-emerald-900 dark:text-emerald-200 bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200/70 dark:border-emerald-800 rounded-xl p-2.5">
              <div class="font-bold text-[11px] uppercase tracking-wider">Hasil Penanganan</div>
              <div>{{ $log->completion_notes }}</div>
            </div>
          @endif

          @if (! empty($log->technicians))
            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
              <span class="text-slate-500">Tim:</span>
              @foreach ($log->technicians as $t)
                <span class="px-2 py-0.5 rounded-full {{ $t->is_pic ? 'bg-[#052659] text-white font-bold' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200' }}">
                  {{ $t->full_name }}{{ $t->is_pic ? ' (PIC)' : '' }}
                </span>
              @endforeach
            </div>
          @endif
        </div>

        <div class="space-y-2 pt-2 border-t border-slate-200/60 dark:border-slate-700/60" data-no-row-click>
          @if ($log->safe_gmaps || $log->wa_clean)
            <div class="flex flex-wrap gap-2">
              @if ($log->safe_gmaps)
                <a href="{{ $log->safe_gmaps }}" target="_blank" rel="noopener noreferrer"
                   class="min-h-[42px] inline-flex items-center px-3 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-800 dark:text-sky-200 text-xs font-bold">
                  Buka Maps
                </a>
              @endif
              @if ($log->wa_clean)
                <a href="https://wa.me/{{ $log->wa_clean }}" target="_blank" rel="noopener noreferrer"
                   class="min-h-[42px] inline-flex items-center px-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-200 text-xs font-bold">
                  Chat WA
                </a>
              @endif
            </div>
          @endif

          <div class="flex flex-wrap items-center gap-2">
            @if ($canWork && $log->status === 'open')
              <form method="POST" action="{{ route('ops.logbook.arrive', $log->id) }}" class="flex-1">
                @csrf
                <button type="submit" class="w-full min-h-[44px] rounded-xl bg-[#052659] text-white text-xs font-bold cursor-pointer">
                  Sampai Lokasi / Mulai
                </button>
              </form>
            @elseif ($canWork && $log->status === 'in_progress')
              <button type="button" data-complete-log-id="{{ $log->id }}"
                class="flex-1 min-h-[44px] rounded-xl bg-emerald-700 text-white text-xs font-bold cursor-pointer">
                Selesai + Tag Rekan
              </button>
            @endif
            @if ($canManage)
              <button type="button" data-edit-log-id="{{ $log->id }}"
                class="min-h-[44px] px-3.5 rounded-xl border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold cursor-pointer">
                Edit
              </button>
              <form method="POST" action="{{ route('ops.logbook.destroy', $log->id) }}" onsubmit="return confirm('Hapus tugas {{ $log->customer_name }}?')">
                @csrf
                @method('DELETE')
                <button type="submit" class="min-h-[44px] px-3 rounded-xl border border-rose-200 dark:border-rose-900 text-rose-700 dark:text-rose-300 text-xs font-semibold cursor-pointer">
                  Hapus
                </button>
              </form>
            @endif
          </div>
        </div>
      </article>
    @empty
      <div class="vr-glass rounded-3xl p-8 text-center text-sm text-slate-500">
        Belum ada pekerjaan logbook untuk filter ini.
      </div>
    @endforelse
  </section>

  {{-- Pagination --}}
  @if ($paginator->hasPages())
    <div class="flex items-center justify-between gap-2 pt-2 text-xs">
      @if ($paginator->onFirstPage())
        <span class="min-h-[40px] inline-flex items-center px-4 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-400">Sebelumnya</span>
      @else
        <a href="{{ $paginator->previousPageUrl() }}" class="min-h-[40px] inline-flex items-center px-4 rounded-xl bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 font-semibold text-slate-800 dark:text-white">Sebelumnya</a>
      @endif
      <span class="text-slate-500">Halaman {{ $paginator->currentPage() }} / {{ $paginator->lastPage() }}</span>
      @if ($paginator->hasMorePages())
        <a href="{{ $paginator->nextPageUrl() }}" class="min-h-[40px] inline-flex items-center px-4 rounded-xl bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 font-semibold text-slate-800 dark:text-white">Berikutnya</a>
      @else
        <span class="min-h-[40px] inline-flex items-center px-4 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-400">Berikutnya</span>
      @endif
    </div>
  @endif
  </div>

  {{-- 1 Shared Dialog Selesai + Tag Rekan Tim (hemat HTML!) --}}
  @if ($canWork)
    <dialog id="dlg-complete-task" class="vr-dialog vr-dialog-center" closedby="closerequest">
      <div class="vr-glass rounded-3xl p-5 sm:p-6 space-y-4">
        <div class="flex items-center justify-between gap-2">
          <div>
            <h3 class="text-base font-bold text-[#052659] dark:text-white">Selesaikan Pekerjaan</h3>
            <p id="vr-complete-sub" class="text-xs text-slate-500">-</p>
          </div>
          <button type="button" commandfor="dlg-complete-task" command="close" class="min-h-[40px] min-w-[40px] rounded-xl text-slate-500 focus:outline-none cursor-pointer">✕</button>
        </div>
        <form id="vr-complete-task-form" method="POST" action="" enctype="multipart/form-data" class="space-y-3.5 text-xs">
          @csrf
          <div>
            <label class="block font-semibold mb-1">Foto Dokumentasi Lapangan (Kamera HP, opsional)</label>
            <input type="file" name="photo" accept="image/*" capture="environment" data-compress-photo
              class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 text-xs">
          </div>
          <div>
            <label class="block font-semibold mb-1.5">Centang Semua Teknisi yang Ikut Mengerjakan (1 PIC + Rekan)</label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-44 overflow-y-auto p-1">
              @foreach ($technicians as $tech)
                <label class="flex items-center justify-between gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 min-h-[42px] cursor-pointer">
                  <span class="inline-flex items-center gap-2">
                    <input type="checkbox" name="technician_ids[]" value="{{ $tech->id }}" data-complete-tech data-me="{{ (int) $tech->id === (int) $myEmployeeId ? '1' : '0' }}" class="rounded border-slate-300 text-blue-700">
                    <span class="font-semibold">{{ $tech->full_name }}</span>
                  </span>
                  <span class="text-[10px] text-slate-500">{{ $tech->today_badge }}</span>
                </label>
              @endforeach
            </div>
          </div>
          <div>
            <label class="block font-semibold mb-1">Catatan Hasil Penanganan (Wajib)</label>
            <textarea id="vr-complete-notes" name="completion_notes" rows="3" required placeholder="Contoh: Kabel dropcore disambung ulang, redaman -18 dBm, internet normal..."
              class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 p-3 text-xs"></textarea>
          </div>
          <div class="flex justify-end gap-2">
            <button type="button" commandfor="dlg-complete-task" command="close" class="min-h-[44px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
            <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-emerald-700 text-white font-bold cursor-pointer">Tandai Selesai</button>
          </div>
        </form>
      </div>
    </dialog>
  @endif

  {{-- Shared Dialog Edit Pekerjaan (Admin/Owner) --}}
  @if ($canManage)
    <dialog id="dlg-edit-task" class="vr-dialog">
      <div class="vr-glass rounded-3xl p-5 sm:p-6 space-y-4">
        <div class="flex items-center justify-between">
          <div>
            <h3 class="text-base font-bold text-[#052659] dark:text-white">Edit Pekerjaan Logbook</h3>
            <p class="text-xs text-slate-500">Perbarui detail pelanggan, jenis, area, teknisi, atau catatan.</p>
          </div>
          <button type="button" commandfor="dlg-edit-task" command="close" class="min-h-[36px] min-w-[36px] rounded-lg text-slate-500 cursor-pointer">✕</button>
        </div>
        <form id="vr-edit-task-form" method="POST" action="" class="space-y-3 text-xs">
          @csrf
          @method('PUT')
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
            <div>
              <label class="block font-semibold mb-1">Tanggal</label>
              <input id="edit-work-date" name="work_date" type="date" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
            <div>
              <label class="block font-semibold mb-1">Sesi</label>
              <select id="edit-session" name="session" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="pagi">Pagi</option>
                <option value="siang">Siang</option>
                <option value="sore">Sore</option>
                <option value="malam">Malam</option>
              </select>
            </div>
            <div>
              <label class="block font-semibold mb-1">Status</label>
              <select id="edit-status" name="status" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="open">Menunggu</option>
                <option value="in_progress">Sedang Dikerjakan</option>
                <option value="completed">Selesai</option>
                <option value="cancelled">Dibatalkan</option>
              </select>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div>
              <label class="block font-semibold mb-1">Jenis Pekerjaan</label>
              <select id="edit-sub-type" name="sub_type" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                @foreach ($subTypeGroups as $groupCode => $items)
                  <optgroup label="{{ str_replace('_', ' ', $groupCode) }}">
                    @foreach ($items as $sub)
                      <option value="{{ $sub }}">{{ $sub }}</option>
                    @endforeach
                  </optgroup>
                @endforeach
              </select>
            </div>
            <div>
              <label class="block font-semibold mb-1">Area</label>
              <select id="edit-area-id" name="area_id" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="">Pilih area...</option>
                @foreach ($areas as $ar)
                  <option value="{{ $ar->id }}">{{ $ar->name }}</option>
                @endforeach
              </select>
            </div>
          </div>

          <div>
            <label class="block font-semibold mb-1">Nama Pelanggan</label>
            <input id="edit-customer-name" name="customer_name" type="text" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
            <div>
              <label class="block font-semibold mb-1">Link Google Maps</label>
              <input id="edit-gmaps-url" name="gmaps_url" type="url" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
            <div>
              <label class="block font-semibold mb-1">Nomor WA</label>
              <input id="edit-whatsapp" name="whatsapp" type="text" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
          </div>

          <div>
            <label class="block font-semibold mb-1">Teknisi Penanggung Jawab</label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 max-h-36 overflow-y-auto p-1">
              @foreach ($allEmployees as $emp)
                <label class="flex items-center gap-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2 cursor-pointer">
                  <input type="checkbox" name="technician_ids[]" value="{{ $emp->id }}" data-edit-tech class="rounded border-slate-300 text-blue-700">
                  <span class="font-semibold">{{ $emp->full_name }}</span>
                </label>
              @endforeach
            </div>
          </div>

          <div>
            <label class="block font-semibold mb-1">Keterangan / Laporan</label>
            <textarea id="edit-notes" name="notes" rows="2" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 p-2.5"></textarea>
          </div>
          <div>
            <label class="block font-semibold mb-1">Catatan Hasil Penanganan</label>
            <textarea id="edit-completion-notes" name="completion_notes" rows="2" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 p-2.5"></textarea>
          </div>

          <div class="flex justify-end gap-2 pt-1">
            <button type="button" commandfor="dlg-edit-task" command="close" class="min-h-[44px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
            <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-[#052659] text-white font-bold cursor-pointer">Simpan Perubahan</button>
          </div>
        </form>
      </div>
    </dialog>
  @endif
  @endif

  {{-- Modal Pengumuman (konsisten dengan Tab Tugas: cuplikan -> klik untuk detail & tandai baca) --}}
  @include('partials.announcements_modal')

  {{-- Dialog Timeline Riwayat Pelanggan (Centered Card, Rangkum Per Bulan) --}}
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
      <div id="vr-hist-body" class="max-h-[60dvh] overflow-y-auto pr-1 text-xs"></div>
      <div id="vr-hist-actions" class="hidden pt-3 border-t border-slate-200/80 dark:border-slate-700/80"></div>
    </div>
  </dialog>
@endsection
