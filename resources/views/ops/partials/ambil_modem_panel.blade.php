@php
  $ms = $modemStats ?? (object) ['tersedia' => 0, 'menunggu_konfirmasi' => 0, 'selesai_bulan_ini' => 0, 'selesai_total' => 0, 'bermasalah' => 0, 'jatuh_tempo' => 0];
  $totalAll = (int) ($ms->tersedia ?? 0) + (int) ($ms->menunggu_konfirmasi ?? 0) + (int) ($ms->selesai_total ?? 0) + (int) ($ms->bermasalah ?? 0);
  $curModemStatus = $modemStatusFilter ?? '';
  $curOffBulan = $offBulanFilter ?? '';
  $filterAreas = $modemAreas ?? $areas;
  $modemBaseQuery = array_filter([
      'tab' => 'ambil_modem',
      'area_id' => $areaId ?? null,
      'off_bulan' => $curOffBulan ?: null,
      'q' => $search ?? null,
  ], fn ($v) => $v !== null && $v !== '');

  $statusSegments = [
      ['val' => '', 'label' => 'Semua', 'count' => $totalAll],
      ['val' => 'Tersedia', 'label' => 'Tersedia', 'count' => (int) ($ms->tersedia ?? 0)],
      ['val' => 'menunggu_konfirmasi', 'label' => 'Menunggu ACC', 'count' => (int) ($ms->menunggu_konfirmasi ?? 0)],
      ['val' => 'jatuh_tempo', 'label' => 'Jatuh Tempo', 'count' => (int) ($ms->jatuh_tempo ?? 0)],
      ['val' => 'Selesai', 'label' => 'Selesai', 'count' => (int) ($ms->selesai_total ?? 0)],
      ['val' => 'Bermasalah', 'label' => 'Tidak Bisa Diambil', 'count' => (int) ($ms->bermasalah ?? 0)],
  ];

  $modemLookup = [];
  foreach ($modemLogs ?? [] as $ml) {
      $st = $ml->modem_status ?? 'Tersedia';
      $modemLookup[(int) $ml->id] = [
          'id' => (int) $ml->id,
          'customer_name' => $ml->customer_name,
          'area_name' => $ml->area_name ?: '-',
          'off_bulan' => $ml->off_bulan ?: '-',
          'modem_status' => $st,
          'is_closed' => in_array($st, ['Selesai', 'Bermasalah'], true),
          'is_waiting_admin' => in_array($st, ['Menunggu Konfirmasi Selesai', 'Menunggu Konfirmasi Bermasalah', 'Perlu Konfirmasi Admin'], true),
          'can_work' => $canWork,
          'can_manage' => $canManage,
          'visit_notes' => array_map(fn ($vn) => [
              'date' => $vn->date_label,
              'status' => $vn->status_label,
              'actor' => $vn->actor_name,
              'note' => $vn->note_clean ?? $vn->note,
          ], $ml->visit_notes ?? []),
      ];
  }
@endphp

{{-- 1 Toolbar Ringkas (Segmen Status + Pencarian + Filter Area & OFF Bulan) --}}
<section aria-label="Filter dan status ambil modem" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/90 dark:border-slate-800 shadow-xs p-3 sm:p-4">
  <div class="flex flex-wrap items-center justify-between gap-2.5">
    <div class="flex items-center gap-1 overflow-x-auto max-w-full pb-0.5 -mx-1 px-1">
      <div class="inline-flex items-center rounded-xl bg-slate-100/90 dark:bg-slate-800/90 p-1 gap-0.5">
        @foreach ($statusSegments as $seg)
          @php $isAct = $curModemStatus === $seg['val']; @endphp
          <a href="{{ route('ops.logbook', array_merge($modemBaseQuery, $seg['val'] !== '' ? ['modem_status' => $seg['val']] : [])) }}"
             class="min-h-[34px] inline-flex items-center gap-1.5 px-2.5 sm:px-3 rounded-lg text-xs whitespace-nowrap transition {{ $isAct ? 'bg-white dark:bg-slate-900 text-[#052659] dark:text-white font-bold shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white font-medium' }}">
            <span>{{ $seg['label'] }}</span>
            <span class="text-[11px] tabular-nums {{ $isAct ? 'text-[#052659]/75 dark:text-sky-300 font-bold' : 'text-slate-400 dark:text-slate-500' }}">{{ $seg['count'] }}</span>
          </a>
        @endforeach
      </div>
    </div>

    <form method="GET" action="{{ route('ops.logbook') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2 w-full xl:w-auto" data-live-search-form>
      <input type="hidden" name="tab" value="ambil_modem">
      @if ($curModemStatus)
        <input type="hidden" name="modem_status" value="{{ $curModemStatus }}">
      @endif

      <input id="m-q" type="search" name="q" value="{{ $search ?? '' }}" placeholder="Cari pelanggan atau area..."
        data-live-search autocomplete="off" aria-label="Cari pelanggan ambil modem"
        class="flex-1 sm:w-52 min-w-0 min-h-[38px] rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/70 px-3 text-xs text-slate-900 dark:text-white placeholder:text-slate-400">

      <select id="m-area" name="area_id" onchange="this.form.submit()" aria-label="Filter area"
        class="min-h-[38px] rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
        <option value="">Semua Area ({{ count($filterAreas) }})</option>
        @foreach ($filterAreas as $ar)
          <option value="{{ $ar->id }}" @selected((int) ($areaId ?? 0) === (int) $ar->id)>{{ $ar->name }}</option>
        @endforeach
      </select>

      <select id="m-off" name="off_bulan" onchange="this.form.submit()" aria-label="Filter OFF bulan"
        class="min-h-[38px] rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5 text-xs text-slate-700 dark:text-slate-200 cursor-pointer">
        <option value="">OFF Bulan</option>
        @foreach ($offBulanOptions ?? [] as $ob)
          <option value="{{ $ob }}" @selected($curOffBulan === $ob)>{{ $ob }}</option>
        @endforeach
      </select>

      @if (! empty($search) || ! empty($areaId) || ! empty($curOffBulan) || ! empty($curModemStatus))
        <a href="{{ route('ops.logbook', ['tab' => 'ambil_modem']) }}"
           class="min-h-[38px] inline-flex items-center px-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800">
          Reset
        </a>
      @endif
    </form>
  </div>
</section>

{{-- Daftar Baris Memanjang (klik baris/kartu langsung buka modal aksi!) --}}
<div data-live-results="ambil_modem" class="space-y-3">
  <script type="application/json" id="vr-modem-data">@json($modemLookup)</script>

  <div class="px-1 text-[11px] text-slate-500 dark:text-slate-400">
    Klik baris untuk update kunjungan atau tinjau riwayat. Klik nama pelanggan untuk timeline lengkap.
  </div>

  {{-- 1. TABEL PENUH (Desktop & Tablet >= 768px) --}}
  <section aria-label="Daftar ambil modem" class="hidden md:block bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/90 dark:border-slate-800 shadow-xs overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse">
        <thead>
          <tr class="border-b border-slate-200 dark:border-slate-800 bg-slate-50/80 dark:bg-slate-800/40 text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
            <th class="py-3 pl-4 pr-3">Pelanggan</th>
            <th class="py-3 px-3">Status</th>
            <th class="py-3 px-3">Area</th>
            <th class="py-3 px-3">OFF Bulan</th>
            <th class="py-3 px-3">Catatan Terakhir</th>
            <th class="py-3 pl-3 pr-4 whitespace-nowrap text-right">Kunjungan / Masuk</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/90">
          @forelse ($modemLogs ?? [] as $log)
            @php
              $st = $log->modem_status ?? 'Tersedia';
              $stBadge = match ($st) {
                'Menunggu Konfirmasi Selesai' => ['Menunggu ACC', 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300'],
                'Menunggu Konfirmasi Bermasalah' => ['ACC Bermasalah', 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-300'],
                'Perlu Konfirmasi Admin' => ['Konfirmasi Admin', 'bg-violet-100 text-violet-800 dark:bg-violet-950/70 dark:text-violet-300'],
                'Selesai' => ['Selesai', 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300'],
                'Bermasalah' => ['Tidak Bisa Diambil', 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300'],
                default => ['Tersedia', 'bg-sky-100 text-sky-800 dark:bg-sky-950/70 dark:text-sky-300'],
              };
              $latestNote = $log->visit_notes[0] ?? null;
              $cleanFallbackNote = $log->notes ? trim(preg_replace('/^Off bulan:\s*[^|]+(\|\s*)?/i', '', (string) $log->notes)) : '';
              $cleanFallbackNote = trim((string) preg_replace('/^\s*[\(\[]\s*(?:memerlukan|perlu|menunggu)?\s*konfirmasi\s*admin[^)\]]*[\)\]]\s*/i', '', $cleanFallbackNote));
              $displayNote = $latestNote ? ($latestNote->note_clean ?? $latestNote->note) : ($cleanFallbackNote !== '' ? $cleanFallbackNote : null);
              $noteCount = count($log->visit_notes ?? []);
            @endphp

            <tr data-modem-row-id="{{ $log->id }}"
                class="hover:bg-sky-50/70 dark:hover:bg-slate-800/60 transition cursor-pointer">
              <td class="py-3.5 pl-4 pr-3 whitespace-nowrap">
                <button type="button" data-customer-history="{{ $log->customer_name }}" data-no-modem-click
                  class="text-left font-bold text-slate-900 dark:text-white hover:text-[#052659] dark:hover:text-sky-300 hover:underline cursor-pointer">
                  {{ $log->customer_name }}
                </button>
                @if ($log->safe_gmaps || $log->wa_clean)
                  <div class="flex items-center gap-2 mt-0.5 text-[11px]" data-no-modem-click>
                    @if ($log->safe_gmaps)
                      <a href="{{ $log->safe_gmaps }}" target="_blank" rel="noopener noreferrer" class="text-blue-700 dark:text-sky-400 hover:underline">Maps</a>
                    @endif
                    @if ($log->wa_clean)
                      <a href="https://wa.me/{{ $log->wa_clean }}" target="_blank" rel="noopener noreferrer" class="text-emerald-700 dark:text-emerald-400 hover:underline">WA</a>
                    @endif
                  </div>
                @endif
              </td>

              <td class="py-3.5 px-3 whitespace-nowrap">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold {{ $stBadge[1] }}">
                  {{ $stBadge[0] }}
                </span>
                @if ($log->next_visit_label && $st === 'Tersedia')
                  <div class="text-[10px] mt-0.5 {{ $log->is_due ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-500' }}">
                    {{ $log->is_due ? 'Jatuh tempo' : 'Kunjungan ulang' }}: {{ $log->next_visit_label }}
                  </div>
                @endif
              </td>

              <td class="py-3.5 px-3 whitespace-nowrap text-slate-700 dark:text-slate-300 font-medium">
                {{ $log->area_name ?: '-' }}
              </td>

              <td class="py-3.5 px-3 whitespace-nowrap text-slate-600 dark:text-slate-300">
                {{ $log->off_bulan ?: '-' }}
              </td>

              <td class="py-3.5 px-3 max-w-[380px]">
                @if ($displayNote)
                  <div class="text-slate-700 dark:text-slate-200 line-clamp-2" title="{{ $displayNote }}">{{ $displayNote }}</div>
                  @if ($noteCount > 1)
                    <span class="text-[10px] font-semibold text-[#052659] dark:text-sky-300">{{ $noteCount }} catatan kunjungan</span>
                  @endif
                @else
                  <span class="text-slate-400">-</span>
                @endif
              </td>

              <td class="py-3.5 pl-3 pr-4 whitespace-nowrap text-right text-slate-500 dark:text-slate-400 tabular-nums">
                @if ($latestNote)
                  <div class="text-slate-700 dark:text-slate-200 font-medium">{{ $latestNote->date_label }}</div>
                  <div class="text-[10px] text-slate-400">Masuk {{ \Carbon\Carbon::parse($log->work_date)->locale('id')->translatedFormat('j M Y') }}</div>
                @else
                  <div>{{ \Carbon\Carbon::parse($log->work_date)->locale('id')->translatedFormat('j M Y') }}</div>
                @endif
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="6" class="py-10 text-center text-slate-500">
                Tidak ada daftar ambil modem untuk filter ini.
              </td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  {{-- 2. DAFTAR BARIS RINGKAS MOBILE (< 768px, tap baris langsung buka aksi!) --}}
  <section aria-label="Daftar ambil modem mobile" class="md:hidden bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/90 dark:border-slate-800 divide-y divide-slate-100 dark:divide-slate-800 overflow-hidden">
    @forelse ($modemLogs ?? [] as $log)
      @php
        $st = $log->modem_status ?? 'Tersedia';
        $stBadge = match ($st) {
          'Menunggu Konfirmasi Selesai' => ['Menunggu ACC', 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-300'],
          'Menunggu Konfirmasi Bermasalah' => ['ACC Bermasalah', 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-300'],
          'Perlu Konfirmasi Admin' => ['Konfirmasi Admin', 'bg-violet-100 text-violet-800 dark:bg-violet-950/70 dark:text-violet-300'],
          'Selesai' => ['Selesai', 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300'],
          'Bermasalah' => ['Tidak Bisa Diambil', 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300'],
          default => ['Tersedia', 'bg-sky-100 text-sky-800 dark:bg-sky-950/70 dark:text-sky-300'],
        };
        $latestNote = $log->visit_notes[0] ?? null;
        $cleanFallbackNote = $log->notes ? trim(preg_replace('/^Off bulan:\s*[^|]+(\|\s*)?/i', '', (string) $log->notes)) : '';
        $cleanFallbackNote = trim((string) preg_replace('/^\s*[\(\[]\s*(?:memerlukan|perlu|menunggu)?\s*konfirmasi\s*admin[^)\]]*[\)\]]\s*/i', '', $cleanFallbackNote));
        $displayNote = $latestNote ? ($latestNote->note_clean ?? $latestNote->note) : ($cleanFallbackNote !== '' ? $cleanFallbackNote : null);
      @endphp

      <div data-modem-row-id="{{ $log->id }}" class="p-3.5 space-y-1.5 active:bg-sky-50/80 dark:active:bg-slate-800/70 transition cursor-pointer">
        <div class="flex items-start justify-between gap-2">
          <div class="min-w-0">
            <button type="button" data-customer-history="{{ $log->customer_name }}" data-no-modem-click
              class="text-left text-sm font-bold text-slate-900 dark:text-white truncate block max-w-full hover:underline cursor-pointer">
              {{ $log->customer_name }}
            </button>
            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
              <span>{{ $log->area_name ?: '-' }}</span>
              @if ($log->off_bulan)
                <span>&middot; OFF {{ $log->off_bulan }}</span>
              @endif
              <span>&middot; {{ $latestNote ? $latestNote->date_label : \Carbon\Carbon::parse($log->work_date)->locale('id')->translatedFormat('j M Y') }}</span>
            </div>
          </div>
          <span class="shrink-0 px-2 py-0.5 rounded-md text-[10px] font-semibold {{ $stBadge[1] }}">{{ $stBadge[0] }}</span>
        </div>

        @if ($log->next_visit_label && $st === 'Tersedia')
          <div class="text-[11px] {{ $log->is_due ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-500' }}">
            {{ $log->is_due ? 'Jatuh tempo' : 'Kunjungan ulang' }}: {{ $log->next_visit_label }}
          </div>
        @endif

        @if ($displayNote)
          <p class="text-xs text-slate-700 dark:text-slate-300 leading-snug">{{ $displayNote }}</p>
        @endif

        @if ($log->safe_gmaps || $log->wa_clean)
          <div class="flex items-center gap-2 pt-1" data-no-modem-click>
            @if ($log->safe_gmaps)
              <a href="{{ $log->safe_gmaps }}" target="_blank" rel="noopener noreferrer"
                 class="min-h-[36px] inline-flex items-center px-3 rounded-lg bg-slate-100 dark:bg-slate-800 text-blue-700 dark:text-sky-300 text-xs font-semibold">Maps</a>
            @endif
            @if ($log->wa_clean)
              <a href="https://wa.me/{{ $log->wa_clean }}" target="_blank" rel="noopener noreferrer"
                 class="min-h-[36px] inline-flex items-center px-3 rounded-lg bg-slate-100 dark:bg-slate-800 text-emerald-700 dark:text-emerald-300 text-xs font-semibold">WA</a>
            @endif
          </div>
        @endif
      </div>
    @empty
      <div class="p-8 text-center text-xs text-slate-500">
        Tidak ada daftar ambil modem untuk filter ini.
      </div>
    @endforelse
  </section>

  {{-- Pagination --}}
  @if (($modemPaginator ?? null) && $modemPaginator->hasPages())
    <div class="flex items-center justify-between gap-2 pt-1 text-xs">
      @if ($modemPaginator->onFirstPage())
        <span class="min-h-[40px] inline-flex items-center px-4 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-400">Sebelumnya</span>
      @else
        <a href="{{ $modemPaginator->previousPageUrl() }}" class="min-h-[40px] inline-flex items-center px-4 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-semibold text-slate-800 dark:text-white">Sebelumnya</a>
      @endif
      <span class="text-slate-500">Halaman {{ $modemPaginator->currentPage() }} / {{ $modemPaginator->lastPage() }}</span>
      @if ($modemPaginator->hasMorePages())
        <a href="{{ $modemPaginator->nextPageUrl() }}" class="min-h-[40px] inline-flex items-center px-4 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 font-semibold text-slate-800 dark:text-white">Berikutnya</a>
      @else
        <span class="min-h-[40px] inline-flex items-center px-4 rounded-xl border border-slate-200 dark:border-slate-800 text-slate-400">Berikutnya</span>
      @endif
    </div>
  @endif
</div>

{{-- Modal Aksi Ambil Modem (Dibuka dari klik baris PC / kartu HP; berisi Riwayat Kunjungan + Aksi sesuai status & role) --}}
<dialog id="dlg-modem-visit" class="vr-dialog vr-dialog-center" closedby="closerequest">
  <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-xl p-5 space-y-4">
    <div class="flex items-start justify-between gap-2">
      <div>
        <h3 id="vr-modem-visit-title" class="text-base font-bold text-slate-900 dark:text-white">Update Kunjungan</h3>
        <p id="vr-modem-visit-sub" class="text-xs text-slate-500 mt-0.5">-</p>
      </div>
      <button type="button" commandfor="dlg-modem-visit" command="close" aria-label="Tutup"
        class="min-h-[38px] min-w-[38px] rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white focus:outline-none cursor-pointer">✕</button>
    </div>

    {{-- Ringkasan Riwayat Kunjungan Pelanggan Ini --}}
    <div id="vr-modem-visit-history" class="hidden rounded-xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700 p-3 space-y-2 max-h-40 overflow-y-auto text-xs"></div>

    {{-- Form Update Kunjungan (Teknisi / Admin saat status Tersedia) --}}
    <form id="vr-modem-visit-form" method="POST" action="" class="space-y-3.5 text-xs">
      @csrf
      <fieldset class="space-y-1.5">
        <legend class="font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Hasil di lapangan</legend>

        <label class="flex items-center gap-3 min-h-[44px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 has-[:checked]:border-[#052659] has-[:checked]:bg-sky-50/70 dark:has-[:checked]:border-sky-400 dark:has-[:checked]:bg-sky-950/40 cursor-pointer transition">
          <input type="radio" name="outcome" value="berhasil" checked class="text-[#052659] focus:ring-[#052659]">
          <span class="font-semibold text-slate-800 dark:text-slate-100">Berhasil diambil</span>
        </label>

        <label class="flex items-center gap-3 min-h-[44px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 has-[:checked]:border-[#052659] has-[:checked]:bg-sky-50/70 dark:has-[:checked]:border-sky-400 dark:has-[:checked]:bg-sky-950/40 cursor-pointer transition">
          <input type="radio" name="outcome" value="gagal" class="text-[#052659] focus:ring-[#052659]">
          <span class="font-semibold text-slate-800 dark:text-slate-100">Tidak bertemu / gagal</span>
        </label>

        <label class="flex items-center gap-3 min-h-[44px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 has-[:checked]:border-[#052659] has-[:checked]:bg-sky-50/70 dark:has-[:checked]:border-sky-400 dark:has-[:checked]:bg-sky-950/40 cursor-pointer transition">
          <input type="radio" name="outcome" value="jadwal_ulang" class="text-[#052659] focus:ring-[#052659]">
          <span class="font-semibold text-slate-800 dark:text-slate-100">Jadwalkan ulang</span>
        </label>

        <label class="flex items-center gap-3 min-h-[44px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 has-[:checked]:border-[#052659] has-[:checked]:bg-sky-50/70 dark:has-[:checked]:border-sky-400 dark:has-[:checked]:bg-sky-950/40 cursor-pointer transition">
          <input type="radio" name="outcome" value="konfirmasi_admin" class="text-[#052659] focus:ring-[#052659]">
          <span class="font-semibold text-slate-800 dark:text-slate-100">Perlu konfirmasi admin</span>
        </label>

        <label class="flex items-center gap-3 min-h-[44px] px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 has-[:checked]:border-rose-600 has-[:checked]:bg-rose-50/70 dark:has-[:checked]:border-rose-400 dark:has-[:checked]:bg-rose-950/40 cursor-pointer transition">
          <input type="radio" name="outcome" value="bermasalah" class="text-rose-600 focus:ring-rose-600">
          <span class="font-semibold text-slate-800 dark:text-slate-100">Tidak bisa diambil</span>
          <span class="ml-auto text-[11px] text-slate-400">pindah / hilang</span>
        </label>
      </fieldset>

      <div>
        <label for="vr-modem-note" class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">
          Catatan <span id="vr-modem-note-req" class="hidden text-rose-600">(wajib)</span>
        </label>
        <textarea id="vr-modem-note" name="note" rows="3" placeholder="Tulis kondisi di lapangan..."
          class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/60 dark:bg-slate-800/60 p-3 text-xs text-slate-900 dark:text-white"></textarea>
      </div>

      <div class="flex justify-end gap-2 pt-1">
        <button type="button" commandfor="dlg-modem-visit" command="close" class="min-h-[44px] px-4 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold text-slate-700 dark:text-slate-200 cursor-pointer">Batal</button>
        <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white font-semibold cursor-pointer">Simpan</button>
      </div>
    </form>

    {{-- Panel Tinjau / ACC Khusus Admin & Owner (tampil saat status Menunggu ACC / Ditutup) --}}
    @if ($canManage)
      <div id="vr-modem-admin-actions" class="hidden space-y-2.5 text-xs pt-1 border-t border-slate-200 dark:border-slate-800">
        <div class="font-semibold text-slate-700 dark:text-slate-200">Keputusan Admin</div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
          <form id="vr-modem-approve-done-form" method="POST" action="">
            @csrf
            <input type="hidden" name="decision" value="approve_done">
            <button type="submit" class="w-full min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold cursor-pointer">ACC Selesai (+1 Stok)</button>
          </form>
          <form id="vr-modem-approve-prob-form" method="POST" action="" onsubmit="return confirm('Tutup permanen tugas ini sebagai Tidak Bisa Diambil?')">
            @csrf
            <input type="hidden" name="decision" value="approve_problem">
            <button type="submit" class="w-full min-h-[44px] rounded-xl bg-rose-700 hover:bg-rose-800 text-white font-semibold cursor-pointer">ACC: Tidak Bisa Diambil</button>
          </form>
          <form id="vr-modem-return-form" method="POST" action="" class="sm:col-span-2">
            @csrf
            <input type="hidden" name="decision" value="return_available">
            <button type="submit" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 text-slate-700 dark:text-slate-200 font-semibold cursor-pointer">Kembalikan ke Tersedia</button>
          </form>
        </div>
      </div>
    @endif

    <div id="vr-modem-waiting-info" class="hidden rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 p-3 text-xs text-amber-900 dark:text-amber-200">
      Sedang menunggu konfirmasi dari Admin kantor.
    </div>
  </div>
</dialog>

{{-- Modal Tambah Daftar Ambil Modem (Khusus Admin / Owner) --}}
@if ($canManage)
  <dialog id="dlg-new-modem" class="vr-dialog vr-dialog-center" closedby="closerequest">
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-xl p-5 space-y-4">
      <div class="flex items-start justify-between gap-2">
        <div>
          <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Daftar Ambil Modem</h3>
          <p class="text-xs text-slate-500">Pelanggan masuk ke daftar Tersedia.</p>
        </div>
        <button type="button" commandfor="dlg-new-modem" command="close" aria-label="Tutup"
          class="min-h-[38px] min-w-[38px] rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white focus:outline-none cursor-pointer">✕</button>
      </div>
      <form method="POST" action="{{ route('ops.logbook.store') }}" class="space-y-3 text-xs">
        @csrf
        <input type="hidden" name="job_type" value="AMBIL_MODEM">
        <input type="hidden" name="sub_type" value="Ambil Modem">
        <div>
          <label class="block font-semibold mb-1">Nama Pelanggan</label>
          <input name="customer_name" type="text" required placeholder="Nama pelanggan..."
            class="w-full min-h-[42px] rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <div>
            <label class="block font-semibold mb-1">Area</label>
            <select name="area_id" class="w-full min-h-[42px] rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
              <option value="">Pilih area...</option>
              @foreach ($areas as $ar)
                <option value="{{ $ar->id }}">{{ $ar->name }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label class="block font-semibold mb-1">OFF Bulan</label>
            <input name="off_bulan" type="text" placeholder="Contoh: Desember"
              class="w-full min-h-[42px] rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
          <div>
            <label class="block font-semibold mb-1">Nomor WA</label>
            <input name="whatsapp" type="text" placeholder="08123456789"
              class="w-full min-h-[42px] rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Link Google Maps</label>
            <input name="gmaps_url" type="url" placeholder="https://maps.app.goo.gl/..."
              class="w-full min-h-[42px] rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
        </div>
        <div>
          <label class="block font-semibold mb-1">Catatan</label>
          <textarea name="notes" rows="2" placeholder="Keterangan tambahan (opsional)..."
            class="w-full rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-3"></textarea>
        </div>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" commandfor="dlg-new-modem" command="close" class="min-h-[42px] px-4 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold cursor-pointer">Batal</button>
          <button type="submit" class="min-h-[42px] px-5 rounded-xl bg-[#052659] text-white font-semibold cursor-pointer">Simpan</button>
        </div>
      </form>
    </div>
  </dialog>
@endif
