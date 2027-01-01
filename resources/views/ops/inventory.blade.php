@extends('ops.layout')

@php
  use App\Usecase\Ops\CentralAuthUsecase;
  $isFinanceChecker = CentralAuthUsecase::can('finance.full_view');
@endphp

@section('title', $canManage ? 'Gudang & Barcode' : ($isFinanceChecker ? 'Gudang & Verifikasi Nota' : 'Tas Teknisi & Stok'))
@section('page_title', $canManage ? 'Gudang, Rak Office & Barcode' : ($isFinanceChecker ? 'Gudang & Verifikasi Nota' : 'Tas Teknisi Virtual'))

@section('header_actions')
  @if ($canManage)
    <button type="button" commandfor="dlg-stock-in" command="show-modal"
      class="min-h-[40px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white px-3 text-xs font-bold cursor-pointer">
      + Stok Masuk (Nota)
    </button>
    <button type="button" commandfor="dlg-serah-tas" command="show-modal"
      class="min-h-[40px] rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white px-3 text-xs font-bold cursor-pointer">
      Serah ke Tas
    </button>
    <button type="button" commandfor="dlg-add-item" command="show-modal"
      class="min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-3 text-xs font-semibold cursor-pointer">
      + Barang
    </button>
  @else
    @if (! $isFinanceChecker)
      <button type="button" commandfor="dlg-req-harian" command="show-modal"
        class="min-h-[40px] rounded-xl bg-[#052659] text-white px-3 text-xs font-bold cursor-pointer">
        Request Harian
      </button>
      <button type="button" commandfor="dlg-req-beli" command="show-modal"
        class="min-h-[40px] rounded-xl border border-amber-300 bg-amber-50 text-amber-900 px-3 text-xs font-bold cursor-pointer">
        Request Beli
      </button>
    @endif
  @endif
@endsection

@section('content')
  {{-- Tab Bar Adaptif sesuai Role --}}
  <nav aria-label="Tab gudang" class="flex items-center gap-1.5 overflow-x-auto pb-1">
    @if ($canManage || $isFinanceChecker)
      <a href="{{ route('ops.inventory', ['tab' => 'gudang']) }}"
         class="min-h-[40px] inline-flex items-center px-3.5 rounded-xl text-xs font-bold whitespace-nowrap {{ $tab === 'gudang' ? 'bg-[#052659] text-white' : 'vr-glass text-slate-700 dark:text-slate-200' }}">
        Gudang & Rak
      </a>
    @endif

    <a href="{{ route('ops.inventory', ['tab' => 'tas']) }}"
       class="min-h-[40px] inline-flex items-center px-3.5 rounded-xl text-xs font-bold whitespace-nowrap {{ $tab === 'tas' ? 'bg-[#052659] text-white' : 'vr-glass text-slate-700 dark:text-slate-200' }}">
      Tas Teknisi ({{ count($tasItems) }})
    </a>

    @if (! $canManage && ! $isFinanceChecker)
      <a href="{{ route('ops.inventory', ['tab' => 'kantor']) }}"
         class="min-h-[40px] inline-flex items-center px-3.5 rounded-xl text-xs font-bold whitespace-nowrap {{ $tab === 'kantor' ? 'bg-[#052659] text-white' : 'vr-glass text-slate-700 dark:text-slate-200' }}">
        Stok Kantor (Lihat)
      </a>
    @endif

    @if ($canManage || $isFinanceChecker)
      <a href="{{ route('ops.inventory', ['tab' => 'permintaan']) }}"
         class="min-h-[40px] inline-flex items-center gap-1.5 px-3.5 rounded-xl text-xs font-bold whitespace-nowrap {{ $tab === 'permintaan' ? 'bg-[#052659] text-white' : 'vr-glass text-slate-700 dark:text-slate-200' }}">
        <span>Permintaan Tim</span>
        @if ($pendingRequestsCount > 0)
          <span class="px-1.5 py-0.5 rounded-full bg-rose-600 text-white text-[10px]">{{ $pendingRequestsCount }}</span>
        @endif
      </a>

      <a href="{{ route('ops.inventory', ['tab' => 'barcode']) }}"
         class="min-h-[40px] inline-flex items-center px-3.5 rounded-xl text-xs font-bold whitespace-nowrap {{ $tab === 'barcode' ? 'bg-[#052659] text-white' : 'vr-glass text-slate-700 dark:text-slate-200' }}">
        Barcode Modem ({{ count($serials) }})
      </a>

      <a href="{{ route('ops.inventory', ['tab' => 'verifikasi']) }}"
         class="min-h-[40px] inline-flex items-center gap-1.5 px-3.5 rounded-xl text-xs font-bold whitespace-nowrap {{ $tab === 'verifikasi' ? 'bg-[#052659] text-white' : 'vr-glass text-slate-700 dark:text-slate-200' }}">
        <span>{{ $isFinanceChecker ? 'Verifikasi Nota' : 'Status Nota' }}</span>
        @if ($pendingFinanceCount > 0)
          <span class="px-1.5 py-0.5 rounded-full bg-amber-500 text-white text-[10px]">{{ $pendingFinanceCount }}</span>
        @endif
      </a>
    @endif
  </nav>

  {{-- TAB 1: TAS TEKNISI VIRTUAL (Slice stokgudang) --}}
  @if ($tab === 'tas')
    <section class="space-y-4">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        @forelse ($tasItems as $item)
          <article class="vr-glass rounded-3xl p-4 space-y-3">
            <div class="flex items-start justify-between gap-2">
              <div>
                <div class="text-sm font-extrabold text-[#052659] dark:text-white">{{ $item->name }}</div>
                <div class="text-[11px] font-mono text-slate-500">{{ $item->code }} · {{ strtoupper($item->category) }}</div>
              </div>
              <span class="px-2.5 py-1 rounded-xl bg-amber-100 dark:bg-amber-950/60 text-amber-900 dark:text-amber-200 text-xs font-extrabold">
                {{ rtrim(rtrim(number_format($item->tas_total, 2, '.', ''), '0'), '.') }} {{ $item->unit }}
              </span>
            </div>

            <div class="flex flex-wrap gap-1.5 text-[11px]">
              @if ((float) $item->tas_qty_baru > 0)
                <span class="px-2 py-0.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 font-semibold">Baru: {{ (float) $item->tas_qty_baru }}</span>
              @endif
              @if ((float) $item->tas_qty_bekas > 0)
                <span class="px-2 py-0.5 rounded-lg bg-blue-50 dark:bg-slate-800 text-blue-800 dark:text-sky-200 font-semibold">Bekas: {{ (float) $item->tas_qty_bekas }}</span>
              @endif
            </div>

            <div class="grid grid-cols-2 gap-2 pt-2 border-t border-slate-200/70 dark:border-slate-700/70">
              <button type="button" commandfor="dlg-pakai-{{ $item->id }}" command="show-modal"
                class="min-h-[42px] rounded-xl bg-[#052659] text-white text-xs font-bold cursor-pointer">
                Pakai
              </button>
              @if ($item->category !== 'modem')
                <button type="button" commandfor="dlg-kembali-{{ $item->id }}" command="show-modal"
                  class="min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs font-bold cursor-pointer">
                  Kembalikan
                </button>
              @endif
            </div>

            {{-- Dialog Pakai --}}
            <dialog id="dlg-pakai-{{ $item->id }}" class="vr-dialog">
              <div class="vr-glass rounded-3xl p-5 space-y-3">
                <div class="flex items-center justify-between">
                  <h3 class="text-sm font-bold text-[#052659] dark:text-white">Catat Pemakaian: {{ $item->name }}</h3>
                  <button type="button" commandfor="dlg-pakai-{{ $item->id }}" command="close" class="min-h-[34px] min-w-[34px] rounded-lg cursor-pointer">✕</button>
                </div>
                <form method="POST" action="{{ route('ops.inventory.requests.store') }}" class="space-y-3 text-xs">
                  @csrf
                  <input type="hidden" name="request_type" value="pakai">
                  <input type="hidden" name="item_id" value="{{ $item->id }}">
                  <div class="grid grid-cols-2 gap-2">
                    <div>
                      <label class="block font-semibold mb-1">Jumlah ({{ $item->unit }})</label>
                      <input name="qty" type="number" step="any" min="0.01" value="1" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                    </div>
                    <div>
                      <label class="block font-semibold mb-1">Kondisi</label>
                      <select name="condition" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                        <option value="baru">Baru</option>
                        <option value="bekas">Bekas</option>
                      </select>
                    </div>
                  </div>
                  <div>
                    <label class="block font-semibold mb-1">Pelanggan / Keterangan</label>
                    <input name="notes" type="text" required placeholder="Dipakai untuk pelanggan..." class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                  </div>
                  <div class="flex justify-end gap-2">
                    <button type="button" commandfor="dlg-pakai-{{ $item->id }}" command="close" class="min-h-[42px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="min-h-[42px] px-5 rounded-xl bg-[#052659] text-white font-bold cursor-pointer">Simpan</button>
                  </div>
                </form>
              </div>
            </dialog>

            @if ($item->category !== 'modem')
              <dialog id="dlg-kembali-{{ $item->id }}" class="vr-dialog">
                <div class="vr-glass rounded-3xl p-5 space-y-3">
                  <div class="flex items-center justify-between">
                    <h3 class="text-sm font-bold text-[#052659] dark:text-white">Kembalikan ke Kantor: {{ $item->name }}</h3>
                    <button type="button" commandfor="dlg-kembali-{{ $item->id }}" command="close" class="min-h-[34px] min-w-[34px] rounded-lg cursor-pointer">✕</button>
                  </div>
                  <form method="POST" action="{{ route('ops.inventory.requests.store') }}" class="space-y-3 text-xs">
                    @csrf
                    <input type="hidden" name="request_type" value="kembali">
                    <input type="hidden" name="item_id" value="{{ $item->id }}">
                    <div class="grid grid-cols-2 gap-2">
                      <div>
                        <label class="block font-semibold mb-1">Jumlah ({{ $item->unit }})</label>
                        <input name="qty" type="number" step="any" min="0.01" value="1" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                      </div>
                      <div>
                        <label class="block font-semibold mb-1">Kondisi</label>
                        <select name="condition" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                          <option value="baru">Baru</option>
                          <option value="bekas">Bekas</option>
                        </select>
                      </div>
                    </div>
                    <input name="notes" type="text" placeholder="Catatan pengembalian..." class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                    <div class="flex justify-end gap-2">
                      <button type="button" commandfor="dlg-kembali-{{ $item->id }}" command="close" class="min-h-[42px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
                      <button type="submit" class="min-h-[42px] px-5 rounded-xl bg-[#052659] text-white font-bold cursor-pointer">Kembalikan</button>
                    </div>
                  </form>
                </div>
              </dialog>
            @endif
          </article>
        @empty
          <div class="md:col-span-2 vr-glass rounded-3xl p-6 text-center text-xs text-slate-500">
            Tas Teknisi Virtual masih kosong. Gunakan <strong>Request Harian</strong> untuk meminta barang dari kantor.
          </div>
        @endforelse
      </div>

      {{-- Daftar Permintaan Saya --}}
      <div class="vr-glass rounded-3xl p-4 space-y-2.5">
        <h2 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Permintaan Saya</h2>
        <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
          @forelse ($requests as $req)
            <div class="py-2 flex items-center justify-between gap-2">
              <div>
                <div class="font-bold text-slate-900 dark:text-white">{{ $req->item_name ?: $req->custom_item_name }} ({{ (float) $req->qty }})</div>
                <div class="text-[11px] text-slate-500">{{ strtoupper($req->request_type) }} · {{ $req->notes ?: '-' }}</div>
              </div>
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $req->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($req->status === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                {{ ucfirst($req->status) }}
              </span>
            </div>
          @empty
            <p class="text-slate-500 py-2">Belum ada riwayat permintaan.</p>
          @endforelse
        </div>
      </div>
    </section>

  {{-- TAB 2: STOK KANTOR READ-ONLY UNTUK TEKNISI (TANPA SUPPLIER & TANPA RUPIAH!) --}}
  @elseif ($tab === 'kantor')
    <section class="vr-glass rounded-3xl p-4 space-y-3">
      <div>
        <h2 class="text-sm font-bold text-[#052659] dark:text-white">Stok Kantor (Hanya Lihat)</h2>
        <p class="text-xs text-slate-500">Menampilkan ketersediaan barang di Rak Office.</p>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
        @foreach ($items as $item)
          <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-3.5 flex items-center justify-between gap-3 text-xs">
            <div>
              <div class="font-bold text-slate-900 dark:text-white">{{ $item->name }}</div>
              <div class="text-[11px] text-slate-500">{{ $item->rack_name ?: 'Belum ada rak' }}</div>
            </div>
            <div class="text-right shrink-0">
              <div class="font-extrabold text-[#052659] dark:text-sky-200">{{ rtrim(rtrim(number_format($item->office_total, 2, '.', ''), '0'), '.') }} {{ $item->unit }}</div>
              <div class="text-[10px] text-slate-500">Baru {{ (float) $item->office_qty_baru }} · Bekas {{ (float) $item->office_qty_bekas }}</div>
            </div>
          </div>
        @endforeach
      </div>
    </section>

  {{-- TAB 3: GUDANG & RAK OFFICE (ADMIN / FINANCE / OWNER — DENGAN SUPPLIER & HARGA RP) --}}
  @elseif ($tab === 'gudang')
    <section class="space-y-4">
      <div class="vr-glass rounded-2xl p-3.5 flex flex-wrap items-center justify-between gap-2">
        <form method="GET" action="{{ route('ops.inventory') }}" class="flex flex-wrap items-center gap-2 flex-1">
          <input type="hidden" name="tab" value="gudang">
          <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama barang, kode, rak, atau supplier..."
            class="flex-1 min-w-[180px] min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 text-xs">
          <select name="rack_id" class="min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 text-xs">
            <option value="">Semua Rak</option>
            @foreach ($racks as $r)
              <option value="{{ $r->id }}" @selected((int) $rackId === (int) $r->id)>{{ $r->name }}</option>
            @endforeach
          </select>
          <button type="submit" class="min-h-[40px] px-4 rounded-xl bg-slate-900 text-white text-xs font-semibold cursor-pointer">Cari</button>
        </form>
        @if ($canManage)
          <button type="button" commandfor="dlg-add-rack" command="show-modal" class="min-h-[40px] px-3 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-semibold cursor-pointer">
            + Rak Office
          </button>
        @endif
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
        @foreach ($items as $item)
          <article class="vr-glass rounded-3xl p-4 space-y-2.5 text-xs">
            <div class="flex items-start justify-between gap-2">
              <div>
                <div class="font-extrabold text-sm text-[#052659] dark:text-white flex items-center gap-1.5">
                  <span>{{ $item->name }}</span>
                  @if ($item->is_serialized)
                    <span class="text-[10px] px-1.5 py-0.5 rounded bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200">Barcode</span>
                  @endif
                </div>
                <div class="text-[11px] text-slate-500">
                  <code class="font-mono">{{ $item->code }}</code> · {{ $item->rack_name ?: 'Tanpa rak' }}
                </div>
              </div>
              <div class="text-right shrink-0">
                <div class="font-extrabold text-[#052659] dark:text-sky-200">Kantor: {{ rtrim(rtrim(number_format($item->office_total, 2, '.', ''), '0'), '.') }} {{ $item->unit }}</div>
                <div class="text-[11px] text-amber-700 dark:text-amber-300 font-semibold">Tas: {{ rtrim(rtrim(number_format($item->tas_total, 2, '.', ''), '0'), '.') }} {{ $item->unit }}</div>
              </div>
            </div>

            <div class="flex flex-wrap gap-1.5 text-[11px]">
              <span class="px-2 py-0.5 rounded bg-emerald-50 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300">Kantor Baru: {{ (float) $item->office_qty_baru }}</span>
              <span class="px-2 py-0.5 rounded bg-blue-50 dark:bg-slate-800 text-blue-800 dark:text-sky-200">Kantor Bekas: {{ (float) $item->office_qty_bekas }}</span>
              @if ((float) $item->office_qty_rusak > 0)
                <span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700">Rusak: {{ (float) $item->office_qty_rusak }}</span>
              @endif
            </div>

            @if ($canSeeFinancials)
              <div class="pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11px] text-slate-600 dark:text-slate-300">
                <span>Supplier: <strong>{{ $item->supplier ?: '-' }}</strong></span>
                <span>Harga: <strong>{{ $item->unit_price ? 'Rp '.number_format($item->unit_price, 0, ',', '.') : '-' }}</strong></span>
              </div>
            @endif
          </article>
        @endforeach
      </div>
    </section>

  {{-- TAB 4: PERMINTAAN TIM (ACC ADMIN GUDANG) --}}
  @elseif ($tab === 'permintaan')
    <section class="vr-glass rounded-3xl p-4 sm:p-5 space-y-3">
      <h2 class="text-sm font-bold text-[#052659] dark:text-white">Permintaan Barang dari Tim</h2>
      <div class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
        @forelse ($requests as $req)
          <div class="py-3 flex flex-wrap items-center justify-between gap-3">
            <div>
              <div class="font-bold text-slate-900 dark:text-white">
                [{{ strtoupper($req->request_type) }}] {{ $req->item_name ?: $req->custom_item_name }} · {{ (float) $req->qty }} {{ $req->item_unit ?? '' }}
              </div>
              <div class="text-[11px] text-slate-500">Pemohon: <strong>{{ $req->requested_by_name }}</strong> · {{ $req->notes ?: '-' }}</div>
            </div>
            <div class="flex items-center gap-2">
              <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $req->status === 'approved' ? 'bg-emerald-100 text-emerald-800' : ($req->status === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                {{ ucfirst($req->status) }}
              </span>
              @if ($canManage && $req->status === 'pending')
                <form method="POST" action="{{ route('ops.inventory.requests.process', $req->id) }}" class="inline">
                  @csrf
                  <input type="hidden" name="decision" value="approved">
                  <button type="submit" class="min-h-[36px] px-3 rounded-xl bg-emerald-700 text-white font-bold cursor-pointer">Setujui</button>
                </form>
                <form method="POST" action="{{ route('ops.inventory.requests.process', $req->id) }}" class="inline">
                  @csrf
                  <input type="hidden" name="decision" value="rejected">
                  <button type="submit" class="min-h-[36px] px-3 rounded-xl bg-rose-600 text-white font-bold cursor-pointer">Tolak</button>
                </form>
              @endif
            </div>
          </div>
        @empty
          <p class="py-6 text-center text-slate-500">Belum ada permintaan tim.</p>
        @endforelse
      </div>
    </section>

  {{-- TAB 5: BARCODE NOMOR SERI MODEM (TUGAS ADMIN) --}}
  @elseif ($tab === 'barcode')
    <section class="space-y-4">
      @if ($canManage)
        <div class="vr-glass rounded-3xl p-4 sm:p-5 space-y-3">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 class="text-sm font-bold text-[#052659] dark:text-white">Scan Barcode Nomor Seri (Admin Gudang)</h2>
              <p class="text-xs text-slate-500">Arahkan scanner barcode atau ketik kode seri untuk memindahkan lokasi unit (Kantor, Tas, Pelanggan, RMA).</p>
            </div>
            <a href="{{ route('ops.inventory.barcode.print') }}" target="_blank" rel="noopener"
               class="min-h-[38px] inline-flex items-center px-3.5 rounded-xl bg-slate-900 text-white text-xs font-bold">
              Cetak Label Barcode
            </a>
          </div>
          <form method="POST" action="{{ route('ops.inventory.barcode.scan') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 text-xs">
            @csrf
            <input name="serial_code" type="text" required autofocus placeholder="Scan / ketik kode RN-MDMONT-..."
              class="sm:col-span-4 min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 font-mono font-bold">
            <select name="target_location" class="sm:col-span-2 min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5">
              <option value="tas">Ke Tas Teknisi</option>
              <option value="pelanggan">Terpasang Pelanggan</option>
              <option value="office">Kembali ke Kantor</option>
              <option value="rma">RMA / Rusak</option>
            </select>
            <select name="condition" class="sm:col-span-2 min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-2.5">
              <option value="baru">Baru</option>
              <option value="bekas">Bekas</option>
              <option value="rusak">Rusak</option>
            </select>
            <input name="customer_name" type="text" placeholder="Nama pelanggan (opsional)"
              class="sm:col-span-2 min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            <button type="submit" class="sm:col-span-2 min-h-[42px] rounded-xl bg-[#052659] text-white font-bold cursor-pointer">Proses Scan</button>
          </form>
        </div>
      @endif

      <div class="vr-glass rounded-3xl p-4 sm:p-5 space-y-2.5">
        <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-500">Daftar Unit Ber-Barcode ({{ count($serials) }})</h3>
        <div tabindex="0" role="region" aria-label="Daftar unit barcode" class="overflow-x-auto">
          <table class="w-full text-left text-xs border-collapse">
            <thead>
              <tr class="border-b border-slate-200 dark:border-slate-700 text-slate-500">
                <th class="py-2 pr-3 font-semibold">Kode Barcode</th>
                <th class="py-2 pr-3 font-semibold">Barang</th>
                <th class="py-2 pr-3 font-semibold">Lokasi</th>
                <th class="py-2 pr-3 font-semibold">Kondisi</th>
                <th class="py-2 font-semibold">Pelanggan</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              @forelse ($serials as $s)
                <tr>
                  <td class="py-2 pr-3 font-mono font-bold text-[#052659] dark:text-sky-200 whitespace-nowrap">{{ $s->serial_code }}</td>
                  <td class="py-2 pr-3 whitespace-nowrap">{{ $s->item_name }}</td>
                  <td class="py-2 pr-3 uppercase font-semibold">{{ $s->location }}</td>
                  <td class="py-2 pr-3 uppercase">{{ $s->condition }}</td>
                  <td class="py-2 text-slate-600 dark:text-slate-300">{{ $s->customer_name ?: '-' }}</td>
                </tr>
              @empty
                <tr><td colspan="5" class="py-6 text-center text-slate-500">Belum ada unit barcode. Barcode otomatis dibuat saat Admin mencatat Stok Masuk untuk barang bertanda Barcode.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </section>

  {{-- TAB 6: VERIFIKASI NOTA BELANJA GUDANG (MAKER-CHECKER FINANCE) --}}
  @elseif ($tab === 'verifikasi')
    <section class="vr-glass rounded-3xl p-4 sm:p-5 space-y-3">
      <div>
        <h2 class="text-sm font-bold text-[#052659] dark:text-white">Verifikasi Nota Barang Masuk (Maker-Checker Finance)</h2>
        <p class="text-xs text-slate-500">Admin Gudang mengunggah foto nota (Maker); Finance (Triyas) / Owner memverifikasi sebelum dicatat final di Budgeting (`2021`).</p>
      </div>
      <div class="space-y-3">
        @forelse ($pendingInvoices as $inv)
          <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-4 space-y-2.5 text-xs">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div>
                <div class="font-bold text-slate-900 dark:text-white">{{ $inv->item_name }} (+{{ (float) $inv->qty }} {{ $inv->item_unit }})</div>
                <div class="text-[11px] text-slate-500">
                  Supplier: <strong>{{ $inv->supplier ?: '-' }}</strong> · Estimasi Nota: <strong>{{ $inv->total_nominal ? 'Rp '.number_format($inv->total_nominal, 0, ',', '.') : '-' }}</strong> · Input oleh {{ $inv->actor_name }}
                </div>
              </div>
              <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $inv->finance_status === 'verified' ? 'bg-emerald-100 text-emerald-800' : ($inv->finance_status === 'rejected' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                {{ $inv->finance_status === 'pending_finance' ? 'Menunggu Finance' : ($inv->finance_status === 'verified' ? 'Terverifikasi' : 'Ditolak / Revisi') }}
              </span>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
              @if ($inv->invoice_photo_path)
                <a href="{{ route('ops.media', ['type' => 'invoice', 'id' => $inv->id]) }}" target="_blank" rel="noopener"
                   class="text-blue-700 dark:text-sky-300 font-bold underline">
                  Buka Foto Nota / Struk
                </a>
              @else
                <span class="text-slate-400">Tanpa foto nota</span>
              @endif

              @if ($isFinanceChecker && $inv->finance_status !== 'verified')
                <form method="POST" action="{{ route('ops.inventory.invoices.verify', $inv->id) }}" class="flex flex-wrap items-center gap-2">
                  @csrf
                  <input name="finance_notes" type="text" placeholder="Catatan verifikasi finance..." class="min-h-[36px] rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 px-2.5 text-xs">
                  <button type="submit" name="decision" value="verified" class="min-h-[36px] px-3 rounded-lg bg-emerald-700 text-white font-bold cursor-pointer">Verifikasi</button>
                  <button type="submit" name="decision" value="rejected" class="min-h-[36px] px-3 rounded-lg bg-rose-600 text-white font-bold cursor-pointer">Tolak</button>
                </form>
              @elseif ($inv->finance_notes)
                <span class="text-[11px] text-slate-600 dark:text-slate-300">Catatan Finance: {{ $inv->finance_notes }}</span>
              @endif
            </div>
          </div>
        @empty
          <p class="py-6 text-center text-slate-500">Belum ada nota pembelian barang masuk.</p>
        @endforelse
      </div>
    </section>
  @endif

  {{-- DIALOGS --}}
  @if ($canManage)
    <dialog id="dlg-stock-in" class="vr-dialog">
      <div class="vr-glass rounded-3xl p-5 space-y-3.5">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-[#052659] dark:text-white">Catat Barang Masuk (Wajib Foto Nota)</h3>
          <button type="button" commandfor="dlg-stock-in" command="close" class="min-h-[36px] min-w-[36px] rounded-lg cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('ops.inventory.stock_in') }}" enctype="multipart/form-data" class="space-y-3 text-xs">
          @csrf
          <div>
            <label class="block font-semibold mb-1">Barang</label>
            <select name="item_id" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
              @foreach ($items as $it)
                <option value="{{ $it->id }}">{{ $it->name }} ({{ $it->unit }}){{ $it->is_serialized ? ' [Auto Barcode]' : '' }}</option>
              @endforeach
            </select>
          </div>
          <div class="grid grid-cols-2 gap-2.5">
            <div>
              <label class="block font-semibold mb-1">Jumlah Masuk</label>
              <input name="qty" type="number" step="any" min="0.01" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
            <div>
              <label class="block font-semibold mb-1">Kondisi</label>
              <select name="condition" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="baru">Baru</option>
                <option value="bekas">Bekas</option>
              </select>
            </div>
            <div>
              <label class="block font-semibold mb-1">Supplier</label>
              <input name="supplier" type="text" placeholder="Nama toko / supplier" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
            <div>
              <label class="block font-semibold mb-1">Nominal Nota (Rp, estimasi)</label>
              <input name="total_nominal" type="number" min="0" placeholder="500000" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
          </div>
          <div>
            <label class="block font-semibold mb-1">Foto Nota / Struk (Wajib untuk Verifikasi Finance)</label>
            <input name="invoice_photo" type="file" required accept="image/*,.pdf" data-compress-photo class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 py-2">
          </div>
          <input name="notes" type="text" placeholder="Catatan tambahan..." class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          <div class="flex justify-end gap-2">
            <button type="button" commandfor="dlg-stock-in" command="close" class="min-h-[42px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
            <button type="submit" class="min-h-[42px] px-5 rounded-xl bg-emerald-700 text-white font-bold cursor-pointer">Simpan Stok Masuk</button>
          </div>
        </form>
      </div>
    </dialog>

    <dialog id="dlg-serah-tas" class="vr-dialog">
      <div class="vr-glass rounded-3xl p-5 space-y-3.5">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-[#052659] dark:text-white">Serah Terima Kantor ke Tas Teknisi</h3>
          <button type="button" commandfor="dlg-serah-tas" command="close" class="min-h-[36px] min-w-[36px] rounded-lg cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('ops.inventory.serah_tas') }}" class="space-y-3 text-xs">
          @csrf
          <div>
            <label class="block font-semibold mb-1">Barang</label>
            <select name="item_id" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
              @foreach ($items as $it)
                <option value="{{ $it->id }}">{{ $it->name }} (Kantor: {{ (float) $it->office_total }} {{ $it->unit }})</option>
              @endforeach
            </select>
          </div>
          <div class="grid grid-cols-2 gap-2.5">
            <div>
              <label class="block font-semibold mb-1">Jumlah</label>
              <input name="qty" type="number" step="any" min="0.01" value="1" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
            <div>
              <label class="block font-semibold mb-1">Kondisi</label>
              <select name="condition" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="baru">Baru</option>
                <option value="bekas">Bekas</option>
              </select>
            </div>
          </div>
          <input name="notes" type="text" placeholder="Diserahkan ke teknisi..." class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          <div class="flex justify-end gap-2">
            <button type="button" commandfor="dlg-serah-tas" command="close" class="min-h-[42px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
            <button type="submit" class="min-h-[42px] px-5 rounded-xl bg-[#052659] text-white font-bold cursor-pointer">Serahkan ke Tas</button>
          </div>
        </form>
      </div>
    </dialog>

    <dialog id="dlg-add-item" class="vr-dialog">
      <div class="vr-glass rounded-3xl p-5 space-y-3.5">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-[#052659] dark:text-white">Tambah Master Barang</h3>
          <button type="button" commandfor="dlg-add-item" command="close" class="min-h-[36px] min-w-[36px] rounded-lg cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('ops.inventory.items.store') }}" class="space-y-3 text-xs">
          @csrf
          <div class="grid grid-cols-2 gap-2.5">
            <div>
              <label class="block font-semibold mb-1">Kode</label>
              <input name="code" type="text" required placeholder="RTR-TPLINK" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 font-mono">
            </div>
            <div>
              <label class="block font-semibold mb-1">Kategori</label>
              <select name="category" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="modem">Modem / ONT</option>
                <option value="kabel">Kabel</option>
                <option value="aksesoris">Aksesoris</option>
                <option value="perangkat">Perangkat</option>
                <option value="lainnya">Lainnya</option>
              </select>
            </div>
          </div>
          <div>
            <label class="block font-semibold mb-1">Nama Barang</label>
            <input name="name" type="text" required placeholder="Router TP-Link WR840N" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          </div>
          <div class="grid grid-cols-2 gap-2.5">
            <div>
              <label class="block font-semibold mb-1">Satuan</label>
              <select name="unit" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="pcs">pcs</option>
                <option value="unit">unit</option>
                <option value="%">% (Roll Kabel)</option>
                <option value="meter">meter</option>
              </select>
            </div>
            <div>
              <label class="block font-semibold mb-1">Rak Office</label>
              <select name="rack_id" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
                <option value="">Pilih rak...</option>
                @foreach ($racks as $r)
                  <option value="{{ $r->id }}">{{ $r->name }}</option>
                @endforeach
              </select>
            </div>
            <div>
              <label class="block font-semibold mb-1">Supplier</label>
              <input name="supplier" type="text" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
            <div>
              <label class="block font-semibold mb-1">Harga Satuan (Rp)</label>
              <input name="unit_price" type="number" min="0" class="w-full min-h-[40px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            </div>
          </div>
          <label class="inline-flex items-center gap-2 font-semibold cursor-pointer">
            <input type="checkbox" name="is_serialized" value="1" class="rounded border-slate-300">
            Aktifkan Tracking Barcode Nomor Seri untuk barang ini
          </label>
          <div class="flex justify-end gap-2">
            <button type="button" commandfor="dlg-add-item" command="close" class="min-h-[40px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
            <button type="submit" class="min-h-[40px] px-5 rounded-xl bg-[#052659] text-white font-bold cursor-pointer">Simpan Barang</button>
          </div>
        </form>
      </div>
    </dialog>

    <dialog id="dlg-add-rack" class="vr-dialog">
      <div class="vr-glass rounded-3xl p-5 space-y-3">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-[#052659] dark:text-white">Tambah Rak Office</h3>
          <button type="button" commandfor="dlg-add-rack" command="close" class="min-h-[36px] min-w-[36px] rounded-lg cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('ops.inventory.racks.store') }}" class="space-y-3 text-xs">
          @csrf
          <input name="name" type="text" required placeholder="Contoh: Rak D - Peralatan" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          <input name="description" type="text" placeholder="Keterangan lokasi rak..." class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          <div class="flex justify-end gap-2">
            <button type="button" commandfor="dlg-add-rack" command="close" class="min-h-[40px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
            <button type="submit" class="min-h-[40px] px-5 rounded-xl bg-[#052659] text-white font-bold cursor-pointer">Simpan</button>
          </div>
        </form>
      </div>
    </dialog>
  @else
    <dialog id="dlg-req-harian" class="vr-dialog">
      <div class="vr-glass rounded-3xl p-5 space-y-3">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-[#052659] dark:text-white">Request Harian (Dari Rak Office)</h3>
          <button type="button" commandfor="dlg-req-harian" command="close" class="min-h-[36px] min-w-[36px] rounded-lg cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('ops.inventory.requests.store') }}" class="space-y-3 text-xs">
          @csrf
          <input type="hidden" name="request_type" value="harian">
          <select name="item_id" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
            @foreach ($items as $it)
              <option value="{{ $it->id }}">{{ $it->name }} (Stok kantor: {{ (float) $it->office_total }} {{ $it->unit }})</option>
            @endforeach
          </select>
          <input name="qty" type="number" step="any" min="0.01" value="1" required placeholder="Jumlah" class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          <input name="notes" type="text" placeholder="Keperluan lapangan..." class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          <div class="flex justify-end gap-2">
            <button type="button" commandfor="dlg-req-harian" command="close" class="min-h-[42px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
            <button type="submit" class="min-h-[42px] px-5 rounded-xl bg-[#052659] text-white font-bold cursor-pointer">Kirim Request</button>
          </div>
        </form>
      </div>
    </dialog>

    <dialog id="dlg-req-beli" class="vr-dialog">
      <div class="vr-glass rounded-3xl p-5 space-y-3">
        <div class="flex items-center justify-between">
          <h3 class="text-base font-bold text-[#052659] dark:text-white">Request Beli Barang</h3>
          <button type="button" commandfor="dlg-req-beli" command="close" class="min-h-[36px] min-w-[36px] rounded-lg cursor-pointer">✕</button>
        </div>
        <form method="POST" action="{{ route('ops.inventory.requests.store') }}" class="space-y-3 text-xs">
          @csrf
          <input type="hidden" name="request_type" value="beli">
          <input name="custom_item_name" type="text" required placeholder="Nama barang yang perlu dibeli..." class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          <input name="qty" type="number" step="any" min="1" value="1" required class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          <input name="notes" type="text" placeholder="Alasan / urgensi..." class="w-full min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3">
          <div class="flex justify-end gap-2">
            <button type="button" commandfor="dlg-req-beli" command="close" class="min-h-[42px] px-4 rounded-xl border border-slate-300 font-semibold cursor-pointer">Batal</button>
            <button type="submit" class="min-h-[42px] px-5 rounded-xl bg-amber-600 text-white font-bold cursor-pointer">Kirim Request Beli</button>
          </div>
        </form>
      </div>
    </dialog>
  @endif
@endsection
