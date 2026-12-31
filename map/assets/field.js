/**
 * NFC Event Tag Scoring - Field panel (نصب/تأیید/جمع‌آوری)
 * - انتخاب طبقه ← بخش ← نقطه، و افزودن سریع طبقه/بخش بدون از دست رفتن عکس‌های انتخاب‌شده
 * - فشرده‌سازی عکس‌ها در مرورگر (حداکثر ۱۶۰۰ پیکسل + تصویر کوچک ۴۰۰ پیکسل) پیش از ارسال
 */
document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    function esc(t) {
        const d = document.createElement('div');
        d.textContent = t == null ? '' : String(t);
        return d.innerHTML;
    }

    /* ------------------------------------------------------------------
       ۱. فشرده‌سازی عکس‌ها
       ------------------------------------------------------------------ */
    function loadImage(file) {
        if (window.createImageBitmap) {
            return createImageBitmap(file, { imageOrientation: 'from-image' }).catch(function () {
                return createImageBitmap(file);
            });
        }
        return new Promise(function (resolve, reject) {
            const img = new Image();
            img.onload = function () { resolve(img); };
            img.onerror = reject;
            img.src = URL.createObjectURL(file);
        });
    }

    function resizeToBlob(src, maxSide, quality) {
        const w = src.width;
        const h = src.height;
        const scale = Math.min(1, maxSide / Math.max(w, h));
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(w * scale));
        canvas.height = Math.max(1, Math.round(h * scale));
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(src, 0, 0, canvas.width, canvas.height);
        return new Promise(function (resolve, reject) {
            canvas.toBlob(function (b) { b ? resolve(b) : reject(new Error('toBlob')); }, 'image/jpeg', quality);
        });
    }

    document.querySelectorAll('.js-photo-input').forEach(function (input) {
        const picker = input.closest('.field-photo-picker');
        const preview = picker ? picker.querySelector('.js-photo-preview') : null;
        input.addEventListener('change', function () {
            input._compressed = null;
            const file = input.files && input.files[0];
            if (!file) return;
            if (preview) {
                preview.classList.add('is-loading');
                preview.textContent = '…';
            }
            input._pending = loadImage(file)
                .then(function (img) {
                    return Promise.all([resizeToBlob(img, 1600, 0.82), resizeToBlob(img, 400, 0.75)]);
                })
                .then(function (blobs) {
                    input._compressed = { main: blobs[0], thumb: blobs[1] };
                    if (preview) {
                        preview.classList.remove('is-loading');
                        preview.innerHTML = '';
                        const im = document.createElement('img');
                        im.src = URL.createObjectURL(blobs[1]);
                        im.alt = '';
                        preview.appendChild(im);
                    }
                })
                .catch(function () {
                    // مرورگر قدیمی: فایل اصلی ارسال می‌شود و سرور تصویر کوچک را می‌سازد
                    input._compressed = null;
                    if (preview) {
                        preview.classList.remove('is-loading');
                        preview.textContent = '✓';
                    }
                });
        });
    });

    /* ------------------------------------------------------------------
       ۲. ارسال فرم‌های دارای عکس با fetch (عکس فشرده‌شده جایگزین فایل اصلی می‌شود)
       ------------------------------------------------------------------ */
    document.querySelectorAll('.js-photo-form').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.sending === '1') {
                e.preventDefault();
                return;
            }
            if (form.classList.contains('js-place-form') && !validatePlaceForm(form)) {
                e.preventDefault();
                return;
            }
            if (!window.fetch || !window.FormData) return; // ارسال عادی
            e.preventDefault();
            form.dataset.sending = '1';
            const btn = form.querySelector('button[type=submit]');
            const btnText = btn ? btn.innerHTML : '';
            const offline = window.NfcOffline && window.NfcOffline.canQueue(form.action) ? window.NfcOffline : null;
            const op = offline ? offline.newId() : '';
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = 'در حال ارسال...';
            }
            const inputs = Array.prototype.slice.call(form.querySelectorAll('.js-photo-input'));
            Promise.all(inputs.map(function (i) { return i._pending || Promise.resolve(); }))
                .then(function () {
                    const fd = new FormData(form);
                    inputs.forEach(function (i) {
                        if (i._compressed) {
                            fd.delete(i.name);
                            fd.append(i.name, i._compressed.main, i.name + '.jpg');
                            fd.append(i.name + '_thumb', i._compressed.thumb, i.name + '_thumb.jpg');
                        } else if (!i.files || !i.files.length) {
                            fd.delete(i.name);
                        }
                    });
                    // با این هدر، سرور به‌جای انتقال، آدرس صفحه بعد را در JSON برمی‌گرداند تا پیام نتیجه گم نشود
                    const headers = { 'X-Requested-With': 'fetch' };
                    if (offline) {
                        headers['X-Offline-Op'] = op;
                        headers['X-Offline-First'] = '1';
                    }
                    return fetch(form.action, { method: 'POST', body: fd, credentials: 'same-origin', headers: headers }).catch(function (netErr) {
                        if (!offline) throw netErr;
                        // اینترنت قطع است: محل و عکس‌ها روی گوشی می‌مانند و بعداً فرستاده می‌شوند
                        return offline.queue(form.action, fd, op).then(function () { return null; });
                    });
                })
                .then(function (res) {
                    if (res === null) {
                        if (btn) btn.textContent = '✓ روی گوشی ذخیره شد';
                        return null;
                    }
                    return res.json().then(function (data) {
                        if (data.redirect) {
                            window.location.href = data.redirect;
                            return;
                        }
                        // فرم منقضی‌شده: توکن تازه جایگزین می‌شود و عکس‌ها انتخاب‌شده می‌مانند
                        const token = form.querySelector('input[name=csrf_token]');
                        if (data.csrf && token) token.value = data.csrf;
                        const err = new Error(data.error || '');
                        err.userMessage = data.error;
                        throw err;
                    });
                })
                .catch(function (err) {
                    form.dataset.sending = '';
                    if (btn) {
                        btn.disabled = false;
                        btn.innerHTML = btnText;
                    }
                    window.NfcDialog.alert(err && err.userMessage ? err.userMessage : 'ارسال انجام نشد. اتصال اینترنت را بررسی کنید و دوباره تلاش کنید (عکس‌ها هنوز انتخاب‌شده هستند).');
                });
        });
    });

    /* ------------------------------------------------------------------
       ۲.۱. جستجو در نقشه بخشی، کپی لینک و رایت تکی NFC (تعویض تگ)
       ------------------------------------------------------------------ */
    const search = document.querySelector('.js-tag-search');
    if (search) {
        const norm = function (s) {
            return String(s || '').replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/\u200c/g, ' ').toLowerCase().trim();
        };
        const items = Array.prototype.slice.call(document.querySelectorAll('.js-search-item'));
        search.addEventListener('input', function () {
            const q = norm(search.value);
            items.forEach(function (it) {
                it.style.display = (!q || norm(it.getAttribute('data-search')).indexOf(q) !== -1) ? '' : 'none';
            });
            document.querySelectorAll('.field-zone, .field-floor').forEach(function (box) {
                const any = Array.prototype.some.call(box.querySelectorAll('.js-search-item'), function (it) { return it.style.display !== 'none'; });
                box.style.display = any ? '' : 'none';
            });
        });
    }

    document.querySelectorAll('.btn-copy').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const text = btn.getAttribute('data-text');
            const done = function () {
                const old = btn.textContent;
                btn.textContent = 'کپی شد!';
                setTimeout(function () { btn.textContent = old; }, 1800);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function () { window.NfcDialog.prompt('لینک را کپی کنید:', text); });
            } else {
                window.NfcDialog.prompt('لینک را کپی کنید:', text);
            }
        });
    });

    const writeOne = document.querySelector('.js-nfc-write-one');
    if (writeOne && 'NDEFReader' in window) {
        writeOne.style.display = '';
        const st = document.querySelector('.js-nfc-write-status');
        writeOne.addEventListener('click', function () {
            if (st) st.textContent = 'گوشی را به تگ نو نزدیک کنید...';
            new NDEFReader().write({ records: [{ recordType: 'url', data: writeOne.getAttribute('data-url') }] })
                .then(function () {
                    if (st) st.textContent = 'رایت شد. تگ نو را در همین نقطه نصب کنید، لمسش کنید و «تأیید» را بزنید.';
                    if (navigator.vibrate) navigator.vibrate(120);
                })
                .catch(function (err) {
                    if (st) st.textContent = '✕ رایت ناموفق بود: ' + (err && err.message ? err.message : '');
                });
        });
    }

    /* ------------------------------------------------------------------
       ۳. انتخاب طبقه ← بخش ← نقطه
       ------------------------------------------------------------------ */
    const placeForm = document.querySelector('.js-place-form');
    if (!placeForm) return;

    let data;
    try {
        data = JSON.parse(placeForm.getAttribute('data-structure') || '{}');
    } catch (err) {
        data = { floors: [], zones: [], spots: [] };
    }
    data.floors = data.floors || [];
    data.zones = data.zones || [];
    data.spots = data.spots || [];

    const floorSel = placeForm.querySelector('.js-floor');
    const zoneSel = placeForm.querySelector('.js-zone');
    const spotList = placeForm.querySelector('.js-spot-list');
    const newRadio = placeForm.querySelector('.js-spot-new-radio');
    const newFields = placeForm.querySelector('.js-new-spot-fields');
    const csrf = placeForm.querySelector('input[name=csrf_token]').value;

    function fillFloors(selectId) {
        floorSel.innerHTML = data.floors.length ? '' : '<option value="">— ابتدا یک طبقه اضافه کنید —</option>';
        data.floors.forEach(function (f) {
            const o = document.createElement('option');
            o.value = f.id;
            o.textContent = f.name;
            floorSel.appendChild(o);
        });
        if (selectId) floorSel.value = String(selectId);
    }

    function fillZones(selectId) {
        const fid = parseInt(floorSel.value, 10) || 0;
        const zones = data.zones.filter(function (z) { return z.floor_id === fid; });
        zoneSel.innerHTML = zones.length ? '' : '<option value="">— برای این طبقه یک بخش اضافه کنید —</option>';
        zones.forEach(function (z) {
            const o = document.createElement('option');
            o.value = z.id;
            o.textContent = z.name;
            zoneSel.appendChild(o);
        });
        if (selectId) zoneSel.value = String(selectId);
    }

    function renderSpots() {
        const zid = parseInt(zoneSel.value, 10) || 0;
        const spots = data.spots.filter(function (s) { return s.zone_id === zid; });
        let html = '';
        spots.forEach(function (s) {
            const disabled = !!s.occupied_by;
            html += '<label class="field-spot-card' + (disabled ? ' is-occupied' : '') + (s.is_current ? ' is-current' : '') + '">' +
                '<input type="radio" name="spot_id" value="' + s.id + '"' + (disabled ? ' disabled' : '') + (s.is_current ? ' checked' : '') + '>' +
                '<span class="field-spot-thumb">' + (s.thumb ? '<img src="' + esc(s.thumb) + '" alt="" loading="lazy">' : '●') + '</span>' +
                '<span class="field-spot-info"><strong>' + esc(s.name) + '</strong>' +
                (s.desc ? '<small>' + esc(s.desc) + '</small>' : '') +
                (disabled ? '<small class="text-danger">تگ «' + esc(s.occupied_by) + '» اینجا نصب است</small>' : '') +
                (s.is_current ? '<small class="text-primary">محل فعلی همین تگ</small>' : '') +
                '</span></label>';
        });
        spotList.innerHTML = html || '<p class="text-muted" style="font-size: 0.85rem;">در این بخش هنوز نقطه‌ای ثبت نشده است.</p>';
        const anyFree = spots.some(function (s) { return !s.occupied_by; });
        if (!spots.length || !anyFree) {
            newRadio.checked = true;
        } else if (newRadio.checked && spots.some(function (s) { return s.is_current; })) {
            newRadio.checked = false;
        }
        toggleNewFields();
    }

    function toggleNewFields() {
        newFields.style.display = newRadio.checked ? '' : 'none';
    }

    placeForm.addEventListener('change', function (e) {
        if (e.target === floorSel) {
            fillZones();
            renderSpots();
        } else if (e.target === zoneSel) {
            renderSpots();
        } else if (e.target.name === 'spot_id') {
            toggleNewFields();
        }
    });

    function validatePlaceForm(form) {
        if (!zoneSel.value) {
            window.NfcDialog.alert('طبقه و بخش محل نصب را انتخاب کنید.');
            return false;
        }
        if (!form.querySelector('input[name=spot_id]:checked')) {
            window.NfcDialog.alert('یک نقطه موجود یا «نقطه جدید» را انتخاب کنید.');
            return false;
        }
        return true;
    }

    function postJson(url, fields) {
        const fd = new FormData();
        fd.append('csrf_token', csrf);
        Object.keys(fields).forEach(function (k) { fd.append(k, fields[k]); });
        return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
    }

    placeForm.querySelector('.js-add-floor').addEventListener('click', function () {
        window.NfcDialog.prompt('نام طبقه جدید (مثلاً: همکف، طبقه ۲، زیرزمین):').then(function (name) {
            if (!name || !name.trim()) return;
            postJson(placeForm.getAttribute('data-floor-url'), { name: name.trim() }).then(function (res) {
                if (!res.success) { window.NfcDialog.alert(res.message || 'خطا'); return; }
                data.floors.push({ id: res.id, name: res.name });
                fillFloors(res.id);
                fillZones();
                renderSpots();
                showPlan();
            }).catch(function () { window.NfcDialog.alert('خطا در ارتباط با سرور.'); });
        });
    });

    placeForm.querySelector('.js-add-zone').addEventListener('click', function () {
        const fid = parseInt(floorSel.value, 10) || 0;
        if (!fid) { window.NfcDialog.alert('ابتدا طبقه را انتخاب یا اضافه کنید.'); return; }
        window.NfcDialog.prompt('نام بخش جدید در این طبقه (مثلاً: لابی، رستوران، راهروی غربی):').then(function (name) {
            if (!name || !name.trim()) return;
            postJson(placeForm.getAttribute('data-zone-url'), { name: name.trim(), floor_id: fid }).then(function (res) {
                if (!res.success) { window.NfcDialog.alert(res.message || 'خطا'); return; }
                data.zones.push({ id: res.id, floor_id: fid, name: res.name });
                fillZones(res.id);
                renderSpots();
            }).catch(function () { window.NfcDialog.alert('خطا در ارتباط با سرور.'); });
        });
    });

    // انتخاب محل نقطه روی پلان طبقه (در صورت وجود پلان یا کروکی)
    const planWrap = placeForm.querySelector('.js-plan-picker');
    const planBox = placeForm.querySelector('.js-plan-box');
    const planX = placeForm.querySelector('.js-plan-x');
    const planY = placeForm.querySelector('.js-plan-y');
    const planClear = placeForm.querySelector('.js-plan-clear');
    let planFloorId = null;

    function setPlanMarker(x, y) {
        if (!planBox) return;
        let m = planBox.querySelector('.plan-pin-current');
        if (x === null) {
            if (m) m.remove();
            planX.value = '';
            planY.value = '';
            if (planClear) planClear.style.display = 'none';
            return;
        }
        if (!m) {
            m = document.createElement('span');
            m.className = 'plan-pin plan-pin-current';
            planBox.appendChild(m);
        }
        m.style.left = x + '%';
        m.style.top = y + '%';
        planX.value = x.toFixed(3);
        planY.value = y.toFixed(3);
        if (planClear) planClear.style.display = '';
    }

    function showPlan() {
        if (!planWrap) return;
        const fid = parseInt(floorSel.value, 10) || 0;
        const floor = data.floors.filter(function (f) { return f.id === fid; })[0];
        if (!floor || !floor.plan) {
            planWrap.style.display = 'none';
            planFloorId = null;
            setPlanMarker(null);
            return;
        }
        if (planFloorId !== fid) {
            planBox.innerHTML = floor.plan;
            planFloorId = fid;
            // پین سایر نقطه‌های این طبقه برای جهت‌یابی
            const zoneIds = data.zones.filter(function (z) { return z.floor_id === fid; }).map(function (z) { return z.id; });
            data.spots.forEach(function (sp) {
                if (zoneIds.indexOf(sp.zone_id) === -1 || sp.px === null) return;
                const o = document.createElement('span');
                o.className = 'plan-pin plan-pin-empty';
                o.style.left = sp.px + '%';
                o.style.top = sp.py + '%';
                o.title = sp.name;
                planBox.appendChild(o);
            });
        }
        planWrap.style.display = '';
        prefillPlanFromSpot();
    }

    function prefillPlanFromSpot() {
        if (!planWrap || planWrap.style.display === 'none') return;
        const checked = placeForm.querySelector('input[name=spot_id]:checked');
        const sp = checked && checked.value !== 'new' ? data.spots.filter(function (s) { return String(s.id) === checked.value; })[0] : null;
        if (sp && sp.px !== null) {
            setPlanMarker(sp.px, sp.py);
        } else {
            setPlanMarker(null);
        }
    }

    if (planBox) {
        planBox.addEventListener('click', function (e) {
            const r = planBox.getBoundingClientRect();
            const x = Math.max(0, Math.min(100, (e.clientX - r.left) / r.width * 100));
            const y = Math.max(0, Math.min(100, (e.clientY - r.top) / r.height * 100));
            setPlanMarker(x, y);
        });
    }
    if (planClear) planClear.addEventListener('click', function () { setPlanMarker(null); });

    placeForm.addEventListener('change', function (e) {
        if (e.target === floorSel) {
            showPlan();
        } else if (e.target.name === 'spot_id') {
            prefillPlanFromSpot();
        }
    });

    // مقداردهی اولیه: طبقه/بخش فعلی تگ، یا آخرین انتخاب این گوشی (برای نصب پشت‌سرهم در یک بخش)
    let initFloor = parseInt(placeForm.getAttribute('data-current-floor'), 10) || 0;
    let initZone = parseInt(placeForm.getAttribute('data-current-zone'), 10) || 0;
    if (!initZone) {
        try {
            const last = JSON.parse(localStorage.getItem('nfcFieldLastZone') || 'null');
            if (last && data.zones.some(function (z) { return z.id === last.zone; })) {
                initFloor = last.floor;
                initZone = last.zone;
            }
        } catch (err) { /* localStorage در دسترس نیست */ }
    }
    fillFloors(initFloor || (data.floors[0] && data.floors[0].id));
    fillZones(initZone);
    renderSpots();
    showPlan();

    placeForm.addEventListener('submit', function () {
        try {
            localStorage.setItem('nfcFieldLastZone', JSON.stringify({ floor: parseInt(floorSel.value, 10) || 0, zone: parseInt(zoneSel.value, 10) || 0 }));
        } catch (err) { /* بی‌اهمیت */ }
    });
});
