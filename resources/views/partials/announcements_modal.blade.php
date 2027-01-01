{{-- Modal Daftar Pengumuman Ringkas (klik item -> buka detail lengkap & tandai sudah dibaca) --}}
<dialog id="dlg-announcements" class="vr-dialog vr-dialog-center" closedby="any">
  <div class="vr-glass rounded-3xl p-5 space-y-3">
    <div class="flex items-center justify-between gap-2">
      <div>
        <h3 class="text-base font-extrabold text-[#052659] dark:text-white">Pemberitahuan &amp; Pengumuman</h3>
        <p class="text-[11px] text-slate-500">Ketuk pengumuman untuk membaca isi lengkap.</p>
      </div>
      <button type="button" commandfor="dlg-announcements" command="close" aria-label="Tutup pengumuman"
        class="min-h-[40px] min-w-[40px] rounded-xl text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 focus:outline-none cursor-pointer">✕</button>
    </div>
    <div class="space-y-2 max-h-[60dvh] overflow-y-auto text-xs">
      @forelse ($announcements ?? [] as $ann)
        <button type="button"
          data-ann-item
          data-ann-id="{{ $ann->id }}"
          data-ann-title="{{ $ann->title }}"
          data-ann-body="{{ $ann->body }}"
          data-ann-read="{{ ! empty($ann->is_read) ? '1' : '0' }}"
          class="w-full text-left rounded-2xl border {{ empty($ann->is_read) ? 'border-blue-300 dark:border-blue-800 bg-blue-50/50 dark:bg-blue-950/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900' }} p-3.5 space-y-1 hover:border-[#052659] dark:hover:border-sky-400 transition cursor-pointer">
          <div class="flex items-center justify-between gap-2">
            <span class="font-extrabold text-[#052659] dark:text-sky-200 truncate">{{ $ann->title }}</span>
            <span data-ann-dot class="{{ empty($ann->is_read) ? 'inline-flex' : 'hidden' }} shrink-0 items-center gap-1 px-2 py-0.5 rounded-full bg-blue-600 text-white text-[10px] font-bold">Baru</span>
          </div>
          <p class="text-slate-600 dark:text-slate-300 line-clamp-2 leading-relaxed">{{ $ann->snippet ?? $ann->body }}</p>
        </button>
      @empty
        <p class="text-center text-slate-500 py-6">Tidak ada pengumuman aktif saat ini.</p>
      @endforelse
    </div>
  </div>
</dialog>

{{-- Modal Isi Lengkap Pengumuman (muncul setelah user mengklik salah satu pengumuman) --}}
<dialog id="dlg-announcement-detail" class="vr-dialog vr-dialog-center" closedby="any">
  <div class="vr-glass rounded-3xl p-5 sm:p-6 space-y-4">
    <div class="flex items-start justify-between gap-3">
      <h3 id="vr-ann-detail-title" class="text-base font-extrabold text-[#052659] dark:text-white leading-snug">Pengumuman</h3>
      <button type="button" commandfor="dlg-announcement-detail" command="close" aria-label="Tutup detail pengumuman"
        class="min-h-[40px] min-w-[40px] rounded-xl text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 focus:outline-none cursor-pointer shrink-0">✕</button>
    </div>
    <div id="vr-ann-detail-body" class="max-h-[65dvh] overflow-y-auto text-xs sm:text-sm text-slate-700 dark:text-slate-200 whitespace-pre-line leading-relaxed"></div>
    <div class="flex justify-end pt-1">
      <button type="button" commandfor="dlg-announcement-detail" command="close"
        class="min-h-[42px] px-5 rounded-xl bg-[#052659] text-white text-xs font-bold cursor-pointer">Tutup</button>
    </div>
  </div>
</dialog>
