@extends('ops.layout')

@php use App\Usecase\Ops\CentralAuthUsecase; @endphp

@section('title', 'Absensi & Tim Hari Ini')
@section('page_title', 'Absensi & Ketersediaan Tim')

@section('header_actions')
  @if (CentralAuthUsecase::can('attendance.manage'))
    <button type="button" commandfor="dlg-manual-absen" command="show-modal"
      class="min-h-[40px] rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white px-3.5 text-xs font-semibold cursor-pointer">
      Koreksi Absen
    </button>
  @endif
@endsection

@section('content')
  {{-- Sub-tab Absensi & Jadwal Libur --}}
  <nav aria-label="Tab absensi dan libur" class="vr-glass rounded-2xl p-1.5 grid grid-cols-2 gap-1.5 max-w-md">
    <a href="{{ route('ops.attendance') }}" class="min-h-[40px] rounded-xl bg-[#052659] text-white text-xs font-extrabold inline-flex items-center justify-center">Absensi</a>
    <a href="{{ route('ops.leaves') }}" class="min-h-[40px] rounded-xl text-slate-700 dark:text-slate-200 hover:bg-white/70 dark:hover:bg-slate-800/70 text-xs font-extrabold inline-flex items-center justify-center">Jadwal Libur &amp; Izin</a>
  </nav>

  {{-- Peringatan Coverage Teknisi --}}
  @if ($coverageAlerts !== [])
    <section role="alert" class="rounded-2xl bg-amber-50 dark:bg-amber-950/50 border border-amber-300 dark:border-amber-800 p-4 space-y-1.5">
      <div class="text-xs font-extrabold uppercase tracking-wider text-amber-900 dark:text-amber-200">Peringatan Coverage Teknisi</div>
      <div class="flex flex-wrap gap-2 text-xs text-amber-900 dark:text-amber-100">
        @foreach ($coverageAlerts as $al)
          <span class="px-2.5 py-1 rounded-lg bg-amber-100 dark:bg-amber-900/60 font-semibold">
            {{ $al->date }}: hanya {{ $al->available }}/{{ $al->total }} teknisi tersedia (minimal {{ $al->min_required }})
          </span>
        @endforeach
      </div>
    </section>
  @endif

  {{-- Pengumuman Aktif --}}
  @if ($announcements !== [])
    <section class="grid grid-cols-1 md:grid-cols-2 gap-3">
      @foreach ($announcements as $ann)
        <div class="vr-glass rounded-2xl p-4 border-l-4 border-l-blue-700">
          <div class="flex items-center justify-between gap-2">
            <h2 class="text-xs font-extrabold uppercase tracking-wider text-[#052659] dark:text-sky-300">Pengumuman ({{ strtoupper($ann->slot) }})</h2>
            <span class="text-[10px] text-slate-500">{{ \Carbon\Carbon::parse($ann->created_at)->format('d M H:i') }}</span>
          </div>
          <div class="font-bold text-sm text-slate-900 dark:text-white mt-1">{{ $ann->title }}</div>
          <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5 whitespace-pre-line">{{ $ann->body }}</p>
        </div>
      @endforeach
    </section>
  @endif

  {{-- Kartu Absen Mandiri + Ringkasan Hari Ini --}}
  <section class="grid grid-cols-1 lg:grid-cols-12 gap-4">
    <div class="lg:col-span-5 vr-glass rounded-3xl p-5 space-y-4">
      <div class="flex items-center justify-between">
        <div>
          <div class="text-xs font-semibold text-slate-500 dark:text-slate-400">Absensi Mandiri</div>
          <div class="text-base font-extrabold text-[#052659] dark:text-white">{{ $myEmployee->full_name ?? auth()->user()->name }}</div>
        </div>
        <span class="text-xs font-mono px-2.5 py-1 rounded-lg bg-blue-50 dark:bg-slate-800 text-[#052659] dark:text-sky-200 font-semibold">
          {{ $settings->work_start ?? '08:00' }} - {{ $settings->work_end ?? '17:00' }}
        </span>
      </div>

      <div class="grid grid-cols-2 gap-2.5 text-xs">
        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/80 p-3">
          <div class="text-slate-500 dark:text-slate-400">Datang</div>
          <div class="text-lg font-extrabold text-slate-900 dark:text-white mt-0.5">
            {{ $myLogToday && $myLogToday->clock_in_at ? \Carbon\Carbon::parse($myLogToday->clock_in_at)->timezone('Asia/Jakarta')->format('H:i') : '--:--' }}
          </div>
        </div>
        <div class="rounded-2xl bg-slate-50 dark:bg-slate-800/80 p-3">
          <div class="text-slate-500 dark:text-slate-400">Pulang</div>
          <div class="text-lg font-extrabold text-slate-900 dark:text-white mt-0.5">
            {{ $myLogToday && $myLogToday->clock_out_at ? \Carbon\Carbon::parse($myLogToday->clock_out_at)->timezone('Asia/Jakarta')->format('H:i') : '--:--' }}
          </div>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-2.5">
        <button type="button" commandfor="dlg-absen-choice" command="show-modal" @disabled($myLogToday && $myLogToday->clock_in_at)
          class="w-full min-h-[46px] rounded-2xl font-bold text-xs transition cursor-pointer {{ $myLogToday && $myLogToday->clock_in_at ? 'bg-slate-200 text-slate-500 dark:bg-slate-800 cursor-not-allowed' : 'bg-[#052659] hover:bg-[#0A3A82] text-white shadow-md' }}">
          Absen Masuk / Izin
        </button>

        <form method="POST" action="{{ route('ops.attendance.clock_out') }}" data-gps-form>
          @csrf
          <input type="hidden" name="lat">
          <input type="hidden" name="lng">
          <button type="submit" @disabled(! $myLogToday || ! $myLogToday->clock_in_at || $myLogToday->clock_out_at)
            class="w-full min-h-[46px] rounded-2xl font-bold text-xs transition cursor-pointer {{ (! $myLogToday || ! $myLogToday->clock_in_at || $myLogToday->clock_out_at) ? 'bg-slate-200 text-slate-500 dark:bg-slate-800 cursor-not-allowed' : 'bg-emerald-700 hover:bg-emerald-800 text-white shadow-md' }}">
            Absen Pulang
          </button>
        </form>
      </div>

      {{-- Offline Queue Box (auto shown when device has queued attendance) --}}
      <div id="vr-offline-queue-box" class="hidden rounded-2xl border border-amber-300 bg-amber-50 dark:bg-amber-950/50 p-3 text-xs space-y-2">
        <div class="flex items-center justify-between gap-2">
          <span class="font-bold text-amber-900 dark:text-amber-200">Antrean Absen Offline (<span id="vr-offline-count">0</span>)</span>
          <button id="vr-sync-offline-btn" type="button" class="px-3 py-1 rounded-full bg-[#052659] text-white text-[11px] font-bold cursor-pointer">Kirim Sekarang</button>
        </div>
      </div>

      {{-- Bottom Sheet 4 Pilihan Absensi (Adopsi Virtual Sencha) --}}
      <dialog id="dlg-absen-choice" class="vr-dialog">
        <div class="vr-glass rounded-3xl p-5 space-y-3">
          <div class="flex items-start justify-between gap-2">
            <div>
              <h3 class="text-base font-extrabold text-[#052659] dark:text-white">Absensi Hari Ini</h3>
              <p class="text-xs text-slate-500">Pilih status kehadiran Anda hari ini.</p>
            </div>
            <button type="button" commandfor="dlg-absen-choice" command="close" class="min-h-[36px] min-w-[36px] rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 cursor-pointer">✕</button>
          </div>
          <div class="space-y-2.5">
            <button type="button" id="vr-open-camera-absen" class="w-full text-left rounded-2xl bg-[#052659] text-white px-4 py-3.5 shadow-md active:scale-[0.99] transition cursor-pointer">
              <div class="text-sm font-extrabold">Absen Masuk</div>
              <div class="text-[11px] text-sky-200">{{ ($isSuperadmin ?? false) ? 'Mode Superadmin · foto opsional' : 'Kamera depan langsung + GPS kantor' }}</div>
            </button>
            <a href="{{ route('ops.leaves') }}" class="block rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 px-4 py-3 text-amber-900 dark:text-amber-200">
              <div class="text-sm font-extrabold">Izin / Sakit (SKD) / Jatah Libur</div>
              <div class="text-[11px] opacity-80">Catat jadwal libur, izin, atau unggah surat dokter</div>
            </a>
          </div>
        </div>
      </dialog>

      {{-- Bottom Sheet Kamera Depan Live + GPS --}}
      <dialog id="dlg-camera-absen" class="vr-dialog">
        <div class="vr-glass rounded-3xl p-5 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <div>
              <h3 class="text-base font-extrabold text-[#052659] dark:text-white">Absen Masuk (Kamera Depan)</h3>
              <p id="vr-gps-live-badge" class="text-[11px] text-slate-500">Membaca lokasi GPS...</p>
            </div>
            <button type="button" id="vr-close-camera-absen" class="min-h-[36px] min-w-[36px] rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 cursor-pointer">✕</button>
          </div>

          <div class="relative rounded-2xl overflow-hidden bg-[#021024] aspect-[4/3] flex items-center justify-center">
            <video id="vr-cam-video" autoplay playsinline muted class="w-full h-full object-cover"></video>
            <canvas id="vr-cam-canvas" class="hidden"></canvas>
            <img id="vr-cam-preview" class="hidden w-full h-full object-cover" alt="Preview foto absen">
            <div id="vr-cam-status" class="absolute inset-0 flex items-center justify-center bg-[#021024]/80 text-white text-xs font-semibold">Membuka kamera...</div>
          </div>

          <div class="flex gap-2">
            <button type="button" id="vr-cam-capture" class="flex-1 min-h-[42px] rounded-xl bg-[#052659] text-white text-xs font-bold cursor-pointer">Ambil Foto</button>
            <button type="button" id="vr-cam-retake" class="hidden flex-1 min-h-[42px] rounded-xl bg-slate-200 dark:bg-slate-700 text-xs font-bold cursor-pointer">Ulangi</button>
          </div>

          <form id="vr-clockin-camera-form" method="POST" action="{{ route('ops.attendance.clock_in') }}" enctype="multipart/form-data" class="space-y-2.5 text-xs"
            data-office-lat="{{ $settings->office_lat ?? '' }}" data-office-lng="{{ $settings->office_lng ?? '' }}" data-office-radius="{{ $settings->radius_meters ?? 150 }}" data-require-photo="{{ ($isSuperadmin ?? false) ? '0' : '1' }}">
            @csrf
            <input type="hidden" name="lat" id="vr-cam-lat">
            <input type="hidden" name="lng" id="vr-cam-lng">
            <input type="file" name="photo" id="vr-cam-file" accept="image/*" class="hidden">
            <input type="text" name="notes" placeholder="Catatan singkat (opsional)..." class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            <button type="submit" id="vr-cam-submit" class="w-full min-h-[46px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-extrabold cursor-pointer">
              Simpan Absen Masuk
            </button>
          </form>
        </div>
      </dialog>

      <div class="text-[11px] text-slate-500 dark:text-slate-400">
        @if ($settings && $settings->office_lat && $settings->office_lng)
          Geofence aktif: radius maksimal <strong>{{ $settings->radius_meters }}m</strong> dari {{ $settings->office_name }}.
        @else
          Geofence GPS kantor belum disetel (absen tetap tercatat dengan koordinat perangkat jika tersedia).
        @endif
      </div>
    </div>

    <div class="lg:col-span-7 grid grid-cols-2 sm:grid-cols-4 gap-3 content-start">
      <div class="vr-glass rounded-2xl p-4">
        <div class="text-xs font-semibold text-slate-500">Hadir</div>
        <div class="text-2xl font-extrabold text-emerald-700 dark:text-emerald-400 mt-1">{{ $summary['hadir'] }}</div>
      </div>
      <div class="vr-glass rounded-2xl p-4">
        <div class="text-xs font-semibold text-slate-500">Terlambat</div>
        <div class="text-2xl font-extrabold text-amber-700 dark:text-amber-400 mt-1">{{ $summary['terlambat'] }}</div>
      </div>
      <div class="vr-glass rounded-2xl p-4">
        <div class="text-xs font-semibold text-slate-500">Libur / Izin</div>
        <div class="text-2xl font-extrabold text-blue-700 dark:text-sky-400 mt-1">{{ $summary['libur_izin'] }}</div>
      </div>
      <div class="vr-glass rounded-2xl p-4">
        <div class="text-xs font-semibold text-slate-500">Belum Absen</div>
        <div class="text-2xl font-extrabold text-rose-700 dark:text-rose-400 mt-1">{{ $summary['belum_absen'] }}</div>
      </div>

      <div class="col-span-2 sm:col-span-4 vr-glass rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <div class="text-xs font-bold text-[#052659] dark:text-white">Filter Tanggal Pantauan Tim</div>
          <div class="text-[11px] text-slate-500">Menampilkan status kehadiran & rekap bulan {{ \Carbon\Carbon::parse($today)->translatedFormat('F Y') }}</div>
        </div>
        <form method="GET" action="{{ route('ops.attendance') }}" class="flex items-center gap-2">
          <input type="date" name="date" value="{{ $today }}" class="min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 text-xs">
          <button type="submit" class="min-h-[38px] px-3.5 rounded-xl bg-slate-900 dark:bg-slate-700 text-white text-xs font-semibold cursor-pointer">Lihat</button>
        </form>
      </div>
    </div>
  </section>

  {{-- Daftar Tim Hari Ini + Rekap Bulan Berjalan --}}
  <section class="vr-glass rounded-3xl p-4 sm:p-5 space-y-3">
    <h2 class="text-sm font-bold text-[#052659] dark:text-white">Status Tim ({{ $today }}) & Rekap Bulan Ini</h2>
    <div tabindex="0" role="region" aria-label="Tabel kehadiran tim" class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse">
        <thead>
          <tr class="border-b border-slate-200 dark:border-slate-700 text-slate-500 dark:text-slate-400">
            <th class="py-2.5 pr-3 font-semibold">Nama & Jabatan</th>
            <th class="py-2.5 pr-3 font-semibold">Status Hari Ini</th>
            <th class="py-2.5 pr-3 font-semibold">Datang / Pulang</th>
            <th class="py-2.5 pr-3 font-semibold text-right">Hadir Bln Ini</th>
            <th class="py-2.5 pr-3 font-semibold text-right">Telat</th>
            <th class="py-2.5 font-semibold text-right">Libur/Izin</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
          @foreach ($teamStatus as $row)
            @php
              $emp = $row->employee;
              $mc = $monthlyCounts->get($emp->id);
              $ml = $monthlyLeaves->get($emp->id);
              $badgeClass = match ($row->state) {
                'hadir', 'manual' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300',
                'terlambat', 'setengah_hari' => 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300',
                'libur', 'izin', 'sakit', 'cuti', 'tukar_libur' => 'bg-blue-100 text-blue-800 dark:bg-blue-950/60 dark:text-sky-300',
                'bebas_absen' => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
                default => 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300',
              };
            @endphp
            <tr>
              <td class="py-2.5 pr-3">
                <div class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                  <span>{{ $emp->full_name }}</span>
                  @if ($emp->is_technician)
                    <span class="text-[10px] px-1.5 py-0.5 rounded bg-sky-100 dark:bg-sky-950 text-sky-800 dark:text-sky-200 font-semibold">Teknisi</span>
                  @endif
                </div>
                <div class="text-[11px] text-slate-500">{{ $emp->jabatan_name ?: '-' }} · {{ $emp->divisi_name ?: '-' }}</div>
              </td>
              <td class="py-2.5 pr-3 whitespace-nowrap">
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $badgeClass }}">{{ str_replace('_', ' ', ucfirst($row->state)) }}</span>
              </td>
              <td class="py-2.5 pr-3 font-mono whitespace-nowrap">
                @if ($row->log)
                  {{ $row->log->clock_in_at ? \Carbon\Carbon::parse($row->log->clock_in_at)->timezone('Asia/Jakarta')->format('H:i') : '-' }}
                  /
                  {{ $row->log->clock_out_at ? \Carbon\Carbon::parse($row->log->clock_out_at)->timezone('Asia/Jakarta')->format('H:i') : '-' }}
                @else
                  -
                @endif
              </td>
              <td class="py-2.5 pr-3 text-right font-semibold">{{ $mc->total_days ?? 0 }}</td>
              <td class="py-2.5 pr-3 text-right text-amber-700 dark:text-amber-400">{{ $mc->late_days ?? 0 }}</td>
              <td class="py-2.5 text-right text-blue-700 dark:text-sky-300">{{ $ml->leave_days ?? 0 }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>

  @if (CentralAuthUsecase::can('attendance.manage'))
    <dialog id="dlg-manual-absen" class="vr-dialog">
      <div class="vr-glass rounded-3xl p-6 space-y-4">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-[#052659] dark:text-white">Koreksi Absensi Manual</h3>
          <button type="button" commandfor="dlg-manual-absen" command="close" class="min-h-[36px] min-w-[36px] rounded-lg text-slate-500 cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('ops.attendance.manual') }}" class="space-y-3 text-xs">
          @csrf
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block font-semibold mb-1">Karyawan</label>
              <select name="employee_id" required class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                @foreach ($activeEmployees as $emp)
                  <option value="{{ $emp->id }}">{{ $emp->full_name }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label class="block font-semibold mb-1">Tanggal</label>
              <input type="date" name="work_date" value="{{ $today }}" required class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
            <div>
              <label class="block font-semibold mb-1">Jam Datang</label>
              <input type="time" name="clock_in_time" value="08:00" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
            <div>
              <label class="block font-semibold mb-1">Jam Pulang</label>
              <input type="time" name="clock_out_time" value="17:00" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
          </div>
          <div>
            <label class="block font-semibold mb-1">Status</label>
            <select name="status" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
              <option value="hadir">Hadir</option>
              <option value="terlambat">Terlambat</option>
              <option value="setengah_hari">Setengah Hari</option>
              <option value="manual">Manual</option>
            </select>
          </div>
          <div>
            <label class="block font-semibold mb-1">Catatan Koreksi</label>
            <input type="text" name="notes" placeholder="Alasan koreksi..." class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div class="flex justify-end gap-2 pt-2">
            <button type="button" commandfor="dlg-manual-absen" command="close" class="min-h-[40px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
            <button type="submit" class="min-h-[40px] px-5 rounded-xl bg-[#052659] text-white font-semibold cursor-pointer">Simpan</button>
          </div>
        </form>
      </div>
    </dialog>
  @endif
@endsection
