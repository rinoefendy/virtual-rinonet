/* RinoNet Floating Top-Right Add-to-Home-Screen (Install Aplikasi) Popover */
(function () {
    var scriptEl = document.currentScript;
    var appName = (scriptEl && scriptEl.getAttribute('data-app-name')) || 'Budgeting RinoNet';
    var appDesc = (scriptEl && scriptEl.getAttribute('data-app-desc')) || 'Buka 1 ketuk seperti aplikasi langsung dari Layar Utama HP.';
    var iconUrl = (scriptEl && scriptEl.getAttribute('data-icon')) || '/favicon/favicon-96x96.png?v=1';
    var swUrl = (scriptEl && scriptEl.getAttribute('data-sw')) || '/sw.js';
    var storeKey = 'rinonet_a2hs_dismiss_' + location.host;

    if ('serviceWorker' in navigator && swUrl) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register(swUrl).catch(function () {});
        });
    }

    var isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
    if (isStandalone) return;

    var dismissedUntil = parseInt(localStorage.getItem(storeKey) || '0', 10);
    if (dismissedUntil > Date.now()) return;

    var ua = navigator.userAgent || '';
    var isIOS = /iPhone|iPad|iPod/i.test(ua) && !window.MSStream;
    var isMobile = /Android|iPhone|iPad|iPod/i.test(ua);
    if (!isMobile) return;
    var deferredPrompt = null;

    var style = document.createElement('style');
    style.textContent =
        '@keyframes rnA2hsPop{0%{opacity:0;transform:translate(22px,-16px) scale(.86)}100%{opacity:1;transform:translate(0,0) scale(1)}}' +
        '@keyframes rnA2hsGlow{0%,100%{box-shadow:0 0 0 0 rgba(193,232,255,.55)}50%{box-shadow:0 0 0 7px rgba(193,232,255,0)}}' +
        '#rn-a2hs-bg{position:fixed;inset:0;z-index:9955;background:rgba(2,16,36,.36);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);display:none}' +
        '#rn-a2hs-box{position:fixed;top:max(14px,env(safe-area-inset-top));right:14px;z-index:9960;width:min(325px,calc(100vw - 28px));display:none;' +
        'background:linear-gradient(155deg,#021024 0%,#052659 100%);color:#f0f7ff;border-radius:20px;border:1px solid rgba(193,232,255,.35);' +
        'border-top:3px solid #C1E8FF;box-shadow:0 20px 44px rgba(2,16,36,.58),0 4px 12px rgba(0,0,0,.25);padding:15px 16px 14px;transform-origin:top right;font-family:inherit}' +
        '#rn-a2hs-box.is-open{display:block;animation:rnA2hsPop .38s cubic-bezier(.22,1.28,.36,1) forwards}' +
        '#rn-a2hs-btn.is-pulse{animation:rnA2hsGlow 2.1s ease-in-out infinite}' +
        '@media(prefers-reduced-motion:reduce){#rn-a2hs-box.is-open,#rn-a2hs-btn.is-pulse{animation:none!important}}';
    document.head.appendChild(style);

    function mountUI() {
        if (document.getElementById('rn-a2hs-box')) return;
        var bg = document.createElement('div');
        bg.id = 'rn-a2hs-bg';

        var box = document.createElement('div');
        box.id = 'rn-a2hs-box';
        box.setAttribute('role', 'dialog');
        box.setAttribute('aria-label', 'Pasang ' + appName);

        var top = document.createElement('div');
        top.style.cssText = 'display:flex;align-items:flex-start;gap:11px;';

        var img = document.createElement('img');
        img.src = iconUrl;
        img.alt = appName;
        img.style.cssText = 'width:40px;height:40px;border-radius:12px;background:#021024;padding:2px;flex-shrink:0;box-shadow:0 3px 8px rgba(0,0,0,.32);';

        var info = document.createElement('div');
        info.style.cssText = 'min-width:0;flex:1;';

        var tag = document.createElement('span');
        tag.style.cssText = 'display:inline-block;padding:2px 8px;border-radius:999px;background:rgba(193,232,255,.18);color:#C1E8FF;font-size:9.5px;font-weight:800;letter-spacing:.05em;text-transform:uppercase;';
        tag.textContent = 'Saran Aplikasi';

        var title = document.createElement('p');
        title.style.cssText = 'margin:4px 0 0;font-size:13.5px;font-weight:800;color:#fff;line-height:1.25;';
        title.textContent = 'Pasang ' + appName + ' di HP';

        var desc = document.createElement('p');
        desc.id = 'rn-a2hs-desc';
        desc.style.cssText = 'margin:4px 0 0;font-size:11.5px;color:#dbeafe;line-height:1.4;';
        desc.textContent = appDesc;

        info.appendChild(tag);
        info.appendChild(title);
        info.appendChild(desc);

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.setAttribute('aria-label', 'Tutup saran pasang');
        closeBtn.style.cssText = 'width:30px;height:30px;border-radius:50%;border:0;background:rgba(255,255,255,.12);color:#e0f2fe;font-size:16px;font-weight:800;cursor:pointer;flex-shrink:0;line-height:1;';
        closeBtn.textContent = '\u00D7';

        top.appendChild(img);
        top.appendChild(info);
        top.appendChild(closeBtn);

        var actions = document.createElement('div');
        actions.style.cssText = 'display:flex;align-items:center;gap:8px;margin-top:12px;';

        var installBtn = document.createElement('button');
        installBtn.id = 'rn-a2hs-btn';
        installBtn.type = 'button';
        installBtn.className = 'is-pulse';
        installBtn.style.cssText = 'display:none;flex:1;min-height:40px;border:0;border-radius:12px;background:#C1E8FF;color:#021024;font-size:12.5px;font-weight:800;padding:9px 14px;cursor:pointer;justify-content:center;align-items:center;';
        installBtn.textContent = 'Pasang Sekarang';

        var laterBtn = document.createElement('button');
        laterBtn.type = 'button';
        laterBtn.style.cssText = 'min-height:40px;border:1px solid rgba(193,232,255,.32);border-radius:12px;background:rgba(255,255,255,.08);color:#e0f2fe;font-size:11.5px;font-weight:700;padding:8px 14px;cursor:pointer;';
        laterBtn.textContent = 'Nanti';

        actions.appendChild(installBtn);
        actions.appendChild(laterBtn);
        box.appendChild(top);
        box.appendChild(actions);

        document.body.appendChild(bg);
        document.body.appendChild(box);

        function close(remember) {
            box.classList.remove('is-open');
            bg.style.display = 'none';
            if (remember) {
                localStorage.setItem(storeKey, String(Date.now() + 3 * 24 * 60 * 60 * 1000));
            }
        }
        bg.addEventListener('click', function () { close(true); });
        closeBtn.addEventListener('click', function () { close(true); });
        laterBtn.addEventListener('click', function () { close(true); });

        installBtn.addEventListener('click', async function () {
            if (!deferredPrompt) return;
            deferredPrompt.prompt();
            var choice = await deferredPrompt.userChoice;
            deferredPrompt = null;
            if (choice && choice.outcome === 'accepted') close(false);
        });
    }

    function openPopover(showInstallBtn, customDesc) {
        mountUI();
        var bg = document.getElementById('rn-a2hs-bg');
        var box = document.getElementById('rn-a2hs-box');
        var btn = document.getElementById('rn-a2hs-btn');
        var desc = document.getElementById('rn-a2hs-desc');
        if (customDesc && desc) desc.textContent = customDesc;
        if (btn) btn.style.display = showInstallBtn ? 'inline-flex' : 'none';
        if (bg) bg.style.display = 'block';
        if (box) box.classList.add('is-open');
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
        setTimeout(function () { openPopover(true); }, 700);
    });

    window.addEventListener('appinstalled', function () {
        var bg = document.getElementById('rn-a2hs-bg');
        var box = document.getElementById('rn-a2hs-box');
        if (box) box.classList.remove('is-open');
        if (bg) bg.style.display = 'none';
    });

    if (isIOS && isMobile) {
        window.addEventListener('DOMContentLoaded', function () {
            setTimeout(function () {
                openPopover(false, 'Ketuk ikon Bagikan (\u2B06\uFE0F) di bawah Safari lalu pilih "Tambahkan ke Layar Utama" untuk membuka 1 ketuk seperti aplikasi.');
            }, 750);
        });
    }
})();
