@extends('ops.layout')

@php use App\Usecase\Ops\CentralAuthUsecase; $canManage = CentralAuthUsecase::can('attendance.manage'); @endphp

@section('title', 'Jadwal Libur & Izin')
@section('page_title', 'Jadwal Libur, Izin & SKD')

@section('header_actions')
  <button type="button" commandfor="dlg-add-leave" command="show-modal"
    class="min-h-[40px] rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white px-3.5 text-xs font-semibold cursor-pointer">
    + Ajukan / Catat Libur
  </button>
@endsection

@section('content')
  {{-- Sub-tab Absensi & Jadwal Libur --}}
  <nav aria-label="Tab absensi dan libur" class="vr-glass rounded-2xl p-1.5 grid grid-cols-2 gap-1.5 max-w-md">
    <a href="{{ route('ops.attendance') }}" class="min-h-[40px] rounded-xl text-slate-700 dark:text-slate-200 hover:bg-white/70 dark:hover:bg-slate-800/70 text-xs font-extrabold inline-flex items-center justify-center">Absensi</a>
    <a href="{{ route('ops.leaves') }}" class="min-h-[40px] rounded-xl bg-[#052659] text-white text-xs font-extrabold inline-flex items-center justify-center">Jadwal Libur &amp; Izin</a>
  </nav>
  <section class="vr-glass rounded-3xl p-4 sm:p-5 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-sm font-bold text-[#052659] dark:text-white">Daftar Jadwal Libur & Izin ({{ $month }})</h2>
        <p class="text-xs text-slate-500">
          Kuota libur Anda periode <strong>{{ $periodStart }} s/d {{ $periodEnd }}</strong>:
          <strong class="text-[#052659] dark:text-sky-300">{{ $myQuotaUsed }}/4 hari</strong>.
          1 libur/minggu otomatis sah; jika &gt;1 libur di minggu yang sama butuh ACC Owner/Finance. Batal mandiri maks. 23:59 H-1.
        </p>
      </div>
      <form method="GET" action="{{ route('ops.leaves') }}" class="flex items-center gap-2">
        <input type="month" name="month" value="{{ $month }}" class="min-h-[38px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 text-xs">
        <button type="submit" class="min-h-[38px] px-3.5 rounded-xl bg-slate-900 dark:bg-slate-700 text-white text-xs font-semibold cursor-pointer">Tampilkan</button>
      </form>
    </div>

    <div tabindex="0" role="region" aria-label="Tabel jadwal libur dan izin" class="overflow-x-auto">
      <table class="w-full text-left text-xs border-collapse">
        <thead>
          <tr class="border-b border-slate-200 dark:border-slate-700 text-slate-500">
            <th class="py-2 pr-3 font-semibold">Tanggal</th>
            <th class="py-2 pr-3 font-semibold">Karyawan</th>
            <th class="py-2 pr-3 font-semibold">Jenis</th>
            <th class="py-2 pr-3 font-semibold">Status</th>
            <th class="py-2 pr-3 font-semibold">Catatan / SKD</th>
            <th class="py-2 text-right font-semibold">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
          @forelse ($leaves as $lv)
            <tr>
              <td class="py-2.5 pr-3 font-mono whitespace-nowrap">{{ $lv->leave_date }}</td>
              <td class="py-2.5 pr-3 font-semibold text-slate-900 dark:text-white whitespace-nowrap">
                {{ $lv->full_name }}
                @if ($lv->is_technician)
                  <span class="text-[10px] px-1.5 py-0.5 rounded bg-sky-100 dark:bg-sky-950 text-sky-800 dark:text-sky-200">Teknisi</span>
                @endif
              </td>
              <td class="py-2.5 pr-3 whitespace-nowrap">{{ str_replace('_', ' ', ucfirst($lv->type)) }}</td>
              <td class="py-2.5 pr-3 whitespace-nowrap">
                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $lv->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($lv->status === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                  {{ $lv->status === 'pending' ? 'Butuh ACC' : ($lv->status === 'approved' ? 'Sah' : 'Ditolak') }}
                </span>
              </td>
              <td class="py-2.5 pr-3 text-slate-600 dark:text-slate-300">
                {{ $lv->notes ?: '-' }}
                @if ($lv->skd_path)
                  <a href="{{ asset('storage/'.$lv->skd_path) }}" target="_blank" rel="noopener" class="ml-1 text-blue-700 underline font-semibold">Lihat SKD</a>
                @endif
              </td>
              <td class="py-2.5 text-right whitespace-nowrap">
                @if ($canManage && $lv->status === 'pending')
                  <form method="POST" action="{{ route('ops.leaves.status', $lv->id) }}" class="inline">
                    @csrf
                    <input type="hidden" name="status" value="approved">
                    <button type="submit" class="text-emerald-700 font-semibold hover:underline cursor-pointer mr-2">Setujui</button>
                  </form>
                  <form method="POST" action="{{ route('ops.leaves.status', $lv->id) }}" class="inline">
                    @csrf
                    <input type="hidden" name="status" value="rejected">
                    <button type="submit" class="text-rose-600 font-semibold hover:underline cursor-pointer mr-2">Tolak</button>
                  </form>
                @endif
                @if ($canManage || ((int) $lv->employee_id === (int) $myEmpId && $lv->leave_date > $todayDate))
                  <form method="POST" action="{{ route('ops.leaves.cancel', $lv->id) }}" class="inline" onsubmit="return confirm('Batalkan jadwal libur tanggal {{ $lv->leave_date }}?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-slate-500 hover:text-rose-600 font-semibold hover:underline cursor-pointer">Batal</button>
                  </form>
                @endif
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="6" class="py-6 text-center text-slate-500">Belum ada jadwal libur atau izin pada bulan ini.</td>
            </tr>
          @endforelse
        </tbody>
      </table>
    </div>
  </section>

  <dialog id="dlg-add-leave" class="vr-dialog">
    <div class="vr-glass rounded-3xl p-6 space-y-4">
      <div class="flex items-center justify-between">
        <h3 class="text-base font-bold text-[#052659] dark:text-white">Ajukan / Catat Libur atau Izin</h3>
        <button type="button" commandfor="dlg-add-leave" command="close" class="min-h-[36px] min-w-[36px] rounded-lg text-slate-500 cursor-pointer">✕</button>
      </div>
      <form method="POST" action="{{ route('ops.leaves.store') }}" enctype="multipart/form-data" class="space-y-3 text-xs">
        @csrf
        @if ($canManage)
          <div>
            <label class="block font-semibold mb-1">Karyawan</label>
            <select name="employee_id" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
              @foreach ($employees as $emp)
                <option value="{{ $emp->id }}" @selected((int) $emp->id === (int) $myEmpId)>{{ $emp->full_name }}</option>
              @endforeach
            </select>
          </div>
        @endif
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block font-semibold mb-1">Tanggal</label>
            <input type="date" name="leave_date" value="{{ now('Asia/Jakarta')->toDateString() }}" required class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div>
            <label class="block font-semibold mb-1">Jenis</label>
            <select name="type" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
              <option value="libur">Libur Rutin</option>
              <option value="tukar_libur">Tukar Libur</option>
              <option value="izin">Izin</option>
              <option value="sakit">Sakit (SKD)</option>
              <option value="cuti">Cuti</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block font-semibold mb-1">Lampiran SKD (opsional, JPG/PNG/PDF max 4MB)</label>
          <input type="file" name="skd_file" accept=".jpg,.jpeg,.png,.pdf" class="w-full text-xs">
        </div>
        <div>
          <label class="block font-semibold mb-1">Keterangan</label>
          <textarea name="notes" rows="2" class="w-full rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 p-3"></textarea>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" commandfor="dlg-add-leave" command="close" class="min-h-[40px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
          <button type="submit" class="min-h-[40px] px-5 rounded-xl bg-[#052659] text-white font-semibold cursor-pointer">Simpan</button>
        </div>
      </form>
    </div>
  </dialog>
@endsection
