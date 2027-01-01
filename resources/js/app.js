if (typeof HTMLButtonElement !== 'undefined' && !('commandForElement' in HTMLButtonElement.prototype)) {
  import('https://esm.run/invokers-polyfill').catch(() => {});
}

document.addEventListener('DOMContentLoaded', () => {
  initThemeAndShell();
  initConnectionStatus();
  initAttendanceCameraAndOfflineQueue();
  initPhotoCompressor();
  initLogbookInteractions();
  initInstantTabsAndLiveSearch();
  initLocationHeartbeat();
  initTechMagicNavAndQuickReport();
});

function initThemeAndShell() {
  document.querySelectorAll('[data-vr-theme-toggle], #vr-theme-toggle').forEach((btn) => {
    btn.addEventListener('click', () => {
      const dark = document.documentElement.classList.toggle('dark');
      localStorage.setItem('vr_theme', dark ? 'dark' : 'light');
    });
  });

  // Fallback for older browsers without Invoker Commands
  if (!('commandForElement' in HTMLButtonElement.prototype)) {
    document.addEventListener('click', (e) => {
      const btn = e.target.closest('button[commandfor][command]');
      if (!btn) return;
      const target = document.getElementById(btn.getAttribute('commandfor'));
      if (!target) return;
      const cmd = btn.getAttribute('command');
      if (cmd === 'show-modal' && typeof target.showModal === 'function') {
        e.preventDefault();
        target.showModal();
      } else if (cmd === 'close' && typeof target.close === 'function') {
        e.preventDefault();
        target.close();
      }
    });
  }

  // Click backdrop to close dialogs & mobile drawer (kecuali modal blokir GPS wajib)
  // Hanya modal baca/info (closedby="any") dan drawer mobile yang tutup saat klik luar; modal form input terkunci
  document.querySelectorAll('dialog.vr-dialog, dialog.vr-drawer').forEach((dlg) => {
    if (dlg.id === 'dlg-gps-required') return;
    if (dlg.getAttribute('closedby') !== 'any' && !dlg.classList.contains('vr-drawer')) return;
    dlg.dataset.bdBound = '1';
    dlg.addEventListener('click', (e) => {
      if (e.target === dlg) dlg.close();
    });
  });

  // GPS attach for clock-out form
  document.querySelectorAll('form[data-gps-form]').forEach((form) => {
    form.addEventListener('submit', (e) => {
      if (form.dataset.gpsReady === '1' || !navigator.geolocation) return;
      e.preventDefault();
      const submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Membaca GPS...';
      }
      navigator.geolocation.getCurrentPosition(
        (pos) => {
          const lat = form.querySelector('input[name="lat"]');
          const lng = form.querySelector('input[name="lng"]');
          if (lat) lat.value = String(pos.coords.latitude);
          if (lng) lng.value = String(pos.coords.longitude);
          form.dataset.gpsReady = '1';
          form.submit();
        },
        () => {
          form.dataset.gpsReady = '1';
          form.submit();
        },
        { enableHighAccuracy: true, timeout: 6000, maximumAge: 0 }
      );
    });
  });

  const captureOfficeBtn = document.getElementById('vr-capture-office-gps');
  if (captureOfficeBtn && navigator.geolocation) {
    captureOfficeBtn.addEventListener('click', () => {
      captureOfficeBtn.disabled = true;
      captureOfficeBtn.textContent = 'Mengambil koordinat...';
      navigator.geolocation.getCurrentPosition(
        (pos) => {
          const latInput = document.getElementById('office-lat-input');
          const lngInput = document.getElementById('office-lng-input');
          if (latInput) latInput.value = pos.coords.latitude.toFixed(7);
          if (lngInput) lngInput.value = pos.coords.longitude.toFixed(7);
          captureOfficeBtn.disabled = false;
          captureOfficeBtn.textContent = 'Koordinat terisi';
        },
        () => {
          captureOfficeBtn.disabled = false;
          captureOfficeBtn.textContent = 'Gagal baca GPS';
        },
        { enableHighAccuracy: true, timeout: 8000 }
      );
    });
  }
}

function initConnectionStatus() {
  const syncBadge = () => {
    const online = navigator.onLine;
    document.querySelectorAll('[data-vr-conn-dot]').forEach((dot) => {
      dot.classList.toggle('bg-emerald-500', online);
      dot.classList.toggle('bg-rose-500', !online);
    });
    document.querySelectorAll('[data-vr-conn-text]').forEach((txt) => {
      txt.textContent = online ? 'Online' : 'Offline';
    });
  };
  window.addEventListener('online', syncBadge);
  window.addEventListener('offline', syncBadge);
  syncBadge();
}

function haversineMeters(lat1, lng1, lat2, lng2) {
  const R = 6371000;
  const toRad = (v) => (v * Math.PI) / 180;
  const dLat = toRad(lat2 - lat1);
  const dLng = toRad(lng2 - lng1);
  const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
  return Math.round(2 * R * Math.asin(Math.min(1, Math.sqrt(a))));
}

function initAttendanceCameraAndOfflineQueue() {
  const openBtn = document.getElementById('vr-open-camera-absen');
  const choiceDlg = document.getElementById('dlg-absen-choice');
  const camDlg = document.getElementById('dlg-camera-absen');
  const closeBtn = document.getElementById('vr-close-camera-absen');
  const video = document.getElementById('vr-cam-video');
  const canvas = document.getElementById('vr-cam-canvas');
  const preview = document.getElementById('vr-cam-preview');
  const camStatus = document.getElementById('vr-cam-status');
  const captureBtn = document.getElementById('vr-cam-capture');
  const retakeBtn = document.getElementById('vr-cam-retake');
  const fileInput = document.getElementById('vr-cam-file');
  const latInput = document.getElementById('vr-cam-lat');
  const lngInput = document.getElementById('vr-cam-lng');
  const gpsBadge = document.getElementById('vr-gps-live-badge');
  const form = document.getElementById('vr-clockin-camera-form');

  let stream = null;

  const stopCamera = () => {
    if (stream) {
      stream.getTracks().forEach((t) => t.stop());
      stream = null;
    }
  };

  if (openBtn && camDlg && form) {
    openBtn.addEventListener('click', async () => {
      if (choiceDlg && choiceDlg.open) choiceDlg.close();
      camDlg.showModal();
      if (preview) preview.classList.add('hidden');
      if (video) video.classList.remove('hidden');
      if (retakeBtn) retakeBtn.classList.add('hidden');
      if (captureBtn) captureBtn.classList.remove('hidden');
      if (camStatus) {
        camStatus.textContent = 'Membuka kamera depan...';
        camStatus.classList.remove('hidden');
      }

      // Live GPS read + distance indicator
      if (navigator.geolocation && gpsBadge) {
        gpsBadge.textContent = 'Membaca koordinat GPS...';
        navigator.geolocation.getCurrentPosition(
          (pos) => {
            if (latInput) latInput.value = String(pos.coords.latitude);
            if (lngInput) lngInput.value = String(pos.coords.longitude);
            const oLat = parseFloat(form.dataset.officeLat || '');
            const oLng = parseFloat(form.dataset.officeLng || '');
            const oRad = parseInt(form.dataset.officeRadius || '150', 10);
            if (!Number.isNaN(oLat) && !Number.isNaN(oLng)) {
              const dist = haversineMeters(oLat, oLng, pos.coords.latitude, pos.coords.longitude);
              gpsBadge.textContent = dist <= oRad ? `GPS OK · Jarak ${dist}m dari kantor` : `Di luar radius (${dist}m > ${oRad}m)`;
            } else {
              gpsBadge.textContent = 'GPS terkunci · siap absen';
            }
          },
          () => {
            gpsBadge.textContent = 'GPS tidak aktif / ditolak';
          },
          { enableHighAccuracy: true, timeout: 7000 }
        );
      }

      if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia && video) {
        try {
          stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user', width: { ideal: 720 } }, audio: false });
          video.srcObject = stream;
          if (camStatus) camStatus.classList.add('hidden');
        } catch {
          if (camStatus) camStatus.textContent = 'Kamera tidak tersedia di perangkat ini.';
        }
      } else if (camStatus) {
        camStatus.textContent = 'Browser tidak mendukung kamera live.';
      }
    });

    const closeCam = () => {
      stopCamera();
      if (camDlg.open) camDlg.close();
    };
    if (closeBtn) closeBtn.addEventListener('click', closeCam);
    camDlg.addEventListener('close', stopCamera);

    if (captureBtn && video && canvas && preview && fileInput) {
      captureBtn.addEventListener('click', () => {
        if (!video.videoWidth) return;
        const maxW = 800;
        const scale = Math.min(1, maxW / video.videoWidth);
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);

        canvas.toBlob(
          (blob) => {
            if (!blob) return;
            const file = new File([blob], `absen-${Date.now()}.jpg`, { type: 'image/jpeg' });
            const dt = new DataTransfer();
            dt.items.add(file);
            fileInput.files = dt.files;
            preview.src = URL.createObjectURL(blob);
            preview.classList.remove('hidden');
            video.classList.add('hidden');
            captureBtn.classList.add('hidden');
            if (retakeBtn) retakeBtn.classList.remove('hidden');
          },
          'image/jpeg',
          0.78
        );
      });
    }

    if (retakeBtn && video && preview && captureBtn) {
      retakeBtn.addEventListener('click', () => {
        preview.classList.add('hidden');
        video.classList.remove('hidden');
        retakeBtn.classList.add('hidden');
        captureBtn.classList.remove('hidden');
      });
    }

    // Offline queue fallback if user submits while offline
    form.addEventListener('submit', (e) => {
      const requirePhoto = form.dataset.requirePhoto === '1';
      if (requirePhoto && fileInput && fileInput.files.length === 0 && stream) {
        e.preventDefault();
        alert('Silakan klik "Ambil Foto" terlebih dahulu sebelum menyimpan absen.');
        return;
      }

      if (!navigator.onLine) {
        e.preventDefault();
        const q = JSON.parse(localStorage.getItem('vr_offline_absen_v1') || '[]');
        q.push({
          lat: latInput?.value || '',
          lng: lngInput?.value || '',
          notes: form.querySelector('input[name="notes"]')?.value || 'Absen offline',
          ts: new Date().toISOString(),
        });
        localStorage.setItem('vr_offline_absen_v1', JSON.stringify(q));
        stopCamera();
        camDlg.close();
        renderOfflineQueue();
        alert('Sinyal sedang offline. Absen disimpan di antrean HP dan akan dikirim saat sinyal kembali.');
      }
    });
  }

  // Render & sync offline queue
  const box = document.getElementById('vr-offline-queue-box');
  const countEl = document.getElementById('vr-offline-count');
  const syncBtn = document.getElementById('vr-sync-offline-btn');

  function renderOfflineQueue() {
    const q = JSON.parse(localStorage.getItem('vr_offline_absen_v1') || '[]');
    if (!box || !countEl) return;
    countEl.textContent = String(q.length);
    box.classList.toggle('hidden', q.length === 0);
  }

  async function syncQueue() {
    if (!navigator.onLine || !form) return;
    const q = JSON.parse(localStorage.getItem('vr_offline_absen_v1') || '[]');
    if (!q.length) return;
    const csrf = form.querySelector('input[name="_token"]')?.value || '';
    const remaining = [];
    for (const item of q) {
      try {
        const fd = new FormData();
        fd.append('_token', csrf);
        fd.append('lat', item.lat);
        fd.append('lng', item.lng);
        fd.append('notes', `${item.notes} (Offline ${item.ts})`);
        const res = await fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin' });
        if (!res.ok) remaining.push(item);
      } catch {
        remaining.push(item);
      }
    }
    localStorage.setItem('vr_offline_absen_v1', JSON.stringify(remaining));
    renderOfflineQueue();
    if (remaining.length === 0) location.reload();
  }

  if (syncBtn) syncBtn.addEventListener('click', syncQueue);
  window.addEventListener('online', syncQueue);
  renderOfflineQueue();

  // Jika masuk dari tombol "Absen" di Magic Bottom Nav (?open_cam=1), otomatis buka kamera absen
  if (openBtn && new URLSearchParams(location.search).get('open_cam') === '1') {
    setTimeout(() => openBtn.click(), 180);
  }
}

function initPhotoCompressor() {
  const compressOne = (file, idx) => new Promise((resolve) => {
    if (!file || !file.type.startsWith('image/') || file.size < 350 * 1024) {
      resolve(file);
      return;
    }
    const img = new Image();
    const url = URL.createObjectURL(file);
    img.onload = () => {
      URL.revokeObjectURL(url);
      const maxW = 1024;
      const scale = Math.min(1, maxW / img.width);
      const c = document.createElement('canvas');
      c.width = Math.round(img.width * scale);
      c.height = Math.round(img.height * scale);
      c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
      c.toBlob(
        (blob) => {
          if (!blob) {
            resolve(file);
            return;
          }
          resolve(new File([blob], `doc-${Date.now()}-${idx}.jpg`, { type: 'image/jpeg' }));
        },
        'image/jpeg',
        0.76
      );
    };
    img.onerror = () => {
      URL.revokeObjectURL(url);
      resolve(file);
    };
    img.src = url;
  });

  document.querySelectorAll('input[type="file"][data-compress-photo]').forEach((input) => {
    input.addEventListener('change', async () => {
      const files = Array.from(input.files || []);
      if (!files.length) return;
      const needsCompress = files.some((f) => f.type.startsWith('image/') && f.size >= 350 * 1024);
      if (!needsCompress) return;
      const processed = await Promise.all(files.map((f, i) => compressOne(f, i)));
      const dt = new DataTransfer();
      processed.forEach((f) => { if (f) dt.items.add(f); });
      input.files = dt.files;
    });
  });
}

function initLogbookInteractions() {
  const jobTypeSel = document.getElementById('vr-job-type-select');
  const gmapsIn = document.getElementById('vr-gmaps-input');
  const waIn = document.getElementById('vr-wa-input');
  const req1 = document.getElementById('vr-inst-req-1');
  const req2 = document.getElementById('vr-inst-req-2');
  const maintWrap = document.getElementById('vr-maint-fields');
  const hasMaintIn = document.getElementById('vr-has-maint-meta');
  const waSolWrap = document.getElementById('vr-wa-solution-wrap');

  const syncJobTypeFields = () => {
    if (!jobTypeSel) return;
    const opt = jobTypeSel.options[jobTypeSel.selectedIndex];
    const cat = opt?.dataset?.cat || jobTypeSel.value || '';
    const isWhatsapp = String(jobTypeSel.value || '').toLowerCase() === 'whatsapp';
    const isInst = cat === 'INSTALASI';
    const isMaint = cat === 'MAINTENANCE' && !isWhatsapp;
    if (gmapsIn) gmapsIn.required = isInst;
    if (waIn) waIn.required = isInst;
    if (req1) req1.classList.toggle('hidden', !isInst);
    if (req2) req2.classList.toggle('hidden', !isInst);
    if (maintWrap) maintWrap.classList.toggle('hidden', !isMaint);
    if (hasMaintIn) hasMaintIn.value = isMaint ? '1' : '0';
    if (waSolWrap) waSolWrap.classList.toggle('hidden', !isWhatsapp);
  };
  if (jobTypeSel) {
    jobTypeSel.addEventListener('change', syncJobTypeFields);
    syncJobTypeFields();
  }

  // Maintenance: Tanggal Lunas muncul hanya jika Tagihan = Lunas
  const billingDateWrap = document.getElementById('vr-billing-date-wrap');
  const billingDateIn = document.getElementById('vr-billing-paid-date');
  document.querySelectorAll('input[name="billing_status"]').forEach((r) => {
    r.addEventListener('change', () => {
      const isLunas = r.checked && r.value === 'lunas';
      if (billingDateWrap) billingDateWrap.classList.toggle('hidden', !isLunas);
      if (!isLunas && billingDateIn) billingDateIn.value = '';
    });
  });

  // Maintenance: Preview angka redaman otomatis negatif (mis. 25 -> -25 dBm)
  const oltRxIn = document.getElementById('vr-olt-rx-input');
  const oltRxPrev = document.getElementById('vr-olt-rx-preview');
  const syncOltRxPreview = () => {
    if (!oltRxIn || !oltRxPrev) return;
    const raw = oltRxIn.value.trim().replace(',', '.');
    if (!raw || !/^-?\d+(?:\.\d+)?$/.test(raw)) {
      oltRxPrev.textContent = '';
      return;
    }
    const num = Math.abs(parseFloat(raw));
    const val = num > 0 ? -num : 0;
    oltRxPrev.textContent = `${val} dBm`;
    oltRxPrev.classList.toggle('text-rose-600', val <= -27);
    oltRxPrev.classList.toggle('text-[#052659]', val > -27);
  };
  if (oltRxIn) oltRxIn.addEventListener('input', syncOltRxPreview);

  // Maintenance: Live preview label Traffic & Ping (centang = Normal, tidak dicentang = Tidak Normal)
  const bindNormToggle = (cbId, prevId, label) => {
    const cb = document.getElementById(cbId);
    const prev = document.getElementById(prevId);
    if (!cb || !prev) return;
    const sync = () => {
      prev.textContent = cb.checked ? `${label} Normal` : `${label} Tidak Normal`;
      prev.classList.toggle('text-emerald-700', cb.checked);
      prev.classList.toggle('dark:text-emerald-300', cb.checked);
      prev.classList.toggle('text-rose-600', !cb.checked);
      prev.classList.toggle('dark:text-rose-300', !cb.checked);
    };
    cb.addEventListener('change', sync);
    sync();
  };
  bindNormToggle('vr-cb-traffic', 'vr-traffic-preview', 'Traffic');
  bindNormToggle('vr-cb-ping', 'vr-ping-preview', 'Ping');

  // Maintenance: Batasi maksimal 2 foto screenshot percakapan
  const chatPhotoIn = document.getElementById('vr-chat-photos');
  if (chatPhotoIn) {
    chatPhotoIn.addEventListener('change', () => {
      if (chatPhotoIn.files && chatPhotoIn.files.length > 2) {
        alert('Maksimal 2 foto screenshot percakapan.');
        chatPhotoIn.value = '';
      }
    });
  }

  // Auto-suggest pelanggan lama di form "+ Tugas" (auto-isi Area, Link Maps, Nomor WA)
  const custIn = document.getElementById('vr-new-customer-name');
  const custBox = document.getElementById('vr-customer-suggest');
  const areaSel = document.getElementById('vr-new-area-id');
  if (custIn && custBox) {
    let lookupTimer = null;
    let lookupCtrl = null;
    custIn.addEventListener('input', () => {
      const q = custIn.value.trim();
      if (lookupTimer) clearTimeout(lookupTimer);
      if (q.length < 2) {
        custBox.innerHTML = '';
        custBox.classList.add('hidden');
        return;
      }
      lookupTimer = setTimeout(async () => {
        if (lookupCtrl) lookupCtrl.abort();
        lookupCtrl = new AbortController();
        try {
          const res = await fetch(`/ops/logbook/customer-lookup?q=${encodeURIComponent(q)}`, {
            headers: { Accept: 'application/json' },
            signal: lookupCtrl.signal,
          });
          if (!res.ok) return;
          const data = await res.json();
          const list = Array.isArray(data.customers) ? data.customers : [];
          if (!list.length) {
            custBox.innerHTML = '';
            custBox.classList.add('hidden');
            return;
          }
          custBox.innerHTML = '';
          list.forEach((item) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'w-full text-left px-3 py-2 hover:bg-sky-50 dark:hover:bg-slate-800 transition cursor-pointer';
            const title = document.createElement('div');
            title.className = 'font-bold text-slate-900 dark:text-white';
            title.textContent = item.customer_name || '';
            const meta = document.createElement('div');
            meta.className = 'text-[10px] text-slate-500 truncate';
            const parts = [];
            if (item.area_name) parts.push(item.area_name);
            if (item.gmaps_url) parts.push('Maps ada');
            if (item.whatsapp) parts.push(item.whatsapp);
            meta.textContent = parts.join(' · ') || 'Pelanggan lama';
            btn.append(title, meta);
            btn.addEventListener('click', () => {
              custIn.value = item.customer_name || '';
              if (areaSel && item.area_id) areaSel.value = String(item.area_id);
              if (gmapsIn && item.gmaps_url) gmapsIn.value = item.gmaps_url;
              if (waIn && item.whatsapp) waIn.value = item.whatsapp;
              custBox.classList.add('hidden');
            });
            custBox.appendChild(btn);
          });
          custBox.classList.remove('hidden');
        } catch {}
      }, 220);
    });
    document.addEventListener('click', (e) => {
      if (!custBox.contains(e.target) && e.target !== custIn) {
        custBox.classList.add('hidden');
      }
    });
  }

  const escHtml = (s) =>
    String(s ?? '')
      .replaceAll('&', '&amp;')
      .replaceAll('<', '&lt;')
      .replaceAll('>', '&gt;')
      .replaceAll('"', '&quot;');

  const getCsrf = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

  const readHomeTask = (taskId) => {
    if (!taskId) return null;
    const el = document.getElementById('vr-home-tasks-data');
    if (!el) return null;
    try {
      const map = JSON.parse(el.textContent || '{}');
      return map[String(taskId)] || map[Number(taskId)] || null;
    } catch {
      return null;
    }
  };

  const renderMaintenanceBox = (mi) => {
    if (!mi) return '';
    const chips = [];
    if (mi.billing_label) {
      const cls = mi.billing_status === 'lunas'
        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200'
        : 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200';
      chips.push(`<span class="px-2 py-0.5 rounded-md font-bold ${cls}">Tagihan: ${escHtml(mi.billing_label)}</span>`);
    }
    if (mi.olt_label || mi.olt_rx_label) {
      const warn = mi.olt_status === 'offline' || mi.olt_rx_warning;
      const cls = warn
        ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200'
        : 'bg-slate-200/80 text-slate-800 dark:bg-slate-800 dark:text-slate-200';
      const txt = `${mi.olt_label || 'OLT'}${mi.olt_rx_label ? ` (${mi.olt_rx_label})` : ''}`;
      chips.push(`<span class="px-2 py-0.5 rounded-md font-bold ${cls}">${escHtml(txt)}</span>`);
    }
    chips.push(`<span class="px-2 py-0.5 rounded-md font-bold ${mi.traffic_normal ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-200'}">${escHtml(mi.traffic_label)}</span>`);
    chips.push(`<span class="px-2 py-0.5 rounded-md font-bold ${mi.ping_normal ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/70 dark:text-emerald-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-950/70 dark:text-amber-200'}">${escHtml(mi.ping_label)}</span>`);

    const photos = Array.isArray(mi.chat_photo_urls) ? mi.chat_photo_urls : [];
    let photoHtml = '';
    if (photos.length > 0) {
      photoHtml = `<div class="grid grid-cols-2 gap-2 pt-1">${photos.map((url, idx) => `
        <button type="button" data-zoom-photo="${escHtml(url)}" data-zoom-title="Screenshot Percakapan ${idx + 1}"
          class="group relative overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 cursor-pointer text-left">
          <img src="${escHtml(url)}" alt="Screenshot percakapan ${idx + 1}" loading="lazy" class="w-full h-24 object-cover group-hover:scale-105 transition">
          <span class="block px-2 py-1 text-[10px] font-semibold text-slate-600 dark:text-slate-300">Lihat Foto ${idx + 1}</span>
        </button>
      `).join('')}</div>`;
    } else if (mi.chat_photos_pruned_at) {
      photoHtml = `<div class="text-[11px] italic text-slate-500">Foto screenshot percakapan sudah dihapus otomatis (>40 hari).</div>`;
    }

    const extraHtml = mi.extra_note
      ? `<div class="rounded-xl bg-white/80 dark:bg-slate-900/70 border border-amber-200/70 dark:border-amber-900 px-2.5 py-2 text-slate-800 dark:text-slate-100 whitespace-pre-line"><span class="font-bold text-slate-500">Note Admin:</span> ${escHtml(mi.extra_note)}</div>`
      : '';

    return `
      <div class="rounded-2xl border border-amber-300/80 dark:border-amber-800 bg-amber-50/70 dark:bg-amber-950/30 p-3.5 space-y-2 text-xs">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-amber-900 dark:text-amber-200">Analisa Awal Maintenance</div>
        <div class="flex flex-wrap gap-1.5 text-[11px]">${chips.join('')}</div>
        ${extraHtml}
        ${photoHtml}
      </div>
    `;
  };

  const openCustomerHistory = async (name, activeTaskId = null) => {
    const histDlg = document.getElementById('dlg-customer-history');
    const histTitle = document.getElementById('vr-hist-title');
    const histSub = document.getElementById('vr-hist-sub');
    const histMaint = document.getElementById('vr-hist-maint');
    const histBody = document.getElementById('vr-hist-body');
    const histActions = document.getElementById('vr-hist-actions');
    if (!name || !histDlg || !histBody) return;

    const activeTask = readHomeTask(activeTaskId);

    if (histTitle) histTitle.textContent = name;
    if (histSub) histSub.textContent = 'Memuat riwayat...';

    // Render Box Analisa Awal Maintenance jika tugas aktif memilikinya
    if (histMaint) {
      if (activeTask && activeTask.maintenance_info) {
        histMaint.innerHTML = renderMaintenanceBox(activeTask.maintenance_info);
        histMaint.classList.remove('hidden');
      } else {
        histMaint.innerHTML = '';
        histMaint.classList.add('hidden');
      }
    }

    // Render Footer Aksi (Terima jika Baru; Batal Ambil + Selesai jika Dikerjakan)
    if (histActions) {
      if (activeTask && activeTask.status === 'open' && activeTask.can_work) {
        const csrf = escHtml(getCsrf());
        histActions.innerHTML = `
          <form method="POST" action="/ops/logbook/${activeTask.id}/arrive">
            <input type="hidden" name="_token" value="${csrf}">
            <button type="submit" class="w-full min-h-[44px] rounded-xl bg-[#052659] hover:bg-[#0A3A82] text-white text-xs font-extrabold cursor-pointer">
              Terima &amp; Mulai Kerjakan
            </button>
          </form>
        `;
        histActions.classList.remove('hidden');
      } else if (activeTask && activeTask.status === 'in_progress' && (activeTask.can_work || activeTask.can_manage)) {
        const csrf = escHtml(getCsrf());
        histActions.innerHTML = `
          <div class="grid grid-cols-2 gap-2">
            <form method="POST" action="/ops/logbook/${activeTask.id}/cancel-arrive">
              <input type="hidden" name="_token" value="${csrf}">
              <button type="submit" class="w-full min-h-[44px] rounded-xl border border-rose-300 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-200 text-xs font-extrabold cursor-pointer">
                Batal Ambil
              </button>
            </form>
            ${activeTask.can_work ? `
              <button type="button" data-open-home-complete="${activeTask.id}"
                class="w-full min-h-[44px] rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-extrabold cursor-pointer">
                Selesai
              </button>
            ` : '<div></div>'}
          </div>
        `;
        histActions.classList.remove('hidden');
      } else {
        histActions.innerHTML = '';
        histActions.classList.add('hidden');
      }
    }

    histBody.innerHTML = '<p class="text-slate-500 py-6 text-center">Memuat riwayat penanganan...</p>';
    histDlg.showModal();
    if (document.activeElement && histDlg.contains(document.activeElement)) {
      document.activeElement.blur();
    }

    try {
      const res = await fetch(`/ops/logbook/customer-history?name=${encodeURIComponent(name)}`, {
        headers: { Accept: 'application/json' },
      });
      const data = await res.json();
      const rows = data.history || [];
      if (!rows.length) {
        if (histSub) histSub.textContent = 'Belum ada riwayat';
        histBody.innerHTML = '<p class="text-slate-500 py-6 text-center">Belum ada riwayat penanganan.</p>';
        return;
      }

      // Area terbaru tampil 1x di header di bawah nama pelanggan + info gangguan 30 hari terakhir
      const primaryArea = (rows.find((r) => r.area_name)?.area_name || '').trim();
      const recent30d = rows.filter((r) => r.is_recent_30d).length;
      const countText = recent30d >= 2
        ? `${rows.length}x total · ${recent30d}x (30 hari terakhir)`
        : `${rows.length} riwayat penanganan`;
      if (histSub) {
        histSub.textContent = primaryArea ? `${primaryArea} · ${countText}` : countText;
      }

      const fmtDur = (mins) => {
        if (mins === null || mins === undefined || Number.isNaN(Number(mins))) return null;
        const m = Math.max(0, Math.round(Number(mins)));
        if (m < 60) return `${m} mnt`;
        const h = Math.floor(m / 60);
        const rem = m % 60;
        if (h < 24) return rem > 0 ? `${h} jam ${rem} mnt` : `${h} jam`;
        const d = Math.floor(h / 24);
        const remH = h % 24;
        return remH > 0 ? `${d} hari ${remH} jam` : `${d} hari`;
      };

      // Kelompokkan per bulan (hanya bulan yang ada kegiatannya, semua terbuka)
      const groups = [];
      const byMonth = new Map();
      rows.forEach((r) => {
        const key = r.month_key || String(r.work_date || '').slice(0, 7) || 'lainnya';
        if (!byMonth.has(key)) {
          const g = { key, label: r.month_label || key, items: [] };
          byMonth.set(key, g);
          groups.push(g);
        }
        byMonth.get(key).items.push(r);
      });

      const monthsHtml = groups
        .map((g) => {
          const itemsHtml = g.items
            .map((r) => {
              const team = (r.technicians || []).map((t) => escHtml(t.full_name)).join(', ');
              const dayTxt = r.day_num ? `Tgl ${escHtml(r.day_num)}` : escHtml(r.work_date || '-');
              const jobTxt = escHtml(r.job_type_label || r.job_type || '-');
              const diffArea =
                r.area_name && primaryArea && r.area_name.trim().toLowerCase() !== primaryArea.toLowerCase()
                  ? `<span class="px-1.5 py-0.5 rounded bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-200 text-[10px] font-semibold">${escHtml(r.area_name)}</span>`
                  : '';

              const ketRow = r.keterangan
                ? `<div class="grid grid-cols-[78px_1fr] gap-1.5"><span class="font-semibold text-slate-500 dark:text-slate-400">Keterangan</span><span class="text-slate-800 dark:text-slate-100 whitespace-pre-line">: ${escHtml(r.keterangan)}</span></div>`
                : '';
              const penRow = r.penanganan
                ? `<div class="grid grid-cols-[78px_1fr] gap-1.5"><span class="font-semibold text-slate-500 dark:text-slate-400">Penanganan</span><span class="text-emerald-800 dark:text-emerald-300 font-medium whitespace-pre-line">: ${escHtml(r.penanganan)}</span></div>`
                : '';

              // Tracking SLA 3 tahap (Dibuat -> Proses -> Selesai) + jarak durasi (Respon, Pengerjaan, Total)
              let slaHtml = '';
              if (r.is_legacy_archive) {
                slaHtml = `<div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                  <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-slate-200/80 dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-[10px] font-semibold">Arsip · ${escHtml(r.reported_time || '-')}</span>
                </div>`;
              } else {
                const trackParts = [];
                if (r.reported_time) {
                  trackParts.push(`<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-blue-100 dark:bg-blue-950/70 text-blue-800 dark:text-sky-200 text-[10px] font-bold"><span class="w-1.5 h-1.5 rounded-full bg-blue-600"></span>Dibuat ${escHtml(r.reported_time)}</span>`);
                }
                if (r.arrived_time) {
                  const respStr = fmtDur(r.response_minutes);
                  if (respStr) trackParts.push(`<span class="text-[10px] font-semibold text-slate-400">&rarr; ${escHtml(respStr)} &rarr;</span>`);
                  trackParts.push(`<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-100 dark:bg-amber-950/70 text-amber-800 dark:text-amber-200 text-[10px] font-bold"><span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>Proses ${escHtml(r.arrived_time)}</span>`);
                }
                if (r.completed_time && r.status === 'completed') {
                  const execStr = fmtDur(r.execution_minutes);
                  if (execStr && r.arrived_time) trackParts.push(`<span class="text-[10px] font-semibold text-slate-400">&rarr; ${escHtml(execStr)} &rarr;</span>`);
                  trackParts.push(`<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-emerald-100 dark:bg-emerald-950/70 text-emerald-800 dark:text-emerald-200 text-[10px] font-bold"><span class="w-1.5 h-1.5 rounded-full bg-emerald-600"></span>Selesai ${escHtml(r.completed_time)}</span>`);
                }

                const durChips = [];
                const respDur = fmtDur(r.response_minutes);
                const execDur = fmtDur(r.execution_minutes);
                const totDur = fmtDur(r.total_minutes);
                if (respDur) durChips.push(`<span class="px-1.5 py-0.5 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-[10px] text-slate-600 dark:text-slate-300">Respon: <strong class="text-slate-900 dark:text-white">${escHtml(respDur)}</strong></span>`);
                if (execDur) durChips.push(`<span class="px-1.5 py-0.5 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-[10px] text-slate-600 dark:text-slate-300">Pengerjaan: <strong class="text-slate-900 dark:text-white">${escHtml(execDur)}</strong></span>`);
                if (totDur) durChips.push(`<span class="px-1.5 py-0.5 rounded bg-[#052659] text-white text-[10px] font-bold">Total: ${escHtml(totDur)}</span>`);

                if (trackParts.length) {
                  slaHtml = `<div class="mt-1.5 flex flex-wrap items-center gap-1">${trackParts.join('')}</div>`
                    + (durChips.length ? `<div class="mt-1 flex flex-wrap items-center gap-1">${durChips.join('')}</div>` : '');
                }
              }
              const dotColor = r.status === 'completed'
                ? 'border-emerald-500'
                : (r.status === 'in_progress' ? 'border-amber-500' : 'border-blue-500');

              const maintInline = r.maintenance_info && (!activeTask || Number(activeTask.id) !== Number(r.id))
                ? `<div class="mt-1.5">${renderMaintenanceBox(r.maintenance_info)}</div>`
                : '';

              return `
                <div class="relative pl-5 pb-4 last:pb-1">
                  <span class="absolute -left-[6px] top-1.5 w-2.5 h-2.5 rounded-full border-2 ${dotColor} bg-white dark:bg-slate-900"></span>
                  <div class="flex flex-wrap items-center gap-1.5">
                    <span class="text-[11px] font-mono font-bold text-[#052659] dark:text-sky-300">${dayTxt}</span>
                    <span class="text-slate-300 dark:text-slate-600">&middot;</span>
                    <span class="text-xs font-bold text-slate-900 dark:text-white">${jobTxt}</span>
                    ${diffArea}
                  </div>
                  ${slaHtml}
                  ${ketRow || penRow ? `<div class="mt-1.5 rounded-xl bg-slate-100/90 dark:bg-slate-800/80 px-3 py-2 space-y-1">${ketRow}${penRow}</div>` : ''}
                  ${maintInline}
                  <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-800 text-[11px] text-slate-600 dark:text-slate-300">Teknisi: ${team || '-'}</span>
                    ${r.photo_path ? `<a href="/ops/media/worklog/${r.id}" target="_blank" rel="noopener" class="inline-flex items-center px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 text-[11px] font-semibold underline">Foto</a>` : ''}
                  </div>
                </div>
              `;
            })
            .join('');

          return `
            <div class="pb-3 last:pb-0">
              <div class="flex items-center justify-between gap-2 mb-2">
                <h4 class="text-xs font-extrabold uppercase tracking-wider text-[#052659] dark:text-sky-200">${escHtml(g.label)}</h4>
                <span class="text-[10px] font-semibold text-slate-400">${g.items.length} kegiatan</span>
              </div>
              <div class="ml-1.5 border-l-2 border-slate-200 dark:border-slate-700">${itemsHtml}</div>
            </div>
          `;
        })
        .join('');

      histBody.innerHTML = `<div class="space-y-2">${monthsHtml}</div>`;
    } catch {
      histBody.innerHTML = '<p class="text-rose-600 py-6 text-center">Gagal memuat riwayat pelanggan.</p>';
    }
  };

  const readLogData = (id) => {
    const el = document.getElementById('vr-logbook-data');
    if (!el) return null;
    try {
      const map = JSON.parse(el.textContent || '{}');
      return map[String(id)] || map[Number(id)] || null;
    } catch {
      return null;
    }
  };

  document.addEventListener('click', (e) => {
    // 1. Klik tombol Edit (baca dari #vr-logbook-data tunggal)
    const editBtn = e.target.closest('[data-edit-log-id]');
    if (editBtn) {
      e.stopPropagation();
      const editDlgEl = document.getElementById('dlg-edit-task');
      const editFormEl = document.getElementById('vr-edit-task-form');
      const d = readLogData(editBtn.getAttribute('data-edit-log-id'));
      if (d && editDlgEl && editFormEl) {
        editFormEl.action = `/ops/logbook/${d.id}`;
        const setVal = (id, val) => { const el = document.getElementById(id); if (el) el.value = val ?? ''; };
        setVal('edit-work-date', d.work_date);
        setVal('edit-session', d.session || 'pagi');
        setVal('edit-status', d.status || 'completed');
        setVal('edit-sub-type', d.sub_type || 'Maintenance');
        setVal('edit-area-id', d.area_id || '');
        setVal('edit-customer-name', d.customer_name || '');
        setVal('edit-gmaps-url', d.gmaps_url || '');
        setVal('edit-whatsapp', d.whatsapp || '');
        setVal('edit-notes', d.notes || '');
        setVal('edit-completion-notes', d.completion_notes || '');
        const techIds = Array.isArray(d.technician_ids) ? d.technician_ids.map(Number) : [];
        editFormEl.querySelectorAll('input[data-edit-tech]').forEach((cb) => {
          cb.checked = techIds.includes(Number(cb.value));
        });
        editDlgEl.showModal();
      }
      return;
    }

    // 1b. Klik tombol Selesai (shared #dlg-complete-task)
    const compBtn = e.target.closest('[data-complete-log-id]');
    if (compBtn) {
      e.stopPropagation();
      const compDlgEl = document.getElementById('dlg-complete-task');
      const compFormEl = document.getElementById('vr-complete-task-form');
      const d = readLogData(compBtn.getAttribute('data-complete-log-id'));
      if (d && compDlgEl && compFormEl) {
        compFormEl.action = `/ops/logbook/${d.id}/complete`;
        const sub = document.getElementById('vr-complete-sub');
        if (sub) sub.textContent = `${d.customer_name || ''} (${d.sub_type || d.job_type || ''})`;
        const notes = document.getElementById('vr-complete-notes');
        if (notes) notes.value = '';
        const techIds = Array.isArray(d.technician_ids) ? d.technician_ids.map(Number) : [];
        compFormEl.querySelectorAll('input[data-complete-tech]').forEach((cb) => {
          cb.checked = techIds.includes(Number(cb.value)) || cb.dataset.me === '1';
        });
        compDlgEl.showModal();
      }
      return;
    }

    // 1c. Klik baris tabel (PC) atau kartu (HP) Ambil Modem -> buka modal aksi + riwayat kunjungan
    const modemRow = e.target.closest('[data-modem-row-id]');
    if (modemRow && !e.target.closest('[data-no-modem-click], a, button, form, input, select, textarea')) {
      const dlg = document.getElementById('dlg-modem-visit');
      const form = document.getElementById('vr-modem-visit-form');
      const title = document.getElementById('vr-modem-visit-title');
      const sub = document.getElementById('vr-modem-visit-sub');
      const histBox = document.getElementById('vr-modem-visit-history');
      const adminBox = document.getElementById('vr-modem-admin-actions');
      const waitInfo = document.getElementById('vr-modem-waiting-info');
      const note = document.getElementById('vr-modem-note');
      const req = document.getElementById('vr-modem-note-req');
      const storeEl = document.getElementById('vr-modem-data');
      let d = null;
      if (storeEl) {
        try {
          const map = JSON.parse(storeEl.textContent || '{}');
          const id = modemRow.getAttribute('data-modem-row-id');
          d = map[String(id)] || map[Number(id)] || null;
        } catch {}
      }
      if (dlg && d) {
        if (title) title.textContent = d.customer_name || 'Update Kunjungan';
        if (sub) sub.textContent = `${d.area_name || '-'} · OFF ${d.off_bulan || '-'} · ${d.modem_status || 'Tersedia'}`;

        // Render ringkasan riwayat kunjungan di atas modal
        if (histBox) {
          const notes = Array.isArray(d.visit_notes) ? d.visit_notes : [];
          if (notes.length > 0) {
            histBox.innerHTML = `<div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Riwayat Kunjungan (${notes.length})</div>`
              + notes.map((vn) => `
                <div class="border-l-2 border-blue-400/70 pl-2.5 space-y-0.5">
                  <div class="text-[10px] text-slate-500"><strong class="text-slate-800 dark:text-slate-200">${escHtml(vn.date)}</strong>${vn.actor ? ` · ${escHtml(vn.actor)}` : ''}</div>
                  <div class="text-slate-700 dark:text-slate-200">${escHtml(vn.note)}</div>
                </div>
              `).join('');
            histBox.classList.remove('hidden');
          } else {
            histBox.innerHTML = '';
            histBox.classList.add('hidden');
          }
        }

        const showVisitForm = !d.is_closed && !d.is_waiting_admin && (d.can_work || d.can_manage);
        if (form) {
          form.action = `/ops/logbook/${d.id}/modem-visit`;
          form.classList.toggle('hidden', !showVisitForm);
          const defaultRadio = form.querySelector('input[name="outcome"][value="berhasil"]');
          if (defaultRadio) defaultRadio.checked = true;
          if (req) req.classList.add('hidden');
          if (note) {
            note.value = '';
            note.required = false;
          }
        }

        if (adminBox) {
          const showAdmin = d.can_manage && (d.is_waiting_admin || d.is_closed);
          adminBox.classList.toggle('hidden', !showAdmin);
          if (showAdmin) {
            const fDone = document.getElementById('vr-modem-approve-done-form');
            const fProb = document.getElementById('vr-modem-approve-prob-form');
            const fRet = document.getElementById('vr-modem-return-form');
            const reviewUrl = `/ops/logbook/${d.id}/modem-review`;
            if (fDone) {
              fDone.action = reviewUrl;
              fDone.classList.toggle('hidden', d.is_closed || d.modem_status === 'Menunggu Konfirmasi Bermasalah');
            }
            if (fProb) {
              fProb.action = reviewUrl;
              fProb.classList.toggle('hidden', d.is_closed || d.modem_status === 'Menunggu Konfirmasi Selesai');
            }
            if (fRet) fRet.action = reviewUrl;
          }
        }

        if (waitInfo) {
          waitInfo.classList.toggle('hidden', !(!d.can_manage && d.is_waiting_admin));
        }

        dlg.showModal();
      }
      return;
    }

    // 1d. Klik tombol Selesai di dalam popup Riwayat Pelanggan (tutup riwayat -> buka form Selesai)
    const homeCompBtn = e.target.closest('[data-open-home-complete]');
    if (homeCompBtn) {
      e.stopPropagation();
      const tid = homeCompBtn.getAttribute('data-open-home-complete');
      const histDlg = document.getElementById('dlg-customer-history');
      if (histDlg && histDlg.open) histDlg.close();
      const compDlg = document.getElementById(`dlg-home-complete-${tid}`);
      if (compDlg) compDlg.showModal();
      return;
    }

    // 1e. Klik thumbnail foto screenshot chat -> perbesar di lightbox
    const zoomBtn = e.target.closest('[data-zoom-photo]');
    if (zoomBtn) {
      e.stopPropagation();
      const zoomDlg = document.getElementById('dlg-photo-zoom');
      const zoomImg = document.getElementById('vr-zoom-img');
      const zoomTitle = document.getElementById('vr-zoom-title');
      if (zoomDlg && zoomImg) {
        zoomImg.src = zoomBtn.getAttribute('data-zoom-photo') || '';
        if (zoomTitle) zoomTitle.textContent = zoomBtn.getAttribute('data-zoom-title') || 'Screenshot Percakapan';
        zoomDlg.showModal();
      }
      return;
    }

    // 1f. Klik salah satu cuplikan pengumuman -> buka detail lengkap & tandai sudah dibaca
    const annItem = e.target.closest('[data-ann-item]');
    if (annItem) {
      e.stopPropagation();
      const listDlg = document.getElementById('dlg-announcements');
      const detDlg = document.getElementById('dlg-announcement-detail');
      const detTitle = document.getElementById('vr-ann-detail-title');
      const detBody = document.getElementById('vr-ann-detail-body');
      const annId = annItem.getAttribute('data-ann-id');
      if (detTitle) detTitle.textContent = annItem.getAttribute('data-ann-title') || 'Pengumuman';
      if (detBody) detBody.textContent = annItem.getAttribute('data-ann-body') || '';
      if (listDlg && listDlg.open) listDlg.close();
      if (detDlg) detDlg.showModal();

      if (annId && annItem.getAttribute('data-ann-read') !== '1') {
        annItem.setAttribute('data-ann-read', '1');
        annItem.classList.remove('border-blue-300', 'dark:border-blue-800', 'bg-blue-50/50', 'dark:bg-blue-950/30');
        annItem.classList.add('border-slate-200', 'dark:border-slate-700', 'bg-white', 'dark:bg-slate-900');
        const dot = annItem.querySelector('[data-ann-dot]');
        if (dot) {
          dot.classList.add('hidden');
          dot.classList.remove('inline-flex');
        }
        fetch(`/ops/announcements/${encodeURIComponent(annId)}/read`, {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': getCsrf(),
            Accept: 'application/json',
          },
          credentials: 'same-origin',
        })
          .then((r) => (r.ok ? r.json() : null))
          .then((res) => {
            if (!res || typeof res.unread_count !== 'number') return;
            document.querySelectorAll('[data-vr-bell-badge]').forEach((b) => {
              b.textContent = String(res.unread_count);
              if (res.unread_count > 0) {
                b.classList.remove('hidden');
                b.classList.add('inline-flex');
              } else {
                b.classList.add('hidden');
                b.classList.remove('inline-flex');
              }
            });
          })
          .catch(() => {});
      }
      return;
    }

    // 2. Klik tombol nama pelanggan secara langsung
    const histBtn = e.target.closest('[data-customer-history]');
    if (histBtn) {
      e.stopPropagation();
      openCustomerHistory(histBtn.dataset.customerHistory);
      return;
    }

    // 3. Klik baris tabel atau kartu logbook/tugas (abaikan klik pada tombol/link/form aksi)
    const row = e.target.closest('[data-row-customer]');
    if (row && !e.target.closest('[data-no-row-click], a, button, form, input, select, textarea')) {
      openCustomerHistory(row.getAttribute('data-row-customer'), row.getAttribute('data-task-id'));
    }
  });

  // Tandai catatan wajib hanya saat memilih "Tidak bisa diambil"
  document.addEventListener('change', (e) => {
    const radio = e.target.closest('#vr-modem-visit-form input[name="outcome"]');
    if (!radio) return;
    const req = document.getElementById('vr-modem-note-req');
    const note = document.getElementById('vr-modem-note');
    const isReq = radio.value === 'bermasalah';
    if (req) req.classList.toggle('hidden', !isReq);
    if (note) note.required = isReq;
  });
}

function initInstantTabsAndLiveSearch() {
  const pageCache = new Map(); // url -> { html, ts }
  const CACHE_TTL_MS = 15000;
  let tabController = null;
  let searchController = null;
  let searchTimer = null;

  const isSafeOpsUrl = (raw) => {
    try {
      const u = new URL(raw, location.origin);
      return u.origin === location.origin && u.pathname.startsWith('/ops/');
    } catch {
      return false;
    }
  };

  const fetchHtml = async (url, signal) => {
    const cached = pageCache.get(url);
    if (cached && Date.now() - cached.ts < CACHE_TTL_MS) {
      return cached.html;
    }
    const res = await fetch(url, {
      headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
      credentials: 'same-origin',
      signal,
    });
    // Keamanan: jika sesi habis / redirect ke /login atau error, fallback navigasi penuh
    if (!res.ok || (res.redirected && !isSafeOpsUrl(res.url))) {
      return null;
    }
    const html = await res.text();
    pageCache.set(url, { html, ts: Date.now() });
    return html;
  };

  const bindBackdropClose = () => {
    document.querySelectorAll('dialog.vr-dialog, dialog.vr-drawer').forEach((dlg) => {
      if (dlg.id === 'dlg-gps-required' || dlg.dataset.bdBound === '1') return;
      if (dlg.getAttribute('closedby') !== 'any' && !dlg.classList.contains('vr-drawer')) return;
      dlg.dataset.bdBound = '1';
      dlg.addEventListener('click', (e) => {
        if (e.target === dlg) dlg.close();
      });
    });
  };

  const swapMainFromHtml = (html, targetUrl, pushHistory) => {
    const doc = new DOMParser().parseFromString(html, 'text/html');
    const newMain = doc.querySelector('main');
    const curMain = document.querySelector('main');
    if (!newMain || !curMain) return false;
    curMain.replaceWith(newMain);
    const newDeskHdr = doc.querySelector('header.hidden');
    const curDeskHdr = document.querySelector('header.hidden');
    if (newDeskHdr && curDeskHdr) curDeskHdr.replaceWith(newDeskHdr);
    if (doc.title) document.title = doc.title;
    if (pushHistory) history.pushState({ vrSwap: true }, '', targetUrl);
    bindBackdropClose();
    window.scrollTo({ top: 0, behavior: 'instant' });
    return true;
  };

  // Prefetch tab saat hover atau sentuh (150-250ms lebih cepat sebelum klik selesai!)
  const triggerPrefetch = (e) => {
    const link = e.target.closest('a[data-ops-tab]');
    if (!link || !isSafeOpsUrl(link.href)) return;
    const url = link.href;
    const cached = pageCache.get(url);
    if (cached && Date.now() - cached.ts < CACHE_TTL_MS) return;
    fetchHtml(url).catch(() => {});
  };
  document.addEventListener('pointerenter', triggerPrefetch, true);
  document.addEventListener('touchstart', triggerPrefetch, { passive: true, capture: true });

  // Instant swap saat klik 3 tab utama (Tugas / Logbook / Ambil Modem)
  document.addEventListener('click', async (e) => {
    const link = e.target.closest('a[data-ops-tab]');
    if (!link || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || !isSafeOpsUrl(link.href)) return;
    if (link.href === location.href) {
      e.preventDefault();
      return;
    }
    e.preventDefault();
    if (tabController) tabController.abort();
    tabController = new AbortController();

    try {
      const html = await fetchHtml(link.href, tabController.signal);
      if (!html || !swapMainFromHtml(html, link.href, true)) {
        location.href = link.href;
      }
    } catch (err) {
      if (err && err.name !== 'AbortError') location.href = link.href;
    }
  });

  // Support tombol Back/Forward browser setelah instant swap
  window.addEventListener('popstate', async () => {
    if (!isSafeOpsUrl(location.href)) return;
    try {
      const html = await fetchHtml(location.href);
      if (!html || !swapMainFromHtml(html, location.href, false)) {
        location.reload();
      }
    } catch {
      location.reload();
    }
  });

  // Live Instant Search as-you-type (tanpa klik tombol Cari, mis. ketik "may" -> langsung muncul Maya!)
  document.addEventListener('input', (e) => {
    const input = e.target.closest('input[data-live-search]');
    if (!input) return;
    const form = input.closest('form[data-live-search-form]');
    if (!form) return;

    clearTimeout(searchTimer);
    searchTimer = setTimeout(async () => {
      const params = new URLSearchParams(new FormData(form));
      const url = `${form.action.split('?')[0]}?${params.toString()}`;
      if (!isSafeOpsUrl(url)) return;

      if (searchController) searchController.abort();
      searchController = new AbortController();

      try {
        const res = await fetch(url, {
          headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
          credentials: 'same-origin',
          signal: searchController.signal,
        });
        if (!res.ok || (res.redirected && !isSafeOpsUrl(res.url))) return;
        const html = await res.text();
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const newRes = doc.querySelector('[data-live-results]');
        const curRes = document.querySelector('[data-live-results]');
        if (newRes && curRes) {
          curRes.replaceWith(newRes);
          history.replaceState({ vrSwap: true }, '', url);
          bindBackdropClose();
        }
      } catch {}
    }, 200);
  });
}

function initLocationHeartbeat() {
  if (document.body.dataset.vrLocHeartbeat !== '1') return;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  if (!csrf) return;

  const blockDlg = document.getElementById('dlg-gps-required');
  const blockMsg = document.getElementById('vr-gps-block-msg');
  const fixGuide = document.getElementById('vr-gps-fix-guide');
  const fixBtn = document.getElementById('vr-gps-fix-btn');
  const retryBtn = document.getElementById('vr-gps-retry-btn');

  // Cegah dialog blokir GPS ditutup dengan tombol Escape
  if (blockDlg) {
    blockDlg.addEventListener('cancel', (e) => e.preventDefault());
  }
  if (fixBtn && fixGuide) {
    fixBtn.addEventListener('click', () => {
      fixGuide.classList.toggle('hidden');
    });
  }

  let busy = false;
  let lastNeedSend = false;

  const showGpsBlock = (reason) => {
    if (!blockDlg) return;
    if (blockMsg && reason) blockMsg.textContent = reason;
    if (!blockDlg.open) blockDlg.showModal();
  };

  const hideGpsBlock = () => {
    if (blockDlg && blockDlg.open) blockDlg.close();
  };

  const sendCurrentGps = (source, contextLabel, requireGps = false, shouldPost = true) => {
    if (busy) return;
    if (!navigator.geolocation) {
      if (requireGps) showGpsBlock('Browser perangkat Anda tidak mendukung GPS. Gunakan Chrome/Safari terbaru.');
      return;
    }
    busy = true;
    navigator.geolocation.getCurrentPosition(
      async (pos) => {
        hideGpsBlock();
        if (shouldPost) {
          try {
            await fetch('/ops/location/report', {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrf,
              },
              credentials: 'same-origin',
              body: JSON.stringify({
                lat: Number(pos.coords.latitude.toFixed(7)),
                lng: Number(pos.coords.longitude.toFixed(7)),
                accuracy_m: Math.round(pos.coords.accuracy || 0),
                source,
                context_label: contextLabel,
              }),
            });
          } catch {}
        }
        busy = false;
      },
      (err) => {
        busy = false;
        if (requireGps) {
          const msg = err && err.code === 1
            ? 'Izin lokasi untuk Virtual RinoNet ditolak. Tekan "Perbaiki" untuk mengaktifkan izin lokasi di browser Anda.'
            : 'GPS di HP Anda sedang mati atau sinyal lokasi tidak terbaca. Nyalakan GPS lalu tekan "Cek Ulang GPS".';
          showGpsBlock(msg);
        }
      },
      { enableHighAccuracy: true, timeout: 10000, maximumAge: 15000 }
    );
  };

  const checkAndRun = async () => {
    if (document.visibilityState !== 'visible' || busy) return;
    try {
      const res = await fetch('/ops/location/check', {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
      });
      if (!res.ok) return;
      const data = await res.json();
      if (data.mode === 'on') {
        lastNeedSend = Boolean(data.should_send);
        // Cek GPS selalu berjalan saat ON (wajib aktif); hanya POST ke server jika sudah >= 30 menit
        sendCurrentGps('routine_30m', 'Lokasi Rutin', Boolean(data.require_gps), lastNeedSend);
      } else {
        hideGpsBlock();
      }
    } catch {}
  };

  if (retryBtn) {
    retryBtn.addEventListener('click', () => {
      sendCurrentGps('routine_30m', 'Lokasi Rutin', true, lastNeedSend);
    });
  }

  // Cek saat halaman dibuka, saat kembali ke tab, dan tiap 5 menit jika aplikasi dibiarkan terbuka
  setTimeout(checkAndRun, 1200);
  setInterval(checkAndRun, 5 * 60 * 1000);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') checkAndRun();
  });

  // Catat GPS stamp otomatis saat klik aksi kerja (arrive / complete / modem-visit)
  document.addEventListener('submit', (e) => {
    const form = e.target;
    if (!(form instanceof HTMLFormElement)) return;
    const act = form.action || '';
    if (act.includes('/arrive')) {
      sendCurrentGps('action_stamp', 'Terima / Proses Tugas', false, true);
    } else if (act.includes('/complete')) {
      sendCurrentGps('action_stamp', 'Selesai Tugas', false, true);
    } else if (act.includes('/modem-visit')) {
      sendCurrentGps('action_stamp', 'Update Ambil Modem', false, true);
    }
  });
}

function initTechMagicNavAndQuickReport() {
  const nav = document.querySelector('[data-magic-nav]');
  if (!nav) return;

  const items = nav.querySelectorAll('.vr-magic-item');
  const setActiveIdx = (idx) => {
    nav.style.setProperty('--idx', String(idx));
    items.forEach((li) => {
      li.classList.toggle('is-active', Number(li.dataset.magicIdx) === Number(idx));
    });
  };
  const savedIdx = Number(nav.style.getPropertyValue('--idx') || 0);

  // Animasi lengkungan meluncur langsung saat diketuk
  items.forEach((li) => {
    li.addEventListener('click', () => {
      setActiveIdx(Number(li.dataset.magicIdx || 0));
    });
  });

  // Modal Lapor Cepat Tugas (Pilih Tugas -> Foto Kamera Opsional + Keterangan)
  const openBtn = nav.querySelector('[data-open-quick-report]');
  const dlg = document.getElementById('dlg-quick-report');
  const loadEl = document.getElementById('vr-qr-loading');
  const emptyEl = document.getElementById('vr-qr-empty');
  const form = document.getElementById('vr-qr-form');
  const listEl = document.getElementById('vr-qr-task-list');
  const notesEl = document.getElementById('vr-qr-notes');
  const photoEl = document.getElementById('vr-qr-photo');

  const esc = (s) => String(s ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll('"', '&quot;');

  if (dlg) {
    dlg.addEventListener('close', () => setActiveIdx(savedIdx));
  }

  if (openBtn && dlg && form && listEl) {
    openBtn.addEventListener('click', async () => {
      if (loadEl) loadEl.classList.remove('hidden');
      if (emptyEl) emptyEl.classList.add('hidden');
      form.classList.add('hidden');
      if (notesEl) notesEl.value = '';
      if (photoEl) photoEl.value = '';
      dlg.showModal();

      try {
        const res = await fetch('/ops/logbook/active-tasks', {
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
        });
        const data = await res.json();
        const tasks = data.tasks || [];
        if (loadEl) loadEl.classList.add('hidden');

        if (!tasks.length) {
          if (emptyEl) emptyEl.classList.remove('hidden');
          return;
        }

        listEl.innerHTML = tasks.map((t, i) => `
          <label class="flex items-start gap-2.5 min-h-[44px] px-3 py-2 rounded-xl border border-slate-200 dark:border-slate-700 has-[:checked]:border-[#052659] has-[:checked]:bg-sky-50/70 dark:has-[:checked]:border-sky-400 dark:has-[:checked]:bg-sky-950/40 cursor-pointer transition">
            <input type="radio" name="qr_task_id" value="${t.id}" ${i === 0 ? 'checked' : ''} class="mt-0.5 text-[#052659] focus:ring-[#052659]">
            <span class="min-w-0 flex-1">
              <span class="block font-bold text-slate-900 dark:text-white truncate">${esc(t.customer_name)}</span>
              <span class="block text-[11px] text-slate-500">${esc(t.sub_type || t.job_type)}${t.area_name ? ' · ' + esc(t.area_name) : ''} · ${t.status === 'in_progress' ? 'Proses' : 'Baru'}</span>
            </span>
          </label>
        `).join('');

        form.action = `/ops/logbook/${tasks[0].id}/complete`;
        form.classList.remove('hidden');
      } catch {
        if (loadEl) loadEl.textContent = 'Gagal memuat tugas aktif.';
      }
    });

    listEl.addEventListener('change', (e) => {
      const r = e.target.closest('input[name="qr_task_id"]');
      if (r) form.action = `/ops/logbook/${r.value}/complete`;
    });
  }
}
