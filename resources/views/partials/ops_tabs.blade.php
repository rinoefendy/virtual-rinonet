@php
  $curTab = $opsTab ?? (request()->routeIs('ops.home') ? 'tugas' : (request()->query('tab') === 'ambil_modem' ? 'ambil_modem' : 'logbook'));
  $taskBadge = (int) ($activeTaskCount ?? $activeLogCount ?? 0);
  $logbookBadge = $curTab === 'logbook' ? 0 : (int) ($newLogbookCount ?? 0);
  $modemBadge = (int) ($pendingModemCount ?? 0);
@endphp
<nav aria-label="Tab operasional utama" class="vr-folder-tabs-wrap">
  <div class="vr-folder-tabs">
    <a href="{{ route('ops.home') }}" data-ops-tab aria-current="{{ $curTab === 'tugas' ? 'page' : 'false' }}"
       class="vr-folder-tab {{ $curTab === 'tugas' ? 'is-active' : '' }}">
      <span>Tugas</span>
      @if ($taskBadge > 0)
        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold leading-none {{ $curTab === 'tugas' ? 'bg-[#052659] text-white dark:bg-sky-400 dark:text-slate-950' : 'bg-white/20 text-white' }}">{{ $taskBadge }}</span>
      @endif
    </a>

    <a href="{{ route('ops.logbook') }}" data-ops-tab aria-current="{{ $curTab === 'logbook' ? 'page' : 'false' }}"
       class="vr-folder-tab {{ $curTab === 'logbook' ? 'is-active' : '' }}">
      <span>Logbook</span>
      @if ($logbookBadge > 0)
        <span data-logbook-badge class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold leading-none bg-emerald-500 text-white" title="{{ $logbookBadge }} catatan logbook baru">{{ $logbookBadge > 99 ? '99+' : $logbookBadge }}</span>
      @endif
    </a>

    <a href="{{ route('ops.logbook', ['tab' => 'ambil_modem']) }}" data-ops-tab aria-current="{{ $curTab === 'ambil_modem' ? 'page' : 'false' }}"
       class="vr-folder-tab {{ $curTab === 'ambil_modem' ? 'is-active' : '' }}">
      <span class="truncate">Ambil Modem</span>
      @if ($modemBadge > 0)
        <span class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold leading-none bg-rose-600 text-white" title="{{ $modemBadge }} tugas ambil modem perlu perhatian">{{ $modemBadge }}</span>
      @endif
    </a>
  </div>
  <div class="vr-folder-tabs-base" aria-hidden="true"></div>
</nav>
