@extends('ops.layout')

@section('title', 'Pantau Lokasi Tim')
@section('page_title', 'Pantau Lokasi Tim')

@section('header_actions')
  <div class="flex items-center gap-2 text-xs">
    <span id="vr-loc-updated" class="px-2.5 py-1 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold tabular-nums">
      Update {{ $dashboard['server_time'] }}
    </span>
    <button type="button" id="vr-loc-refresh-btn"
      class="min-h-[38px] px-3 rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white font-semibold cursor-pointer">
      Refresh
    </button>
  </div>
@endsection

@section('content')
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">

  <div class="space-y-4">
    {{-- Peta OpenStreetMap (Leaflet) --}}
    <section aria-label="Peta posisi tim lapangan" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/90 dark:border-slate-800 shadow-xs overflow-hidden">
      <div class="px-4 py-2.5 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="font-bold text-slate-800 dark:text-slate-100">Peta Posisi Tim</div>
        <div class="flex flex-wrap items-center gap-3 text-[11px] text-slate-500">
          <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>Baru (&le;35 mnt)</span>
          <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-blue-600"></span>Terakhir terlihat</span>
          <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-violet-600"></span>Libur / Luar jam kerja</span>
          <span class="inline-flex items-center gap-1"><span class="w-2.5 h-2.5 rounded-full bg-[#052659]"></span>Kantor</span>
        </div>
      </div>
      <div id="vr-location-map" class="w-full h-[300px] lg:h-[400px] z-0"></div>
    </section>

    {{-- Daftar Personel + Saklar ON/OFF + Klik Baris untuk Timeline Lokasi & Kegiatan --}}
    <section aria-label="Daftar teknisi dan saklar pantau" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/90 dark:border-slate-800 shadow-xs overflow-hidden">
      <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 class="text-sm font-bold text-slate-900 dark:text-white">Daftar Personel</h2>
          <p class="text-[11px] text-slate-500">Klik baris karyawan untuk melihat timeline lokasi + pekerjaan yang ditangani di sekitar jam tersebut. Data tersimpan 60 hari.</p>
        </div>
      </div>

      <div id="vr-loc-list" class="divide-y divide-slate-100 dark:divide-slate-800 text-xs"></div>
    </section>
  </div>

  {{-- Modal Set Durasi Hari saat Menyalakan ON --}}
  <dialog id="dlg-track-days" class="vr-dialog vr-dialog-center" closedby="closerequest">
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-xl p-5 space-y-4">
      <div class="flex items-start justify-between gap-2">
        <div>
          <h3 class="text-base font-bold text-slate-900 dark:text-white">Aktifkan Pemantauan (ON)</h3>
          <p id="vr-td-sub" class="text-xs text-slate-500 mt-0.5">-</p>
        </div>
        <button type="button" commandfor="dlg-track-days" command="close" aria-label="Tutup"
          class="min-h-[38px] min-w-[38px] rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">✕</button>
      </div>

      <form id="vr-td-form" class="space-y-3.5 text-xs">
        <input type="hidden" id="vr-td-emp-id" value="">
        <div>
          <label for="vr-td-days" class="block font-semibold text-slate-700 dark:text-slate-200 mb-1.5">Pantau selama berapa hari?</label>
          <div class="flex flex-wrap gap-1.5 mb-2.5">
            @foreach ([1, 3, 7, 14, 30] as $d)
              <button type="button" data-quick-days="{{ $d }}"
                class="min-h-[34px] px-3 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 hover:bg-sky-50 dark:hover:bg-slate-700 font-semibold text-slate-700 dark:text-slate-200 cursor-pointer">
                {{ $d }} hari
              </button>
            @endforeach
          </div>
          <div class="flex items-center gap-2">
            <input id="vr-td-days" type="number" min="1" max="365" value="7" required
              class="w-28 min-h-[42px] rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 text-sm font-bold text-slate-900 dark:text-white">
            <span class="text-slate-500">hari (otomatis kembali OFF setelah selesai)</span>
          </div>
        </div>
        <p class="text-[11px] text-slate-500">
          Selama aktif, lokasi dikirim otomatis tiap karyawan membuka aplikasi (jeda minimal 30 menit). Jika GPS HP mati, aplikasi akan meminta GPS diaktifkan terlebih dahulu.
        </p>
        <div class="flex justify-end gap-2 pt-1">
          <button type="button" commandfor="dlg-track-days" command="close" class="min-h-[42px] px-4 rounded-xl border border-slate-200 dark:border-slate-700 font-semibold cursor-pointer">Batal</button>
          <button type="submit" class="min-h-[42px] px-5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold cursor-pointer">Aktifkan ON</button>
        </div>
      </form>
    </div>
  </dialog>

  {{-- Modal Timeline Harian Lokasi + Kegiatan Kerja (±30 menit) --}}
  <dialog id="dlg-emp-timeline" class="vr-dialog vr-dialog-center" closedby="any">
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-xl p-5 space-y-4">
      <div class="flex items-start justify-between gap-2">
        <div class="min-w-0">
          <h3 id="vr-tl-name" class="text-base font-bold text-slate-900 dark:text-white truncate">Timeline Lokasi</h3>
          <p id="vr-tl-meta" class="text-xs text-slate-500 mt-0.5">-</p>
        </div>
        <button type="button" commandfor="dlg-emp-timeline" command="close" aria-label="Tutup"
          class="min-h-[38px] min-w-[38px] rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">✕</button>
      </div>

      <div class="flex items-center gap-2 text-xs">
        <label for="vr-tl-date" class="font-semibold text-slate-600 dark:text-slate-300">Tanggal:</label>
        <input id="vr-tl-date" type="date" value="{{ $dashboard['today'] }}"
          class="min-h-[38px] rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 px-3 text-xs">
      </div>

      <div id="vr-tl-body" class="max-h-[60dvh] overflow-y-auto pr-1 space-y-3 text-xs"></div>
    </div>
  </dialog>

  <script type="application/json" id="vr-location-initial">@json($dashboard)</script>
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin="" defer></script>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const initEl = document.getElementById('vr-location-initial');
      const mapEl = document.getElementById('vr-location-map');
      const listEl = document.getElementById('vr-loc-list');
      const updEl = document.getElementById('vr-loc-updated');
      const refreshBtn = document.getElementById('vr-loc-refresh-btn');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
      if (!initEl || !mapEl) return;

      let state = JSON.parse(initEl.textContent || '{}');
      let map = null;
      const markers = new Map();
      let fittedOnce = false;
      let activeTimelineEmpId = null;

      const esc = (s) => String(s ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');

      const dutyCtxBadge = (ctx) => {
        if (ctx === 'libur') return '<span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-violet-100 text-violet-800 dark:bg-violet-950/70 dark:text-violet-200">Hari Libur</span>';
        if (ctx === 'luar_jam_kerja') return '<span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-200">Luar Jam Kerja</span>';
        return '';
      };

      const initMap = () => {
        if (typeof L === 'undefined') {
          setTimeout(initMap, 150);
          return;
        }
        const off = state.office || { lat: -8.2192, lng: 114.3691, name: 'Kantor RinoNet' };
        map = L.map(mapEl).setView([off.lat, off.lng], 13);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          maxZoom: 19,
          attribution: '&copy; OpenStreetMap',
        }).addTo(map);

        L.circleMarker([off.lat, off.lng], {
          radius: 8, color: '#052659', fillColor: '#052659', fillOpacity: 0.9, weight: 2,
        }).addTo(map).bindPopup(`<strong>${esc(off.name)}</strong>`);

        renderData(state);
      };

      const renderData = (data) => {
        state = data;
        if (updEl && data.server_time) updEl.textContent = `Update ${data.server_time}`;
        const items = data.items || [];

        if (map && typeof L !== 'undefined') {
          const bounds = [];
          if (data.office) bounds.push([data.office.lat, data.office.lng]);
          items.forEach((emp) => {
            if (emp.lat === null || emp.lng === null) return;
            bounds.push([emp.lat, emp.lng]);
            const isOffHours = emp.duty_context === 'libur' || emp.duty_context === 'luar_jam_kerja';
            const color = isOffHours ? '#7c3aed' : (emp.is_fresh ? '#10b981' : '#2563eb');
            const ctxTxt = emp.duty_context === 'libur' ? ' (Hari Libur)' : (emp.duty_context === 'luar_jam_kerja' ? ' (Luar Jam Kerja)' : '');
            const popupHtml = `
              <div style="font-size:12px;line-height:1.45;">
                <strong>${esc(emp.full_name)}</strong>${esc(ctxTxt)}<br>
                <span>${esc(emp.duty_label)}</span><br>
                <span>${esc(emp.ago_label)}${emp.context_label ? ' · ' + esc(emp.context_label) : ''}</span><br>
                <a href="https://maps.google.com/?q=${emp.lat},${emp.lng}" target="_blank" rel="noopener noreferrer" style="color:#1d4ed8;font-weight:700;">Buka di Google Maps</a>
              </div>
            `;
            if (markers.has(emp.employee_id)) {
              const m = markers.get(emp.employee_id);
              m.setLatLng([emp.lat, emp.lng]);
              m.setStyle({ color, fillColor: color });
              m.setPopupContent(popupHtml);
            } else {
              const m = L.circleMarker([emp.lat, emp.lng], {
                radius: 9, color, fillColor: color, fillOpacity: 0.85, weight: 2,
              }).addTo(map).bindPopup(popupHtml).bindTooltip(esc(emp.full_name), { direction: 'top', offset: [0, -8] });
              markers.set(emp.employee_id, m);
            }
          });
          if (!fittedOnce && bounds.length > 1) {
            map.fitBounds(bounds, { padding: [36, 36], maxZoom: 15 });
            fittedOnce = true;
          }
        }

        if (listEl) {
          listEl.innerHTML = items.map((emp) => {
            const dutyCls = emp.on_duty
              ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300'
              : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400';
            const offBadge = (emp.lat !== null) ? dutyCtxBadge(emp.duty_context) : '';
            const todayCountBadge = emp.today_pings > 0
              ? `<span class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200">${emp.today_pings} titik hari ini</span>`
              : '';
            const gmapsLink = (emp.lat !== null && emp.lng !== null)
              ? `<a href="https://maps.google.com/?q=${emp.lat},${emp.lng}" target="_blank" rel="noopener noreferrer" data-no-row class="text-blue-700 dark:text-sky-400 font-semibold hover:underline">Maps</a>`
              : '';
            const focusBtn = (emp.lat !== null && emp.lng !== null)
              ? `<button type="button" data-loc-focus="${emp.employee_id}" data-no-row class="text-[#052659] dark:text-sky-300 font-semibold hover:underline cursor-pointer">Peta</button>`
              : '';

            const switchHtml = emp.tracking_on
              ? `<div class="flex items-center gap-2" data-no-row>
                   <span class="px-2.5 py-1 rounded-lg bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-300 text-[11px] font-bold" title="Aktif s/d ${esc(emp.tracking_until_label)}">ON · ${emp.tracking_remaining_days} hr</span>
                   <button type="button" data-toggle-off="${emp.employee_id}" class="min-h-[38px] px-3 rounded-xl border border-rose-200 dark:border-rose-900 text-rose-700 dark:text-rose-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 font-semibold cursor-pointer">Matikan</button>
                 </div>`
              : `<div class="flex items-center gap-2" data-no-row>
                   <span class="text-[11px] font-semibold text-slate-400">OFF</span>
                   <button type="button" data-open-on="${emp.employee_id}" data-emp-name="${esc(emp.full_name)}" class="min-h-[38px] px-3.5 rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white font-semibold cursor-pointer">Aktifkan ON</button>
                 </div>`;

            return `
              <div data-emp-timeline="${emp.employee_id}" class="p-3.5 sm:px-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-sky-50/70 dark:hover:bg-slate-800/50 transition cursor-pointer">
                <div class="min-w-0 space-y-1">
                  <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-bold text-slate-900 dark:text-white">${esc(emp.full_name)}</span>
                    <span class="px-2 py-0.5 rounded-md text-[10px] font-semibold ${dutyCls}">${esc(emp.duty_label)}</span>
                    ${todayCountBadge}
                    ${offBadge}
                  </div>
                  ${emp.active_task ? `<div class="text-[11px] text-amber-700 dark:text-amber-300 font-medium">Sedang kerjakan: ${esc(emp.active_task)}</div>` : ''}
                  <div class="text-[11px] text-slate-500 flex flex-wrap items-center gap-x-2.5 gap-y-0.5">
                    <span>${esc(emp.ago_label)}${emp.context_label ? ' · ' + esc(emp.context_label) : ''}</span>
                    ${focusBtn}
                    ${gmapsLink}
                  </div>
                </div>
                <div class="shrink-0">${switchHtml}</div>
              </div>
            `;
          }).join('');
        }
      };

      const fetchFeed = async () => {
        try {
          const res = await fetch('/ops/location/feed', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
          if (!res.ok) return;
          renderData(await res.json());
        } catch {}
      };

      const loadTimeline = async (empId, dateStr) => {
        activeTimelineEmpId = empId;
        const dlg = document.getElementById('dlg-emp-timeline');
        const nameEl = document.getElementById('vr-tl-name');
        const metaEl = document.getElementById('vr-tl-meta');
        const bodyEl = document.getElementById('vr-tl-body');
        const dateIn = document.getElementById('vr-tl-date');
        if (!dlg || !bodyEl) return;

        if (dateIn && dateStr) dateIn.value = dateStr;
        bodyEl.innerHTML = '<p class="text-center text-slate-500 py-6">Memuat timeline lokasi &amp; kegiatan...</p>';
        if (!dlg.open) dlg.showModal();

        try {
          const qDate = dateIn ? dateIn.value : '';
          const res = await fetch(`/ops/location/timeline/${empId}?date=${encodeURIComponent(qDate)}`, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
          });
          const data = await res.json();
          if (!data.ok) {
            bodyEl.innerHTML = '<p class="text-center text-rose-600 py-6">Gagal memuat timeline.</p>';
            return;
          }
          if (nameEl) nameEl.textContent = data.employee.full_name;
          if (metaEl) metaEl.textContent = `${data.date_label} · ${data.day_status}`;

          const tl = data.timeline || [];
          const allActs = data.all_activities || [];

          if (!tl.length && !allActs.length) {
            bodyEl.innerHTML = '<p class="text-center text-slate-500 py-6">Belum ada titik lokasi maupun aktivitas kerja pada tanggal ini.</p>';
            return;
          }

          let html = '';
          if (tl.length) {
            html += `<div class="space-y-2.5">`;
            html += tl.map((pt) => {
              const ctxBadge = dutyCtxBadge(pt.duty_context);
              const acts = pt.nearby_activities || [];
              const actsHtml = acts.length
                ? `<div class="mt-2 space-y-1.5 border-t border-slate-200/80 dark:border-slate-700 pt-2">
                     <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Kegiatan sekitar jam ini (±30 mnt)</div>
                     ${acts.map((a) => `
                       <div class="rounded-lg bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-700 px-2.5 py-1.5">
                         <div class="flex flex-wrap items-center gap-1.5">
                           <span class="font-mono font-bold text-[#052659] dark:text-sky-300">${esc(a.time)}</span>
                           <span class="px-1.5 py-0.5 rounded bg-blue-50 dark:bg-blue-950 text-blue-800 dark:text-sky-200 text-[10px] font-semibold">${esc(a.kind)}</span>
                           <strong class="text-slate-900 dark:text-white">${esc(a.title)}</strong>
                           ${a.area ? `<span class="text-slate-500">(${esc(a.area)})</span>` : ''}
                         </div>
                         ${a.detail ? `<div class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">${esc(a.detail)}</div>` : ''}
                       </div>
                     `).join('')}
                   </div>`
                : `<div class="mt-1.5 text-[11px] text-slate-400 italic">Tidak ada input pekerjaan dalam ±30 menit dari titik ini.</div>`;

              return `
                <div class="rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700 p-3">
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-1.5">
                      <span class="font-mono text-sm font-extrabold text-[#052659] dark:text-sky-300">${esc(pt.time)}</span>
                      <span class="font-semibold text-slate-800 dark:text-slate-100">${esc(pt.context_label)}</span>
                      ${ctxBadge}
                    </div>
                    <a href="https://maps.google.com/?q=${pt.lat},${pt.lng}" target="_blank" rel="noopener noreferrer"
                       class="px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-bold">
                      Buka Maps
                    </a>
                  </div>
                  ${actsHtml}
                </div>
              `;
            }).join('');
            html += `</div>`;
          } else {
            html += `<div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700 p-3 text-slate-500">Belum ada titik GPS terekam pada tanggal ini.</div>`;
          }

          if (allActs.length && !tl.length) {
            html += `<div class="space-y-1.5 pt-2">
              <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Aktivitas Kerja Tercatat (${allActs.length})</div>
              ${allActs.map((a) => `
                <div class="rounded-lg border border-slate-200 dark:border-slate-700 p-2.5">
                  <span class="font-mono font-bold text-[#052659] dark:text-sky-300">${esc(a.time)}</span>
                  <span class="mx-1 text-slate-400">&middot;</span>
                  <strong>${esc(a.title)}</strong> ${a.area ? `(${esc(a.area)})` : ''}
                </div>
              `).join('')}
            </div>`;
          }

          bodyEl.innerHTML = html;
        } catch {
          bodyEl.innerHTML = '<p class="text-center text-rose-600 py-6">Terjadi kesalahan saat memuat timeline.</p>';
        }
      };

      // Event handlers
      document.addEventListener('click', async (e) => {
        const focusBtn = e.target.closest('[data-loc-focus]');
        if (focusBtn && map) {
          e.stopPropagation();
          const m = markers.get(Number(focusBtn.getAttribute('data-loc-focus')));
          if (m) { map.setView(m.getLatLng(), 16, { animate: true }); m.openPopup(); }
          return;
        }

        const quickDays = e.target.closest('[data-quick-days]');
        if (quickDays) {
          const inp = document.getElementById('vr-td-days');
          if (inp) inp.value = quickDays.getAttribute('data-quick-days');
          return;
        }

        const openOnBtn = e.target.closest('[data-open-on]');
        if (openOnBtn) {
          e.stopPropagation();
          const dlg = document.getElementById('dlg-track-days');
          const idIn = document.getElementById('vr-td-emp-id');
          const sub = document.getElementById('vr-td-sub');
          if (idIn) idIn.value = openOnBtn.getAttribute('data-open-on');
          if (sub) sub.textContent = openOnBtn.getAttribute('data-emp-name') || '';
          if (dlg) dlg.showModal();
          return;
        }

        const offBtn = e.target.closest('[data-toggle-off]');
        if (offBtn) {
          e.stopPropagation();
          const empId = offBtn.getAttribute('data-toggle-off');
          offBtn.disabled = true;
          try {
            await fetch(`/ops/location/toggle/${empId}`, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
              credentials: 'same-origin',
              body: JSON.stringify({ action: 'off' }),
            });
            await fetchFeed();
          } finally {
            offBtn.disabled = false;
          }
          return;
        }

        const row = e.target.closest('[data-emp-timeline]');
        if (row && !e.target.closest('[data-no-row], a, button, form')) {
          loadTimeline(row.getAttribute('data-emp-timeline'), state.today);
        }
      });

      const tdForm = document.getElementById('vr-td-form');
      if (tdForm) {
        tdForm.addEventListener('submit', async (e) => {
          e.preventDefault();
          const empId = document.getElementById('vr-td-emp-id')?.value;
          const days = Number(document.getElementById('vr-td-days')?.value || 7);
          const dlg = document.getElementById('dlg-track-days');
          if (!empId) return;
          const res = await fetch(`/ops/location/toggle/${empId}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
            credentials: 'same-origin',
            body: JSON.stringify({ action: 'on', days }),
          });
          if (res.ok) {
            if (dlg && dlg.open) dlg.close();
            await fetchFeed();
          }
        });
      }

      const tlDateIn = document.getElementById('vr-tl-date');
      if (tlDateIn) {
        tlDateIn.addEventListener('change', () => {
          if (activeTimelineEmpId) loadTimeline(activeTimelineEmpId, tlDateIn.value);
        });
      }

      if (refreshBtn) refreshBtn.addEventListener('click', fetchFeed);
      initMap();
      setInterval(() => {
        if (document.visibilityState === 'visible') fetchFeed();
      }, 30000);
    });
  </script>
@endsection
