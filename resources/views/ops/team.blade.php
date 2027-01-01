@extends('ops.layout')

@php
  use App\Usecase\Ops\CentralAuthUsecase;
  $canHr = CentralAuthUsecase::can('payroll.manage') || CentralAuthUsecase::can('attendance.manage');
@endphp

@section('title', 'Tim, Area & Pengaturan Kantor')
@section('page_title', 'Tim, Master Area & Pengaturan Kantor')

@section('header_actions')
  <div class="flex flex-wrap items-center gap-2">
    @if (! empty($legacySyncEnabled) && (int) auth()->user()?->access_type === 1)
      <form method="POST" action="{{ route('ops.team.sync_legacy') }}" onsubmit="return confirm('Tarik data terbaru dari Supabase & Firebase sekaligus (read-only, tanpa mendobelkan data)?');">
        @csrf
        <button type="submit"
          class="min-h-[40px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white px-3.5 text-xs font-semibold cursor-pointer">
          Tarik Data Terbaru
        </button>
      </form>
    @endif
    @if ($canHr)
      <button type="button" commandfor="dlg-add-employee" command="show-modal"
        class="min-h-[40px] rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white px-3.5 text-xs font-semibold cursor-pointer">
        + Tambah Karyawan
      </button>
    @endif
  </div>
@endsection

@section('content')
  {{-- Direktori Karyawan --}}
  <section class="vr-glass rounded-3xl p-4 sm:p-5 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div>
        <h2 class="text-sm font-bold text-[#052659] dark:text-white">Direktori Karyawan & Teknisi ({{ count($employees) }})</h2>
        <p class="text-xs text-slate-500">Menambah karyawan di sini otomatis membuat / menautkan akunnya di Central Auth (port 2020).</p>
      </div>
    </div>

    <div tabindex="0" role="region" aria-label="Tabel karyawan" class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse">
        <thead>
          <tr class="border-b border-slate-200 dark:border-slate-700 text-slate-500">
            <th class="py-2 pr-3 font-semibold">Nickname &amp; Nama Lengkap</th>
            <th class="py-2 pr-3 font-semibold">Divisi / Jabatan</th>
            <th class="py-2 pr-3 font-semibold">Penanda</th>
            <th class="py-2 pr-3 font-semibold">Status</th>
            <th class="py-2 text-right font-semibold">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
          @foreach ($employees as $emp)
            @php $nick = trim((string) ($emp->nickname ?? '')) ?: $emp->full_name; @endphp
            <tr class="{{ $emp->status === 'active' ? '' : 'opacity-60' }}">
              <td class="py-2.5 pr-3">
                <div class="flex items-center gap-2 flex-wrap">
                  <span class="font-extrabold text-[#052659] dark:text-white">{{ $nick }}</span>
                  @if ($canHr)
                    <form method="POST" action="{{ route('ops.team.employees.nickname', $emp->id) }}" class="inline-flex items-center gap-1">
                      @csrf
                      <input type="text" name="nickname" value="{{ $emp->nickname }}" placeholder="Nickname..." maxlength="60"
                        class="w-24 min-h-[28px] rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-2 text-[11px] text-slate-800 dark:text-slate-100">
                      <button type="submit" class="min-h-[28px] px-2 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-[10px] font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                        Simpan
                      </button>
                    </form>
                  @endif
                </div>
                <div class="text-[11px] text-slate-600 dark:text-slate-400 mt-0.5">{{ $emp->full_name }}</div>
                <div class="text-[11px] font-mono text-slate-400">{{ $emp->username }} · {{ $emp->email ?: '-' }}</div>
              </td>
              <td class="py-2.5 pr-3">
                <div>{{ $emp->jabatan_name ?: '-' }}</div>
                <div class="text-[11px] text-slate-500">{{ $emp->divisi_name ?: '-' }}</div>
              </td>
              <td class="py-2.5 pr-3 space-x-1 whitespace-nowrap">
                @if ($emp->is_technician)
                  <span class="px-2 py-0.5 rounded bg-sky-100 dark:bg-sky-950 text-sky-800 dark:text-sky-200 font-semibold">Teknisi</span>
                @endif
                <span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">{{ $emp->needs_attendance ? 'Wajib Absen' : 'Bebas Absen' }}</span>
              </td>
              <td class="py-2.5 pr-3 whitespace-nowrap">
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $emp->status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                  {{ $emp->status === 'active' ? 'Aktif' : 'Resign' }}
                </span>
              </td>
              <td class="py-2.5 text-right whitespace-nowrap">
                @if ($canHr && (int) $emp->user_id !== (int) auth()->id())
                  <form method="POST" action="{{ route('ops.team.employees.toggle', $emp->id) }}" onsubmit="return confirm('Ubah status aktif/resign karyawan ini?')">
                    @csrf
                    <button type="submit" class="text-xs font-semibold {{ $emp->status === 'active' ? 'text-rose-600' : 'text-emerald-700' }} hover:underline cursor-pointer">
                      {{ $emp->status === 'active' ? 'Tandai Resign' : 'Aktifkan' }}
                    </button>
                  </form>
                @endif
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  </section>

  {{-- Pengaturan GPS Kantor & Coverage + Master Area + Pengumuman --}}
  <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
    <section class="vr-glass rounded-3xl p-5 space-y-4">
      <div class="flex items-center justify-between gap-2">
        <h2 class="text-sm font-bold text-[#052659] dark:text-white">Pengaturan GPS Kantor & Batas Coverage</h2>
        <button id="vr-capture-office-gps" type="button" class="min-h-[34px] px-3 rounded-lg bg-blue-50 dark:bg-slate-800 text-[#052659] dark:text-sky-200 text-xs font-semibold cursor-pointer">
          Ambil GPS Saat Ini
        </button>
      </div>
      <form method="POST" action="{{ route('ops.team.settings.save') }}" class="space-y-3 text-xs">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold mb-1">Nama Kantor</label>
            <input name="office_name" type="text" value="{{ $settings->office_name ?? 'Kantor RinoNet' }}" required class="w-full min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Radius Absen (meter)</label>
            <input name="radius_meters" type="number" value="{{ $settings->radius_meters ?? 150 }}" required class="w-full min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Latitude Kantor</label>
            <input id="office-lat-input" name="office_lat" type="text" value="{{ $settings->office_lat ?? '' }}" placeholder="-7.xxxx" class="w-full min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 font-mono">
          </div>
          <div>
            <label class="block font-semibold mb-1">Longitude Kantor</label>
            <input id="office-lng-input" name="office_lng" type="text" value="{{ $settings->office_lng ?? '' }}" placeholder="110.xxxx" class="w-full min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 font-mono">
          </div>
          <div>
            <label class="block font-semibold mb-1">Jam Masuk</label>
            <input name="work_start" type="time" value="{{ $settings->work_start ?? '08:00' }}" required class="w-full min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Jam Pulang</label>
            <input name="work_end" type="time" value="{{ $settings->work_end ?? '17:00' }}" required class="w-full min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Toleransi Telat (menit)</label>
            <input name="late_tolerance_minutes" type="number" value="{{ $settings->late_tolerance_minutes ?? 15 }}" required class="w-full min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Min. Teknisi / Hari (Coverage Alert)</label>
            <input name="min_technicians_per_day" type="number" value="{{ $settings->min_technicians_per_day ?? 2 }}" required class="w-full min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
        </div>
        <input type="hidden" name="cutoff_day" value="{{ $settings->cutoff_day ?? 25 }}">
        <div class="flex justify-end">
          <button type="submit" class="min-h-[40px] px-5 rounded-xl bg-[#052659] text-white font-semibold cursor-pointer">Simpan Pengaturan</button>
        </div>
      </form>
    </section>

    <div class="space-y-5">
      {{-- Master Area --}}
      <section class="vr-glass rounded-3xl p-5 space-y-3">
        <h2 class="text-sm font-bold text-[#052659] dark:text-white">Master Area Layanan ({{ count($areas) }})</h2>
        <form method="POST" action="{{ route('ops.team.areas.store') }}" class="flex gap-2 text-xs">
          @csrf
          <input name="name" type="text" required placeholder="Nama area / kecamatan..." class="flex-1 min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          <button type="submit" class="min-h-[38px] px-4 rounded-xl bg-[#052659] text-white font-semibold cursor-pointer">Tambah</button>
        </form>
        <div class="flex flex-wrap gap-2">
          @forelse ($areas as $ar)
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-xs">
              <span>{{ $ar->name }}</span>
              <form method="POST" action="{{ route('ops.team.areas.destroy', $ar->id) }}" class="inline">
                @csrf
                @method('DELETE')
                <button type="submit" class="text-rose-500 hover:text-rose-700 font-bold cursor-pointer" aria-label="Hapus area {{ $ar->name }}">×</button>
              </form>
            </span>
          @empty
            <span class="text-xs text-slate-500">Belum ada area ditambahkan.</span>
          @endforelse
        </div>
      </section>

      {{-- Papan Pengumuman --}}
      <section class="vr-glass rounded-3xl p-5 space-y-3">
        <h2 class="text-sm font-bold text-[#052659] dark:text-white">Papan Pengumuman Tim</h2>
        <form method="POST" action="{{ route('ops.team.announcements.store') }}" class="space-y-2 text-xs">
          @csrf
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
            <input name="title" type="text" required placeholder="Judul pengumuman..." class="sm:col-span-2 min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            <select name="slot" class="min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5">
              <option value="umum">Umum</option>
              <option value="pagi">Sesi Pagi</option>
              <option value="siang">Sesi Siang</option>
            </select>
          </div>
          <textarea name="body" rows="2" required placeholder="Isi pesan untuk seluruh tim..." class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 p-2.5"></textarea>
          <div class="flex justify-end">
            <button type="submit" class="min-h-[36px] px-4 rounded-xl bg-[#052659] text-white font-semibold cursor-pointer">Terbitkan</button>
          </div>
        </form>
      </section>
    </div>
  </div>

  {{-- Dialog Tambah Karyawan --}}
  <dialog id="dlg-add-employee" class="vr-dialog">
    <div class="vr-glass rounded-3xl p-6 space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="text-base font-bold text-[#052659] dark:text-white">Tambah Karyawan (Sinkron ke Central Auth)</h3>
        <button type="button" commandfor="dlg-add-employee" command="close" class="min-h-[36px] min-w-[36px] rounded-lg text-slate-500 cursor-pointer">✕</button>
      </div>
      <form method="POST" action="{{ route('ops.team.employees.store') }}" class="space-y-3 text-xs">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold mb-1">Username Login</label>
            <input name="username" type="text" required placeholder="yoga" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Nama Lengkap</label>
            <input name="full_name" type="text" required placeholder="Yoga Pratama" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Nickname (Nama Panggilan)</label>
            <input name="nickname" type="text" placeholder="Yoga" maxlength="60" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Email</label>
            <input name="email" type="email" required placeholder="yoga@rinonet.id" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Password Awal (opsional jika akun sudah ada)</label>
            <input name="password" type="password" minlength="6" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Jabatan</label>
            <select name="jabatan_id" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
              <option value="">Pilih jabatan...</option>
              @foreach ($jabatan as $j)
                <option value="{{ $j->id }}">{{ $j->name }} ({{ $j->divisi_name }})</option>
              @endforeach
            </select>
          </div>
          <div>
            <label class="block font-semibold mb-1">Role Virtual RinoNet (Central Auth)</label>
            <select name="central_role" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
              @foreach ($centralRoles as $cr)
                <option value="{{ $cr->role_code }}">{{ $cr->role_name }}</option>
              @endforeach
            </select>
          </div>
        </div>
        <div class="flex flex-wrap gap-4 pt-1">
          <label class="inline-flex items-center gap-2 font-semibold cursor-pointer">
            <input type="checkbox" name="is_technician" value="1" checked class="rounded border-slate-300">
            Termasuk Teknisi Lapangan (dihitung Coverage)
          </label>
          <label class="inline-flex items-center gap-2 font-semibold cursor-pointer">
            <input type="checkbox" name="needs_attendance" value="1" checked class="rounded border-slate-300">
            Wajib Absen Harian
          </label>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" commandfor="dlg-add-employee" command="close" class="min-h-[40px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
          <button type="submit" class="min-h-[40px] px-5 rounded-xl bg-[#052659] text-white font-semibold cursor-pointer">Simpan Karyawan</button>
        </div>
      </form>
    </div>
  </dialog>
@endsection
