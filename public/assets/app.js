'use strict';

// ============================================================
// SURAT AL-FATIHAH & PRESET TAGS
// ============================================================
const AL_FATIHAH = [
    { idx: 1, num: '١', arab: 'بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيْمِ', latin: 'Bismillāhir-raḥmānir-raḥīm', arti: 'Dengan nama Allah Yang Maha Pengasih, Maha Penyayang.' },
    { idx: 2, num: '٢', arab: 'اَلْحَمْدُ لِلّٰهِ رَبِّ الْعٰلَمِيْنَۙ', latin: 'Al-ḥamdu lillāhi rabbil-‘ālamīn', arti: 'Segala puji bagi Allah, Tuhan seluruh alam.' },
    { idx: 3, num: '٣', arab: 'الرَّحْمٰنِ الرَّحِيْمِۙ', latin: 'Ar-raḥmānir-raḥīm', arti: 'Yang Maha Pengasih, Maha Penyayang.' },
    { idx: 4, num: '٤', arab: 'مٰلِكِ يَوْمِ الدِّيْنِۗ', latin: 'Māliki yaumid-dīn', arti: 'Pemilik hari pembalasan.' },
    { idx: 5, num: '٥', arab: 'اِيَّاكَ نَعْبُدُ وَاِيَّاكَ نَسْتَعِيْنُۗ', latin: 'Iyyāka na‘budu wa iyyāka nasta‘īn', arti: 'Hanya kepada Engkaulah kami menyembah dan hanya kepada Engkaulah kami mohon pertolongan.' },
    { idx: 6, num: '٦', arab: 'اِهْدِنَا الصِّرَاطَ الْمُسْتَقِيْمَۙ', latin: 'Ihdinaṣ-ṣirāṭal-mustaqīm', arti: 'Tunjukilah kami jalan yang lurus.' },
    { idx: 7, num: '٧', arab: 'صِرَاطَ الَّذِيْنَ اَنْعَمْتَ عَلَيْهِمْ ەۙ غَيْرِ الْمَغْضُوْبِ عَلَيْهِمْ وَلَا الضَّاۤلِّيْنَ', latin: 'Ṣirāṭallażīna an‘amta ‘alaihim gairil-magḍūbi ‘alaihim wa laḍ-ḍāllīn', arti: '(yaitu) jalan orang-orang yang telah Engkau beri nikmat kepadanya; bukan (jalan) mereka yang dimurkai, dan bukan (pula jalan) mereka yang sesat.' },
];

const TAJWID_TAGS = [
    'Makhraj Huruf',
    'Mad / Panjang-Pendek',
    'Tasydid',
    'Tafkhim/Tarqiq',
    'Waqaf/Nafas',
    'Kelancaran',
];

// ============================================================
// GLOBAL STATE
// ============================================================
const app = {
    user: null,
    csrfToken: '',
    settings: null,
    adminSettings: null,
    defaultPasswordWarning: false,
    view: '',
    dashboard: null,
    recordings: [],
    rombels: [],
    users: [],
    studentsSimple: [],
    selectedRecId: null,
    filters: { status: 'semua', kelas: '', program: '', rombel_id: '', q: '' },
    userFilters: { role: '', kelas: '', program: '', rombel_id: '', q: '' },
    mgmtTab: 'users',
    showLatin: true,
    showTranslation: true,
    selectedExamMode: 'bin_nazhar',
    isRecordingLive: false,
    ayahDraft: {},
    scoreDraft: { tajwid: 80, makhraj: 80, kelancaran: 80, fashahah: 80, general_notes: '' },
    openVideoIds: {},
};

const MENUS_BY_ROLE = {
    santri: [
        { id: 'rekam', label: 'Rekam Bacaan Al-Fatihah', icon: 'video', subtitle: 'Rekam video langsung atau unggah file bacaan Surat Al-Fatihah' },
        { id: 'laporan', label: 'Laporan Individu', icon: 'file-text', subtitle: 'Riwayat rekaman dan evaluasi per ayat dari Ustadz/Ustadzah' },
    ],
    penilai: [
        { id: 'hasil_rekaman', label: 'Hasil Rekaman', icon: 'film', subtitle: 'Daftar video rekaman bacaan santri sesuai binaan Anda' },
        { id: 'penilaian', label: 'Penilaian (Skor & Catatan)', icon: 'award', subtitle: 'Putar video dan berikan rubrik skor serta catatan per ayat' },
    ],
    admin: [
        { id: 'dashboard', label: 'Dashboard Ringkasan', icon: 'layout-dashboard', subtitle: 'Statistik dan ikhtisar asesmen bacaan Al-Fatihah' },
        { id: 'rekam', label: 'Rekam Bacaan Al-Fatihah', icon: 'video', subtitle: 'Rekam video langsung atau unggah file bacaan atas nama santri' },
        { id: 'hasil_rekaman', label: 'Hasil Rekaman', icon: 'film', subtitle: 'Daftar seluruh video rekaman bacaan santri' },
        { id: 'penilaian', label: 'Penilaian (Skor & Catatan)', icon: 'award', subtitle: 'Putar video dan berikan rubrik skor serta catatan per ayat' },
        { id: 'laporan', label: 'Laporan Individu', icon: 'file-text', subtitle: 'Rekap laporan dan evaluasi per ayat seluruh santri' },
        { id: 'manajemen', label: 'Manajemen Pengguna & Rombel', icon: 'users', subtitle: 'Kelola santri, penilai, kholaqoh A/B/C, rombel, dan program' },
        { id: 'pengaturan', label: 'Pengaturan Sistem', icon: 'settings', subtitle: 'Profil lembaga, bobot rubrik, mode ujian, dan Google Drive Edu' },
    ],
};

// ============================================================
// HELPERS
// ============================================================
function esc(val) {
    return String(val ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function fmtDur(sec) {
    const s = Math.max(0, Math.floor(Number(sec) || 0));
    return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
}

function fmtSize(bytes) {
    const b = Number(bytes) || 0;
    if (b >= 1048576) return (b / 1048576).toFixed(1) + ' MB';
    if (b >= 1024) return Math.round(b / 1024) + ' KB';
    return b + ' B';
}

function studentMeta(r) {
    const parts = [];
    if (r.kelas) parts.push('Kholaqoh ' + r.kelas);
    if (r.rombel_name) parts.push(r.rombel_name);
    if (r.program) parts.push(r.program);
    if (r.gender === 'L') parts.push('Putra');
    else if (r.gender === 'P') parts.push('Putri');
    return parts.join(' · ');
}

function roleLabel(role) {
    if (role === 'santri') return 'Santri / Murid';
    if (role === 'penilai') return 'Ustadz / Penilai';
    return 'Admin / Pimpinan';
}

function getPredikat(score) {
    if (score >= 90) return 'Mumtaz (Sangat Baik)';
    if (score >= 80) return 'Jayyid Jiddan (Baik Sekali)';
    if (score >= 70) return 'Jayyid (Baik)';
    if (score >= 60) return 'Maqbul (Cukup)';
    return 'Perlu Bimbingan';
}

function calcWeightedScore(scores, s) {
    const wt = Number(s?.weight_tajwid ?? 25);
    const wm = Number(s?.weight_makhraj ?? 25);
    const wk = Number(s?.weight_kelancaran ?? 25);
    const wf = Number(s?.weight_fashahah ?? 25);
    const sum = wt + wm + wk + wf || 100;
    return Math.round((scores.tajwid * wt + scores.makhraj * wm + scores.kelancaran * wk + scores.fashahah * wf) / sum);
}

function showToast(message, type = 'info') {
    const container = document.getElementById('toastContainer');
    if (!container) return;
    const el = document.createElement('div');
    const colors = {
        success: 'bg-emerald-800 text-white border-emerald-600',
        error: 'bg-rose-700 text-white border-rose-500',
        info: 'bg-slate-800 text-white border-slate-600',
    };
    el.className = `pointer-events-auto max-w-sm px-4 py-3 rounded-xl border shadow-lg text-xs font-medium fade-in flex items-center gap-2 ${colors[type] || colors.info}`;
    el.textContent = message;
    container.appendChild(el);
    setTimeout(() => {
        el.style.opacity = '0';
        el.style.transition = 'opacity 0.25s';
        setTimeout(() => el.remove(), 260);
    }, 3400);
}

function openModal(title, html, maxWidthClass = 'max-w-md') {
    const card = document.getElementById('modalCard');
    card.className = `bg-white rounded-2xl shadow-xl ${maxWidthClass} w-full p-6 fade-in my-8`;
    document.getElementById('modalTitle').textContent = title;
    document.getElementById('modalBody').innerHTML = html;
    const modal = document.getElementById('customModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    lucide.createIcons();
}

function closeModal() {
    const modal = document.getElementById('customModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}

function confirmModal(title, message, onConfirm) {
    openModal(title, `
        <p class="text-sm text-slate-600 mb-5">${esc(message)}</p>
        <div class="flex justify-end gap-2">
            <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold">Batal</button>
            <button type="button" id="btnConfirmModalYes" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold">Ya, Lanjutkan</button>
        </div>
    `);
    document.getElementById('btnConfirmModalYes').onclick = async () => {
        closeModal();
        await onConfirm();
    };
}

function togglePasswordVisibility(inputId, btn) {
    const inp = document.getElementById(inputId);
    if (!inp) return;
    const showing = inp.type === 'text';
    inp.type = showing ? 'password' : 'text';
    btn.innerHTML = `<i data-lucide="${showing ? 'eye' : 'eye-off'}" class="w-4 h-4"></i>`;
    lucide.createIcons();
}

// ============================================================
// API CLIENT
// ============================================================
async function apiFetch(path, options = {}) {
    const headers = Object.assign({}, options.headers || {});
    const method = (options.method || 'GET').toUpperCase();
    if (method !== 'GET' && method !== 'HEAD' && app.csrfToken) {
        headers['X-CSRF-Token'] = app.csrfToken;
    }
    if (options.json !== undefined) {
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(options.json);
        delete options.json;
    }
    const resp = await fetch('/api' + path, Object.assign({}, options, { headers, credentials: 'same-origin' }));
    let data = null;
    try {
        data = await resp.json();
    } catch (e) {
        throw new Error(`Respon server tidak valid (HTTP ${resp.status}).`);
    }
    if (resp.status === 401 && path !== '/auth/login' && path !== '/auth/me') {
        showLoginScreen();
        throw new Error(data.error || 'Sesi telah berakhir. Silakan login kembali.');
    }
    if (!resp.ok || !data.ok) {
        throw new Error(data.error || `Terjadi kesalahan (HTTP ${resp.status}).`);
    }
    return data.data;
}

function apiUploadWithProgress(path, formData, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', '/api' + path, true);
        xhr.withCredentials = true;
        if (app.csrfToken) xhr.setRequestHeader('X-CSRF-Token', app.csrfToken);
        xhr.upload.onprogress = (e) => {
            if (e.lengthComputable && onProgress) {
                onProgress(Math.round((e.loaded / e.total) * 100));
            }
        };
        xhr.onload = () => {
            let data = null;
            try { data = JSON.parse(xhr.responseText); } catch (e) {}
            if (xhr.status >= 200 && xhr.status < 300 && data && data.ok) {
                resolve(data.data);
            } else {
                reject(new Error((data && data.error) || `Gagal mengunggah (HTTP ${xhr.status}).`));
            }
        };
        xhr.onerror = () => reject(new Error('Koneksi terputus saat mengunggah video.'));
        xhr.send(formData);
    });
}

// ============================================================
// AUTH & SHELL
// ============================================================
async function bootstrapApp() {
    document.getElementById('loginForm').addEventListener('submit', handleLoginSubmit);
    try {
        const res = await apiFetch('/auth/me');
        app.csrfToken = res.csrf_token || '';
        app.settings = res.public_settings || {};
        app.defaultPasswordWarning = !!res.default_password_warning;
        updateBrandText();
        if (res.user) {
            app.user = res.user;
            enterShell();
        } else {
            showLoginScreen();
        }
    } catch (e) {
        showLoginScreen();
    }
    lucide.createIcons();
}

function updateBrandText() {
    const inst = app.settings?.institution_name || 'Wikrama Islamic Boarding School';
    const b1 = document.getElementById('loginInstitutionBadge');
    const f1 = document.getElementById('footerInstitution');
    if (b1) b1.textContent = inst;
    if (f1) f1.textContent = inst;
    const badge = document.getElementById('headerStorageBadge');
    if (badge && app.settings) {
        const isDrive = app.settings.storage_driver === 'gdrive';
        badge.className = isDrive
            ? 'hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200'
            : 'hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-medium bg-slate-100 text-slate-600 border border-slate-200';
        badge.innerHTML = `<i data-lucide="${isDrive ? 'cloud' : 'hard-drive'}" class="w-3.5 h-3.5"></i> ${isDrive ? 'Google Drive Edu' : 'Penyimpanan Lokal'}`;
    }
}

async function handleLoginSubmit(e) {
    e.preventDefault();
    const errEl = document.getElementById('loginError');
    const btn = document.getElementById('btnLoginSubmit');
    errEl.classList.add('hidden');
    btn.disabled = true;
    try {
        const username = document.getElementById('loginUsername').value.trim();
        const password = document.getElementById('loginPassword').value;
        const res = await apiFetch('/auth/login', { method: 'POST', json: { username, password } });
        app.user = res.user;
        app.csrfToken = res.csrf_token;
        app.settings = res.public_settings;
        app.defaultPasswordWarning = !!res.default_password_warning;
        document.getElementById('loginPassword').value = '';
        updateBrandText();
        enterShell();
        showToast(`Assalamu'alaikum, ${app.user.full_name}`, 'success');
    } catch (err) {
        errEl.textContent = err.message;
        errEl.classList.remove('hidden');
    } finally {
        btn.disabled = false;
    }
}

async function handleLogout() {
    Recorder.reset();
    try { await apiFetch('/auth/logout', { method: 'POST' }); } catch (e) {}
    app.user = null;
    app.recordings = [];
    app.selectedRecId = null;
    showLoginScreen();
    showToast('Anda telah keluar dari sistem.', 'info');
}

function showLoginScreen() {
    Recorder.stopStream();
    document.getElementById('loginScreen').classList.remove('hidden');
    document.getElementById('appShell').classList.add('hidden');
    lucide.createIcons();
}

function enterShell() {
    document.getElementById('loginScreen').classList.add('hidden');
    document.getElementById('appShell').classList.remove('hidden');
    const menus = MENUS_BY_ROLE[app.user.role] || [];
    app.view = menus[0]?.id || 'rekam';
    app.selectedExamMode = app.settings?.exam_mode === 'bil_ghaib' ? 'bil_ghaib' : 'bin_nazhar';
    updateUserSidebar();
    updateBrandText();
    renderSidebar();
    navigateTo(app.view);
}

function updateUserSidebar() {
    document.getElementById('sidebarRoleName').innerHTML = `<i data-lucide="badge-check" class="w-4 h-4"></i> ${esc(roleLabel(app.user.role))}`;
    document.getElementById('sidebarUserName').textContent = app.user.full_name || '';
    const meta = app.user.role === 'santri'
        ? (studentMeta(app.user) || app.user.username)
        : (app.user.jabatan || app.user.username);
    document.getElementById('sidebarUserMeta').textContent = meta;
    lucide.createIcons();
}

function renderSidebar() {
    const nav = document.getElementById('sidebarNav');
    const menus = MENUS_BY_ROLE[app.user?.role] || [];
    const pendingCount = app.recordings.filter((r) => r.status === 'menunggu').length;
    nav.innerHTML = menus.map((m) => {
        const active = app.view === m.id;
        let badge = '';
        if (m.id === 'hasil_rekaman' && pendingCount > 0) {
            badge = `<span class="ml-auto text-[11px] font-bold px-2 py-0.5 rounded-full tabular-nums ${active ? 'bg-amber-400 text-emerald-950' : 'bg-amber-500/20 text-amber-300'}">${pendingCount}</span>`;
        }
        return `
            <button onclick="navigateTo('${m.id}')"
                class="w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-medium transition-colors ${active ? 'bg-emerald-700 text-white shadow-sm' : 'text-emerald-100/90 hover:bg-emerald-800/70 hover:text-white'}">
                <i data-lucide="${m.icon}" class="w-4 h-4 ${active ? 'text-amber-300' : 'text-emerald-300'}"></i>
                <span class="truncate text-left">${esc(m.label)}</span>
                ${badge}
            </button>
        `;
    }).join('');
    lucide.createIcons();
}

function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('-translate-x-full');
    document.getElementById('sidebarBackdrop').classList.toggle('hidden');
}

async function navigateTo(viewId) {
    Recorder.reset();
    app.isRecordingLive = false;
    app.view = viewId;
    renderSidebar();

    const sb = document.getElementById('sidebar');
    const bd = document.getElementById('sidebarBackdrop');
    if (sb && !sb.classList.contains('-translate-x-full') && window.innerWidth < 1024) {
        sb.classList.add('-translate-x-full');
        bd.classList.add('hidden');
    }

    const menus = MENUS_BY_ROLE[app.user.role] || [];
    const activeMenu = menus.find((m) => m.id === viewId) || menus[0];
    document.getElementById('pageTitle').textContent = activeMenu.label;
    document.getElementById('pageSubtitle').textContent = activeMenu.subtitle;

    await refreshCurrentView();
}

async function refreshCurrentView() {
    const main = document.getElementById('mainContent');
    main.innerHTML = `<div class="py-16 text-center text-sm text-slate-400">Memuat data...</div>`;
    try {
        switch (app.view) {
            case 'dashboard':
                app.dashboard = await apiFetch('/dashboard');
                main.innerHTML = renderDashboardView();
                break;
            case 'rekam':
                if (app.user.role === 'admin') {
                    app.studentsSimple = await apiFetch('/students-simple');
                }
                if (app.settings?.exam_mode !== 'student_choice') {
                    app.selectedExamMode = app.settings?.exam_mode || 'bin_nazhar';
                }
                main.innerHTML = renderRekamView();
                initRecorderCallbacks();
                break;
            case 'hasil_rekaman':
                await loadRecordingsAndRombels();
                main.innerHTML = renderHasilRekamanView();
                break;
            case 'penilaian':
                await loadRecordingsAndRombels();
                ensureSelectedRecording();
                initAssessmentDraft();
                main.innerHTML = renderPenilaianView();
                attachPenilaianListeners();
                break;
            case 'laporan':
                await loadRecordingsAndRombels();
                main.innerHTML = renderLaporanView();
                break;
            case 'manajemen':
                app.rombels = await apiFetch('/rombels');
                app.users = await apiFetch('/users' + buildQuery(app.userFilters));
                main.innerHTML = renderManajemenView();
                break;
            case 'pengaturan':
                app.adminSettings = await apiFetch('/settings');
                main.innerHTML = renderPengaturanView();
                attachSettingsWeightListeners();
                break;
        }
        renderSidebar();
        lucide.createIcons();
    } catch (e) {
        main.innerHTML = `<div class="max-w-xl mx-auto bg-rose-50 border border-rose-200 text-rose-700 rounded-2xl p-6 text-sm">${esc(e.message)}</div>`;
    }
}

function buildQuery(obj) {
    const p = new URLSearchParams();
    Object.entries(obj).forEach(([k, v]) => {
        if (v !== '' && v !== null && v !== undefined && v !== 'semua') {
            p.set(k, String(v));
        }
    });
    const s = p.toString();
    return s ? '?' + s : '';
}

async function loadRecordingsAndRombels() {
    const qs = buildQuery({
        kelas: app.filters.kelas,
        program: app.filters.program,
        rombel_id: app.filters.rombel_id,
        q: app.filters.q,
    });
    const promises = [apiFetch('/recordings' + qs)];
    if (app.user.role !== 'santri') {
        promises.push(apiFetch('/rombels'));
    }
    const res = await Promise.all(promises);
    app.recordings = res[0] || [];
    if (res[1]) app.rombels = res[1];
}

function openChangePasswordModal() {
    openModal('Ubah Password', `
        <form onsubmit="submitChangePassword(event)" class="space-y-4">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Password Saat Ini</label>
                <input id="cpCurrent" type="password" required class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Password Baru (min. 6 karakter)</label>
                <input id="cpNew" type="password" required minlength="6" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-sm font-semibold">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">Simpan Password</button>
            </div>
        </form>
    `);
}

async function submitChangePassword(e) {
    e.preventDefault();
    try {
        await apiFetch('/auth/password', {
            method: 'POST',
            json: {
                current_password: document.getElementById('cpCurrent').value,
                new_password: document.getElementById('cpNew').value,
            },
        });
        app.defaultPasswordWarning = false;
        closeModal();
        showToast('Password berhasil diperbarui.', 'success');
        if (app.view === 'dashboard') refreshCurrentView();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// ============================================================
// VIEW 1: DASHBOARD ADMIN
// ============================================================
function renderDashboardView() {
    const d = app.dashboard || {};
    const breakdown = d.by_class_program || [];
    const recent = d.recent_recordings || [];
    return `
        <div class="space-y-6 fade-in max-w-6xl mx-auto">
            ${app.defaultPasswordWarning ? `
                <div class="bg-amber-50 border border-amber-200 rounded-2xl px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="text-xs text-amber-900">
                        <strong>Perhatian Keamanan:</strong> Akun Admin masih menggunakan password awal (<code class="font-mono bg-amber-100 px-1 rounded">admin123</code>). Segera ubah sebelum digunakan secara luas.
                    </div>
                    <button onclick="openChangePasswordModal()" class="shrink-0 px-3.5 py-1.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-semibold">Ubah Password</button>
                </div>
            ` : ''}

            <div class="bg-gradient-to-r from-emerald-800 to-teal-700 rounded-3xl p-6 md:p-8 text-white shadow-sm flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div>
                    <span class="inline-block px-3 py-1 bg-white/15 rounded-full text-xs font-medium text-amber-300 mb-3">ASSET AL FATIHAH &bull; Panel Pimpinan</span>
                    <h3 class="text-2xl font-bold mb-1">Assalamu'alaikum, ${esc(app.user.full_name)}</h3>
                    <p class="text-emerald-100 text-sm">${esc(app.settings?.institution_name || 'Wikrama IBS')} — Standar Nilai Lulus (KKM): <strong class="text-amber-300 tabular-nums">${esc(d.passing_score ?? 75)}</strong></p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button onclick="navigateTo('hasil_rekaman')" class="px-4 py-2.5 bg-amber-400 hover:bg-amber-300 text-emerald-950 font-semibold text-sm rounded-xl transition-colors flex items-center gap-2">
                        <i data-lucide="play-circle" class="w-4 h-4"></i> Lihat Rekaman
                    </button>
                    <button onclick="navigateTo('manajemen')" class="px-4 py-2.5 bg-white/10 hover:bg-white/20 text-white font-medium text-sm rounded-xl transition-colors flex items-center gap-2">
                        <i data-lucide="user-plus" class="w-4 h-4"></i> Kelola Pengguna & Rombel
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Santri</span>
                        <div class="w-10 h-10 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center"><i data-lucide="users" class="w-5 h-5"></i></div>
                    </div>
                    <div class="text-3xl font-bold text-slate-800 tabular-nums">${d.total_santri ?? 0}</div>
                    <p class="text-xs text-slate-500 mt-1">Akun santri aktif</p>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Rekaman Masuk</span>
                        <div class="w-10 h-10 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center"><i data-lucide="video" class="w-5 h-5"></i></div>
                    </div>
                    <div class="text-3xl font-bold text-slate-800 tabular-nums">${d.total_recordings ?? 0}</div>
                    <p class="text-xs text-slate-500 mt-1 tabular-nums">${d.assessed_count ?? 0} sudah dinilai &bull; ${d.pending_count ?? 0} menunggu</p>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Kelulusan Sertifikasi</span>
                        <div class="w-10 h-10 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center"><i data-lucide="award" class="w-5 h-5"></i></div>
                    </div>
                    <div class="text-3xl font-bold text-amber-600 tabular-nums">${d.pass_rate ?? 0}%</div>
                    <p class="text-xs text-slate-500 mt-1 tabular-nums">${d.passed_count ?? 0} dari ${d.assessed_count ?? 0} rekaman dinilai lulus</p>
                </div>
                <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Rata-rata Skor</span>
                        <div class="w-10 h-10 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center"><i data-lucide="trending-up" class="w-5 h-5"></i></div>
                    </div>
                    <div class="text-3xl font-bold text-emerald-700 tabular-nums">${d.avg_score ?? 0}<span class="text-base font-normal text-slate-400">/100</span></div>
                    <p class="text-xs text-emerald-600 font-medium mt-1">${esc(d.avg_predicate || 'Belum ada nilai')}</p>
                </div>
            </div>

            ${breakdown.length ? `
                <div class="bg-white rounded-2xl border border-slate-200 shadow-sm p-5">
                    <h4 class="font-bold text-slate-800 mb-4">Ringkasan per Kholaqoh & Program</h4>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        ${breakdown.map((b) => {
                            const pct = b.assessed > 0 ? Math.round((b.passed / b.assessed) * 100) : 0;
                            return `
                                <div class="rounded-xl border border-slate-200 p-4">
                                    <div class="flex items-center justify-between">
                                        <span class="font-bold text-slate-800">Kholaqoh ${esc(b.kelas)}</span>
                                        <span class="text-[11px] font-semibold px-2 py-0.5 rounded-full ${b.program === 'Unggulan' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600'}">${esc(b.program)}</span>
                                    </div>
                                    <div class="mt-3 flex items-baseline justify-between text-xs text-slate-500 tabular-nums">
                                        <span>${b.total} rekaman (${b.assessed} dinilai)</span>
                                        <span class="font-bold text-emerald-700">Rata-rata ${b.avg_score}</span>
                                    </div>
                                    <div class="mt-2 h-2 bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-full bg-emerald-600 rounded-full" style="width:${pct}%"></div>
                                    </div>
                                    <div class="text-[11px] text-slate-500 mt-1 tabular-nums">Kelulusan: ${pct}% (${b.passed}/${b.assessed})</div>
                                </div>
                            `;
                        }).join('')}
                    </div>
                </div>
            ` : ''}

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                    <h4 class="font-bold text-slate-800">Aktivitas Rekaman Terbaru</h4>
                    <button onclick="navigateTo('hasil_rekaman')" class="text-xs font-semibold text-emerald-700 hover:underline">Lihat Semua →</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                            <tr>
                                <th class="px-6 py-3 font-semibold">Santri / Murid</th>
                                <th class="px-6 py-3 font-semibold">Kholaqoh / Rombel / Program</th>
                                <th class="px-6 py-3 font-semibold">Waktu Kirim</th>
                                <th class="px-6 py-3 font-semibold">Status</th>
                                <th class="px-6 py-3 font-semibold text-right">Skor Akhir</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            ${recent.length === 0 ? `
                                <tr><td colspan="5" class="px-6 py-8 text-center text-slate-400">Belum ada rekaman masuk.</td></tr>
                            ` : recent.map((r) => `
                                <tr class="hover:bg-slate-50/70 transition-colors cursor-pointer" onclick="openPenilaian(${r.id})">
                                    <td class="px-6 py-3.5 font-medium text-slate-800">${esc(r.student_name)} <span class="text-xs text-slate-400">#${r.attempt_number}</span></td>
                                    <td class="px-6 py-3.5 text-slate-500 text-xs">${esc(studentMeta(r))}</td>
                                    <td class="px-6 py-3.5 text-slate-500 text-xs tabular-nums">${esc(r.created_at)}</td>
                                    <td class="px-6 py-3.5">
                                        ${r.status === 'sudah_dinilai'
                                            ? '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium bg-emerald-100 text-emerald-700"><i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Sudah Dinilai</span>'
                                            : '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-medium bg-amber-100 text-amber-700"><i data-lucide="clock" class="w-3.5 h-3.5"></i> Menunggu</span>'}
                                    </td>
                                    <td class="px-6 py-3.5 text-right font-bold tabular-nums ${r.assessment ? 'text-emerald-700' : 'text-slate-400'}">
                                        ${r.assessment ? r.assessment.final_score : '-'}
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    `;
}

// ============================================================
// VIEW 2: REKAM BACAAN AL-FATIHAH (Kamera & Upload)
// ============================================================
function renderRekamView() {
    const modeSetting = app.settings?.exam_mode || 'bin_nazhar';
    const maxDur = Number(app.settings?.max_duration_seconds || 180);
    const maxMb = Number(app.settings?.max_upload_mb || 50);
    const isBilGhaib = app.selectedExamMode === 'bil_ghaib';
    const maskedNow = isBilGhaib && app.isRecordingLive;

    return `
        <div class="max-w-6xl mx-auto fade-in">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Left: Studio Rekam & Upload -->
                <div class="lg:col-span-7 space-y-4">
                    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
                        <div class="px-6 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="font-bold text-slate-800">Studio Rekam Bacaan</h3>
                                <p class="text-xs text-slate-500">Rekam langsung dari kamera atau upload file video (maks ${maxMb} MB, ${fmtDur(maxDur)})</p>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold ${isBilGhaib ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'}">
                                    ${isBilGhaib ? 'Mode Bil-Ghaib (Hafalan)' : 'Mode Bin-Nazhar (Teks Tampil)'}
                                </span>
                                <div id="recordingBadge" class="hidden items-center gap-2 px-3 py-1 rounded-full bg-rose-100 text-rose-700 text-xs font-bold tabular-nums">
                                    <span class="w-2.5 h-2.5 rounded-full bg-rose-600"></span>
                                    <span id="recordTimer">00:00</span>
                                </div>
                            </div>
                        </div>

                        ${modeSetting === 'student_choice' ? `
                            <div class="px-6 py-3 bg-emerald-50/50 border-b border-emerald-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                                <span class="font-semibold text-emerald-900">Pilih Mode Ujian:</span>
                                <div class="flex gap-2">
                                    <button type="button" onclick="setExamMode('bin_nazhar')" class="px-3 py-1.5 rounded-lg font-semibold ${!isBilGhaib ? 'bg-emerald-700 text-white' : 'bg-white border border-slate-200 text-slate-600'}">Bin-Nazhar (Teks Tampil)</button>
                                    <button type="button" onclick="setExamMode('bil_ghaib')" class="px-3 py-1.5 rounded-lg font-semibold ${isBilGhaib ? 'bg-amber-500 text-white' : 'bg-white border border-slate-200 text-slate-600'}">Bil-Ghaib (Hafalan)</button>
                                </div>
                            </div>
                        ` : ''}

                        <div class="p-4">
                            <div class="relative bg-slate-900 rounded-2xl overflow-hidden aspect-video flex items-center justify-center">
                                <video id="cameraPreview" autoplay muted playsinline class="w-full h-full object-cover hidden"></video>
                                <video id="recordedPreview" controls playsinline class="w-full h-full object-contain hidden"></video>
                                <div id="cameraPlaceholder" class="text-center p-6 text-slate-400">
                                    <div class="w-16 h-16 mx-auto mb-3 rounded-2xl bg-slate-800 flex items-center justify-center text-emerald-400">
                                        <i data-lucide="camera" class="w-8 h-8"></i>
                                    </div>
                                    <p class="text-sm font-medium text-slate-200">Kamera Belum Aktif</p>
                                    <p class="text-xs text-slate-400 mt-1 max-w-xs mx-auto">Klik <strong>Aktifkan Kamera</strong> untuk merekam langsung, atau gunakan tombol <strong>Upload File Video</strong> di bawah.</p>
                                </div>
                            </div>

                            <!-- Mic level meter -->
                            <div id="micMeterWrap" class="hidden mt-3 flex items-center gap-2.5 px-1">
                                <i data-lucide="mic" class="w-4 h-4 text-emerald-700"></i>
                                <div class="flex-1 h-2 bg-slate-100 rounded-full overflow-hidden">
                                    <div id="micLevelBar" class="h-full bg-emerald-500 transition-[width] duration-75" style="width:0%"></div>
                                </div>
                                <span class="text-[11px] text-slate-500">Level Mikrofon</span>
                            </div>

                            <!-- Recorder & Upload Controls -->
                            <div class="mt-4 flex flex-wrap items-center justify-center gap-2.5">
                                <button id="btnStartCamera" type="button" onclick="Recorder.startCamera()" class="px-4 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold flex items-center gap-2 transition-colors shadow-sm">
                                    <i data-lucide="camera" class="w-4 h-4"></i> Aktifkan Kamera
                                </button>
                                <button id="btnSwitchCamera" type="button" onclick="Recorder.switchCamera()" class="hidden px-3.5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold flex items-center gap-2 transition-colors">
                                    <i data-lucide="switch-camera" class="w-4 h-4"></i> Ganti Kamera
                                </button>
                                <button id="btnStartRecord" type="button" onclick="Recorder.startRecording()" class="hidden px-4 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-sm font-semibold flex items-center gap-2 transition-colors shadow-sm">
                                    <i data-lucide="circle-dot" class="w-4 h-4"></i> Mulai Rekam
                                </button>
                                <button id="btnStopRecord" type="button" onclick="Recorder.stopRecording()" class="hidden px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-sm font-semibold flex items-center gap-2 transition-colors shadow-sm">
                                    <i data-lucide="square" class="w-4 h-4"></i> Stop Rekam
                                </button>
                                <button id="btnRetake" type="button" onclick="Recorder.startCamera()" class="hidden px-4 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-sm font-semibold flex items-center gap-2 transition-colors">
                                    <i data-lucide="refresh-cw" class="w-4 h-4"></i> Ulangi
                                </button>

                                <label class="cursor-pointer px-4 py-2.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-sm font-semibold flex items-center gap-2 transition-colors">
                                    <i data-lucide="upload" class="w-4 h-4"></i> Upload File Video
                                    <input id="videoFileInput" type="file" accept="video/*" onchange="handleVideoFilePick(event)" class="hidden">
                                </label>
                            </div>

                            <!-- Upload Progress -->
                            <div id="uploadProgressWrap" class="hidden mt-4 rounded-xl bg-emerald-50 border border-emerald-200 p-3">
                                <div class="flex justify-between text-xs font-semibold text-emerald-800 mb-1.5">
                                    <span id="uploadProgressLabel">Mengunggah rekaman video...</span>
                                    <span id="uploadProgressPct" class="tabular-nums">0%</span>
                                </div>
                                <div class="h-2 bg-emerald-100 rounded-full overflow-hidden">
                                    <div id="uploadProgressBar" class="h-full bg-emerald-600 transition-[width] duration-150" style="width:0%"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Submit Footer -->
                        <div class="px-6 py-4 bg-slate-50 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="text-xs text-slate-600">
                                ${app.user.role === 'admin' ? `
                                    <label class="font-semibold block mb-1">Atas Nama Santri:</label>
                                    <select id="uploadSantriSelect" class="bg-white border border-slate-300 rounded-lg px-2.5 py-1.5 text-slate-800">
                                        ${app.studentsSimple.map((s) => `<option value="${s.id}">${esc(s.full_name)} (${esc(studentMeta(s))})</option>`).join('')}
                                    </select>
                                ` : `
                                    Pengirim: <strong class="text-slate-800">${esc(app.user.full_name)}</strong>
                                    <div class="text-[11px] text-slate-500">${esc(studentMeta(app.user))}</div>
                                `}
                            </div>
                            <button id="btnSubmitVideo" type="button" onclick="submitRecording()" disabled
                                class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 disabled:cursor-not-allowed text-white text-sm font-semibold flex items-center justify-center gap-2 transition-colors shadow-sm">
                                <i data-lucide="send" class="w-4 h-4"></i> Upload & Kirim Rekaman
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right: Panduan Surat Al-Fatihah -->
                <div class="lg:col-span-5">
                    <div class="bg-white rounded-3xl border border-emerald-100 shadow-sm overflow-hidden sticky top-4">
                        <div class="bg-emerald-800 px-6 py-4 text-white flex items-center justify-between">
                            <div>
                                <h3 class="font-bold text-base">Panduan Surat Al-Fatihah</h3>
                                <p class="text-xs text-emerald-200">7 Ayat &bull; Makkiyah</p>
                            </div>
                            <span class="arabic-text text-xl text-amber-300" lang="ar">الفاتحة</span>
                        </div>
                        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-100 flex items-center justify-between text-[11px]">
                            <div class="flex items-center gap-3">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer text-slate-600">
                                    <input type="checkbox" ${app.showLatin ? 'checked' : ''} onchange="app.showLatin=this.checked; refreshAyahGuideOnly()" class="accent-emerald-700"> Latin
                                </label>
                                <label class="inline-flex items-center gap-1.5 cursor-pointer text-slate-600">
                                    <input type="checkbox" ${app.showTranslation ? 'checked' : ''} onchange="app.showTranslation=this.checked; refreshAyahGuideOnly()" class="accent-emerald-700"> Terjemah
                                </label>
                            </div>
                            <span class="text-slate-400">Urut Ayat 1–7</span>
                        </div>
                        <div class="relative">
                            <div id="mushafMaskedOverlay" class="${maskedNow ? 'flex' : 'hidden'} absolute inset-0 z-10 bg-white/70 items-center justify-center p-6 text-center">
                                <div class="bg-white border border-amber-200 shadow-md rounded-2xl p-5 max-w-xs">
                                    <i data-lucide="eye-off" class="w-7 h-7 mx-auto text-amber-600 mb-2"></i>
                                    <div class="font-bold text-slate-800 text-sm">Mode Hafalan (Bil-Ghaib) Aktif</div>
                                    <p class="text-xs text-slate-500 mt-1">Teks disembunyikan sementara selama proses perekaman berlangsung.</p>
                                </div>
                            </div>
                            <div id="ayahGuideList" class="p-4 max-h-[540px] overflow-y-auto divide-y divide-emerald-50 ${maskedNow ? 'mushaf-masked' : ''}">
                                ${renderAyahGuideItems()}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    `;
}

function renderAyahGuideItems() {
    return AL_FATIHAH.map((ayah) => `
        <div class="py-3.5 px-2 hover:bg-emerald-50/40 rounded-xl transition-colors">
            <div class="flex items-start gap-3">
                <span class="w-7 h-7 rounded-full bg-emerald-100 text-emerald-800 font-arabic text-sm font-bold flex items-center justify-center shrink-0 mt-1">${ayah.num}</span>
                <div class="flex-1 text-right">
                    <p class="arabic-text text-2xl text-slate-900 font-bold mb-1" lang="ar">${ayah.arab}</p>
                    ${app.showLatin ? `<p class="text-xs text-emerald-700 font-medium text-left">${esc(ayah.latin)}</p>` : ''}
                    ${app.showTranslation ? `<p class="text-xs text-slate-500 text-left mt-0.5">${esc(ayah.arti)}</p>` : ''}
                </div>
            </div>
        </div>
    `).join('');
}

function refreshAyahGuideOnly() {
    const el = document.getElementById('ayahGuideList');
    if (el) el.innerHTML = renderAyahGuideItems();
}

function setExamMode(mode) {
    app.selectedExamMode = mode;
    refreshCurrentView();
}

function initRecorderCallbacks() {
    Recorder.setCallbacks({
        onError: (msg) => showToast(msg, 'error'),
        onInfo: (msg) => showToast(msg, 'info'),
        onPreviewReady: (blob, dur) => {
            showToast(`Video siap dikirim (${fmtDur(dur)}, ${fmtSize(blob.size)}).`, 'success');
        },
        onRecordingChange: (active) => {
            app.isRecordingLive = active;
            if (app.selectedExamMode === 'bil_ghaib') {
                const list = document.getElementById('ayahGuideList');
                const ov = document.getElementById('mushafMaskedOverlay');
                if (list) list.classList.toggle('mushaf-masked', active);
                if (ov) {
                    ov.classList.toggle('hidden', !active);
                    ov.classList.toggle('flex', active);
                }
            }
        },
    }, Number(app.settings?.max_duration_seconds || 180));
}

function handleVideoFilePick(event) {
    Recorder.handleFileUpload(event, { maxMb: Number(app.settings?.max_upload_mb || 50) });
}

async function submitRecording() {
    const payload = Recorder.getPayload();
    if (!payload) {
        showToast('Belum ada video yang direkam atau diunggah.', 'error');
        return;
    }
    const btn = document.getElementById('btnSubmitVideo');
    const progWrap = document.getElementById('uploadProgressWrap');
    const progBar = document.getElementById('uploadProgressBar');
    const progPct = document.getElementById('uploadProgressPct');
    const progLbl = document.getElementById('uploadProgressLabel');

    const fd = new FormData();
    fd.append('video', payload.blob, payload.fileName);
    fd.append('duration_seconds', String(Math.round(payload.durationSeconds || 0)));
    fd.append('exam_mode', app.selectedExamMode);
    fd.append('source_type', payload.sourceType);
    if (app.user.role === 'admin') {
        const sel = document.getElementById('uploadSantriSelect');
        if (sel && sel.value) fd.append('student_id', sel.value);
    }

    btn.disabled = true;
    progWrap.classList.remove('hidden');
    progBar.style.width = '5%';
    progPct.textContent = '5%';
    progLbl.textContent = app.settings?.storage_driver === 'gdrive' ? 'Mengunggah ke Google Drive Edu...' : 'Mengunggah rekaman video...';

    try {
        await apiUploadWithProgress('/recordings', fd, (pct) => {
            progBar.style.width = pct + '%';
            progPct.textContent = pct + '%';
            if (pct >= 100 && app.settings?.storage_driver === 'gdrive') {
                progLbl.textContent = 'Menyimpan ke Shared Drive Google Edu...';
            }
        });
        Recorder.reset();
        showToast('Rekaman bacaan Al-Fatihah berhasil dikirim.', 'success');
        navigateTo(app.user.role === 'santri' ? 'laporan' : 'hasil_rekaman');
    } catch (err) {
        btn.disabled = false;
        progWrap.classList.add('hidden');
        showToast(err.message, 'error');
    }
}

// ============================================================
// VIEW 3: HASIL REKAMAN (Penilai & Admin)
// ============================================================
function renderFilterToolbar() {
    const counts = {
        all: app.recordings.length,
        pending: app.recordings.filter((r) => r.status === 'menunggu').length,
        done: app.recordings.filter((r) => r.status === 'sudah_dinilai').length,
    };
    return `
        <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm space-y-3">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <button onclick="setRecStatusFilter('semua')" class="px-3.5 py-1.5 rounded-xl text-xs font-semibold tabular-nums ${app.filters.status === 'semua' ? 'bg-emerald-700 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'}">Semua (${counts.all})</button>
                    <button onclick="setRecStatusFilter('menunggu')" class="px-3.5 py-1.5 rounded-xl text-xs font-semibold tabular-nums ${app.filters.status === 'menunggu' ? 'bg-amber-500 text-white' : 'bg-amber-50 text-amber-700 hover:bg-amber-100'}">Belum Dinilai (${counts.pending})</button>
                    <button onclick="setRecStatusFilter('sudah_dinilai')" class="px-3.5 py-1.5 rounded-xl text-xs font-semibold tabular-nums ${app.filters.status === 'sudah_dinilai' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'}">Sudah Dinilai (${counts.done})</button>
                </div>
                <span class="text-xs text-slate-500">Klik <strong>Beri Penilaian</strong> untuk memutar & mengevaluasi per ayat</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5 pt-2 border-t border-slate-100">
                <select onchange="app.filters.kelas=this.value; refreshCurrentView()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium text-slate-700">
                    <option value="">Semua Kholaqoh</option>
                    ${['A', 'B', 'C', 'Umum'].map((k) => `<option value="${k}" ${app.filters.kelas === k ? 'selected' : ''}>Kholaqoh ${k}</option>`).join('')}
                </select>
                <select onchange="app.filters.program=this.value; refreshCurrentView()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium text-slate-700">
                    <option value="">Semua Program</option>
                    <option value="Unggulan" ${app.filters.program === 'Unggulan' ? 'selected' : ''}>Unggulan</option>
                    <option value="Reguler" ${app.filters.program === 'Reguler' ? 'selected' : ''}>Reguler</option>
                </select>
                <select onchange="app.filters.rombel_id=this.value; refreshCurrentView()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium text-slate-700">
                    <option value="">Semua Rombel</option>
                    <option value="none" ${app.filters.rombel_id === 'none' ? 'selected' : ''}>Belum Ada Rombel</option>
                    ${app.rombels.map((rm) => `<option value="${rm.id}" ${String(app.filters.rombel_id) === String(rm.id) ? 'selected' : ''}>${esc(rm.name)} (Kholaqoh ${esc(rm.kelas)})</option>`).join('')}
                </select>
                <div class="flex gap-1.5">
                    <input id="recSearchInput" type="search" value="${esc(app.filters.q)}" placeholder="Cari nama / NIS..."
                        onkeydown="if(event.key==='Enter'){app.filters.q=this.value.trim(); refreshCurrentView();}"
                        class="flex-1 min-w-0 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs text-slate-700">
                    <button type="button" onclick="app.filters.q=document.getElementById('recSearchInput').value.trim(); refreshCurrentView()" class="px-3 py-2 rounded-xl bg-emerald-700 text-white text-xs font-semibold">Cari</button>
                </div>
            </div>
        </div>
    `;
}

function renderHasilRekamanView() {
    const filtered = app.recordings.filter((r) => {
        if (app.filters.status === 'menunggu') return r.status === 'menunggu';
        if (app.filters.status === 'sudah_dinilai') return r.status === 'sudah_dinilai';
        return true;
    });

    return `
        <div class="max-w-6xl mx-auto space-y-5 fade-in">
            ${renderFilterToolbar()}
            ${filtered.length === 0 ? `
                <div class="bg-white rounded-2xl border border-slate-200 p-12 text-center text-slate-400">
                    <i data-lucide="film" class="w-10 h-10 mx-auto mb-2 opacity-50"></i>
                    <p class="text-sm font-medium">Tidak ada rekaman pada filter ini.</p>
                </div>
            ` : `
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    ${filtered.map((r) => `
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col hover:border-emerald-300 transition-colors">
                            <div class="relative bg-gradient-to-br from-emerald-900 to-slate-900 h-36 flex items-center justify-center cursor-pointer" onclick="openPenilaian(${r.id})">
                                <div class="w-12 h-12 rounded-full bg-white/20 backdrop-blur flex items-center justify-center text-white">
                                    <i data-lucide="play" class="w-5 h-5 ml-0.5"></i>
                                </div>
                                <span class="absolute bottom-2.5 right-2.5 px-2 py-0.5 rounded bg-black/60 text-white text-[11px] font-medium tabular-nums">${fmtDur(r.duration_seconds)}</span>
                                <span class="absolute bottom-2.5 left-2.5 px-2 py-0.5 rounded bg-black/50 text-emerald-100 text-[10px] font-medium">
                                    #${r.attempt_number} &bull; ${r.exam_mode === 'bil_ghaib' ? 'Bil-Ghaib' : 'Bin-Nazhar'}
                                </span>
                                <span class="absolute top-2.5 left-2.5 px-2.5 py-1 rounded-full text-[11px] font-semibold ${r.status === 'sudah_dinilai' ? 'bg-emerald-500 text-white' : 'bg-amber-400 text-emerald-950'}">
                                    ${r.status === 'sudah_dinilai' ? 'Sudah Dinilai' : 'Menunggu'}
                                </span>
                                ${r.storage_driver === 'gdrive' ? `<span class="absolute top-2.5 right-2.5 px-2 py-0.5 rounded-full bg-white/20 text-white text-[10px]">Drive</span>` : ''}
                            </div>
                            <div class="p-4 flex-1 flex flex-col">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <h4 class="font-bold text-slate-800 truncate">${esc(r.student_name)}</h4>
                                        <p class="text-xs text-slate-500 mt-0.5">${esc(studentMeta(r))}</p>
                                    </div>
                                    ${r.assessment ? `
                                        <div class="text-right shrink-0">
                                            <div class="text-lg font-bold text-emerald-700 leading-none tabular-nums">${r.assessment.final_score}</div>
                                            <div class="text-[10px] text-slate-400">Skor</div>
                                        </div>
                                    ` : ''}
                                </div>
                                <div class="text-[11px] text-slate-400 mt-3 flex items-center justify-between gap-2 tabular-nums">
                                    <span class="flex items-center gap-1"><i data-lucide="calendar" class="w-3.5 h-3.5"></i> ${esc(r.created_at)}</span>
                                    <span>${r.source_type === 'camera' ? 'Kamera' : 'Upload'}</span>
                                </div>
                                <button onclick="openPenilaian(${r.id})"
                                    class="mt-4 w-full py-2.5 rounded-xl text-sm font-semibold transition-colors flex items-center justify-center gap-2 ${r.status === 'sudah_dinilai' ? 'bg-slate-100 hover:bg-slate-200 text-slate-700' : 'bg-emerald-700 hover:bg-emerald-800 text-white'}">
                                    <i data-lucide="${r.status === 'sudah_dinilai' ? 'edit-3' : 'award'}" class="w-4 h-4"></i>
                                    ${r.status === 'sudah_dinilai' ? 'Lihat / Edit Nilai' : 'Beri Penilaian'}
                                </button>
                            </div>
                        </div>
                    `).join('')}
                </div>
            `}
        </div>
    `;
}

function setRecStatusFilter(status) {
    app.filters.status = status;
    if (app.view === 'hasil_rekaman') {
        document.getElementById('mainContent').innerHTML = renderHasilRekamanView();
        lucide.createIcons();
    }
}

function openPenilaian(recId) {
    app.selectedRecId = Number(recId);
    navigateTo('penilaian');
}

// ============================================================
// VIEW 4: PENILAIAN (Rubrik 4 Aspek + Catatan Per Ayat 1-7)
// ============================================================
function ensureSelectedRecording() {
    if (app.selectedRecId && app.recordings.some((r) => r.id === app.selectedRecId)) {
        return;
    }
    const pending = app.recordings.find((r) => r.status === 'menunggu');
    app.selectedRecId = pending ? pending.id : (app.recordings[0]?.id || null);
}

function initAssessmentDraft() {
    const rec = app.recordings.find((r) => r.id === app.selectedRecId);
    const a = rec?.assessment;
    app.scoreDraft = {
        tajwid: a ? a.score_tajwid : 80,
        makhraj: a ? a.score_makhraj : 80,
        kelancaran: a ? a.score_kelancaran : 80,
        fashahah: a ? a.score_fashahah : 80,
        general_notes: a ? (a.general_notes || '') : '',
    };
    app.ayahDraft = {};
    for (let i = 1; i <= 7; i++) {
        const src = a?.ayah_notes?.[String(i)] || {};
        app.ayahDraft[String(i)] = {
            status: src.status === 'perlu_perbaikan' ? 'perlu_perbaikan' : 'baik',
            tags: Array.isArray(src.tags) ? [...src.tags] : [],
            note: src.note || '',
        };
    }
}

function renderPenilaianView() {
    const rec = app.recordings.find((r) => r.id === app.selectedRecId);
    if (!rec) {
        return `<div class="max-w-xl mx-auto bg-white rounded-2xl border border-slate-200 p-10 text-center text-slate-500">Belum ada rekaman bacaan yang dapat dinilai pada cakupan binaan Anda.</div>`;
    }
    const s = app.settings || {};
    const kkm = Number(s.passing_score ?? 75);
    const finalScore = calcWeightedScore(app.scoreDraft, s);
    const isLulus = finalScore >= kkm;

    return `
        <div class="max-w-7xl mx-auto space-y-5 fade-in">
            <!-- Selector Bar -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="text-xs font-semibold text-slate-500 uppercase">Pilih Rekaman:</span>
                    <select onchange="openPenilaian(this.value)" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm font-semibold text-slate-800 max-w-full">
                        ${app.recordings.map((r) => `
                            <option value="${r.id}" ${r.id === rec.id ? 'selected' : ''}>
                                ${esc(r.student_name)} — ${esc(r.kelas ? 'Kholaqoh ' + r.kelas : '')} #${r.attempt_number} (${r.assessment ? '✓ ' + r.assessment.final_score : '• Menunggu'})
                            </option>
                        `).join('')}
                    </select>
                </div>
                <button onclick="navigateTo('hasil_rekaman')" class="text-xs font-semibold text-emerald-700 hover:underline flex items-center gap-1 shrink-0">
                    <i data-lucide="arrow-left" class="w-4 h-4"></i> Kembali ke Daftar
                </button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <!-- Left: Sticky Video Player -->
                <div class="lg:col-span-5 lg:sticky lg:top-4 space-y-4">
                    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
                        <div class="bg-slate-900 aspect-video flex items-center justify-center">
                            <video id="assessmentVideo" src="${esc(rec.stream_url)}" controls playsinline preload="metadata" class="w-full h-full object-contain"></video>
                        </div>
                        <!-- Quick Playback Controls -->
                        <div class="px-4 py-2.5 bg-slate-50 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="flex items-center gap-1.5">
                                <button type="button" onclick="seekAssessVideo(-5)" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 font-semibold text-slate-700">-5 dtk</button>
                                <button type="button" onclick="seekAssessVideo(5)" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:bg-slate-100 font-semibold text-slate-700">+5 dtk</button>
                            </div>
                            <div class="flex items-center gap-1">
                                <span class="text-slate-400 mr-1">Kecepatan:</span>
                                ${[0.75, 1, 1.25].map((sp) => `
                                    <button type="button" onclick="setAssessSpeed(${sp}, this)" class="speed-btn px-2 py-1 rounded-lg font-semibold ${sp === 1 ? 'bg-emerald-700 text-white' : 'bg-white border border-slate-200 text-slate-600'}">${sp}x</button>
                                `).join('')}
                            </div>
                        </div>
                        <div class="p-5">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <h3 class="text-lg font-bold text-slate-800">${esc(rec.student_name)}</h3>
                                    <p class="text-xs text-slate-500 font-mono">NIS: ${esc(rec.student_nis)} &bull; Percobaan #${rec.attempt_number}</p>
                                    <p class="text-xs font-medium text-emerald-700 mt-1">${esc(studentMeta(rec))}</p>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold shrink-0 ${rec.status === 'sudah_dinilai' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'}">
                                    ${rec.status === 'sudah_dinilai' ? 'Sudah Dinilai' : 'Menunggu'}
                                </span>
                            </div>
                            <div class="mt-3 pt-3 border-t border-slate-100 text-xs text-slate-500 space-y-1 tabular-nums">
                                <div>Dikirim: ${esc(rec.created_at)} &bull; Durasi ${fmtDur(rec.duration_seconds)} &bull; ${fmtSize(rec.file_size_bytes)}</div>
                                <div>Mode: ${rec.exam_mode === 'bil_ghaib' ? 'Bil-Ghaib (Hafalan)' : 'Bin-Nazhar'} &bull; Sumber: ${rec.source_type === 'camera' ? 'Kamera Langsung' : 'Upload File'}</div>
                                ${rec.assessment ? `<div>Terakhir dinilai oleh <strong>${esc(rec.assessment.assessor_name)}</strong> (${esc(rec.assessment.updated_at)})</div>` : ''}
                            </div>
                            ${rec.certificate && !rec.certificate.revoked_at ? `
                                <a href="${esc(rec.certificate.url)}" target="_blank" class="mt-4 w-full py-2 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-200 text-amber-800 text-xs font-bold flex items-center justify-center gap-1.5">
                                    <i data-lucide="award" class="w-4 h-4"></i> Lihat Sertifikat (${esc(rec.certificate.certificate_number)})
                                </a>
                            ` : ''}
                        </div>
                    </div>
                </div>

                <!-- Right: Rubric + Per-Ayah Notes -->
                <div class="lg:col-span-7">
                    <form id="penilaianForm" onsubmit="saveAssessment(event, ${rec.id}, false)" class="space-y-5">
                        <!-- 4 Aspects Card -->
                        <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-6">
                            <h3 class="font-bold text-lg text-slate-800 mb-1">Rubrik Penilaian Bacaan</h3>
                            <p class="text-xs text-slate-500 mb-5">Geser slider atau ketik angka 0–100. Skor akhir dihitung otomatis sesuai bobot pengaturan Admin.</p>

                            <div class="space-y-4">
                                ${[
                                    { key: 'tajwid', label: '1. Tajwid (Hukum Bacaan & Mad)', weight: s.weight_tajwid ?? 25 },
                                    { key: 'makhraj', label: '2. Makharijul Huruf (Kejelasan Huruf)', weight: s.weight_makhraj ?? 25 },
                                    { key: 'kelancaran', label: '3. Kelancaran (Hafalan & Tempo)', weight: s.weight_kelancaran ?? 25 },
                                    { key: 'fashahah', label: '4. Fashahah / Irama (Tartil & Waqaf)', weight: s.weight_fashahah ?? 25 },
                                ].map((item) => `
                                    <div>
                                        <div class="flex justify-between items-center mb-1.5 gap-2">
                                            <label class="text-sm font-semibold text-slate-700">${item.label} <span class="text-xs font-normal text-slate-400">(${item.weight}%)</span></label>
                                            <input id="num_${item.key}" type="number" min="0" max="100" value="${app.scoreDraft[item.key]}"
                                                class="w-16 text-center text-sm font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-2 py-1 tabular-nums">
                                        </div>
                                        <input id="range_${item.key}" type="range" min="0" max="100" value="${app.scoreDraft[item.key]}" class="w-full cursor-pointer">
                                    </div>
                                `).join('')}
                            </div>

                            <div class="mt-5 bg-emerald-50 border border-emerald-200 rounded-2xl p-4 flex items-center justify-between gap-4">
                                <div>
                                    <div class="text-xs font-semibold text-emerald-800 uppercase tracking-wider">Skor Akhir (Otomatis) &bull; KKM: ${kkm}</div>
                                    <div id="finalPredikat" class="text-sm font-medium text-emerald-700 mt-0.5">${getPredikat(finalScore)}</div>
                                    <div id="finalStatusBadge" class="inline-block mt-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold ${isLulus ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'}">
                                        ${isLulus ? 'LULUS SERTIFIKASI' : 'PERLU PERBAIKAN'}
                                    </div>
                                </div>
                                <div id="finalScoreDisplay" class="text-4xl font-extrabold text-emerald-800 tabular-nums">${finalScore}</div>
                            </div>
                        </div>

                        <!-- Per-Ayah Notes Card (Ayat 1-7) -->
                        <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-6">
                            <div class="mb-4">
                                <h3 class="font-bold text-lg text-slate-800">Catatan & Saran Perbaikan Per Ayat</h3>
                                <p class="text-xs text-slate-500 mt-0.5">Tandai status, pilih tag kesalahan cepat bila ada, dan tulis saran spesifik untuk setiap ayat (Ayat 1–7).</p>
                            </div>
                            <div id="ayahNotesEditor" class="space-y-4">
                                ${AL_FATIHAH.map((ayah) => renderAyahNoteCard(ayah)).join('')}
                            </div>

                            <div class="mt-5 pt-5 border-t border-slate-100">
                                <label class="block text-sm font-semibold text-slate-700 mb-1.5">Catatan Umum / Motivasi (Opsional)</label>
                                <textarea id="inputGeneralNotes" rows="3" placeholder="Kesimpulan menyeluruh atau pesan penyemangat untuk santri..."
                                    class="w-full rounded-xl border border-slate-300 p-3 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">${esc(app.scoreDraft.general_notes)}</textarea>
                            </div>

                            <div class="mt-5 flex flex-col sm:flex-row gap-2.5">
                                <button type="submit" id="btnSaveAssess" class="flex-1 py-3 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-semibold text-sm flex items-center justify-center gap-2 transition-colors shadow-sm">
                                    <i data-lucide="save" class="w-4 h-4"></i> Simpan Penilaian
                                </button>
                                <button type="button" onclick="saveAssessment(event, ${rec.id}, true)" class="flex-1 py-3 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-semibold text-sm flex items-center justify-center gap-2 transition-colors shadow-sm">
                                    <i data-lucide="skip-forward" class="w-4 h-4"></i> Simpan & Lanjut Antrean
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    `;
}

function renderAyahNoteCard(ayah) {
    const key = String(ayah.idx);
    const d = app.ayahDraft[key] || { status: 'baik', tags: [], note: '' };
    const needFix = d.status === 'perlu_perbaikan';
    return `
        <div id="ayahCard_${key}" class="rounded-2xl border p-4 transition-colors ${needFix ? 'border-amber-300 bg-amber-50/40' : 'border-slate-200 bg-slate-50/40'}">
            <div class="flex flex-wrap items-start justify-between gap-2 mb-2">
                <div class="flex items-center gap-2">
                    <span class="w-7 h-7 rounded-full bg-emerald-100 text-emerald-800 font-arabic text-sm font-bold flex items-center justify-center shrink-0">${ayah.num}</span>
                    <span class="text-xs font-bold text-slate-700">Ayat ${ayah.idx}</span>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" onclick="setAyahStatus('${key}', 'baik')"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors ${!needFix ? 'bg-emerald-600 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100'}">
                        Baik
                    </button>
                    <button type="button" onclick="setAyahStatus('${key}', 'perlu_perbaikan')"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors ${needFix ? 'bg-amber-500 text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-amber-50'}">
                        Perlu Perbaikan
                    </button>
                </div>
            </div>
            <p class="arabic-text text-xl text-slate-900 text-right mb-2.5" lang="ar">${ayah.arab}</p>
            <div class="flex flex-wrap gap-1.5 mb-2.5">
                ${TAJWID_TAGS.map((tag) => {
                    const active = d.tags.includes(tag);
                    return `<button type="button" onclick="toggleAyahTag('${key}', '${tag}')"
                        class="px-2 py-0.5 rounded-full text-[11px] font-medium border transition-colors ${active ? 'bg-amber-500 text-white border-amber-500' : 'bg-white text-slate-600 border-slate-200 hover:border-amber-300'}">${esc(tag)}</button>`;
                }).join('')}
            </div>
            <textarea rows="2" placeholder="Catatan & saran perbaikan untuk Ayat ${ayah.idx}..."
                oninput="app.ayahDraft['${key}'].note = this.value"
                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs focus:outline-none focus:ring-2 focus:ring-emerald-500">${esc(d.note)}</textarea>
        </div>
    `;
}

function setAyahStatus(key, status) {
    app.ayahDraft[key].status = status;
    rerenderAyahCard(key);
}

function toggleAyahTag(key, tag) {
    const arr = app.ayahDraft[key].tags;
    const i = arr.indexOf(tag);
    if (i >= 0) {
        arr.splice(i, 1);
    } else {
        arr.push(tag);
        app.ayahDraft[key].status = 'perlu_perbaikan';
    }
    rerenderAyahCard(key);
}

function rerenderAyahCard(key) {
    const ayah = AL_FATIHAH.find((a) => String(a.idx) === String(key));
    const el = document.getElementById('ayahCard_' + key);
    if (ayah && el) {
        el.outerHTML = renderAyahNoteCard(ayah);
    }
}

function seekAssessVideo(delta) {
    const v = document.getElementById('assessmentVideo');
    if (v) v.currentTime = Math.max(0, (v.currentTime || 0) + delta);
}

function setAssessSpeed(speed, btn) {
    const v = document.getElementById('assessmentVideo');
    if (v) v.playbackRate = speed;
    document.querySelectorAll('.speed-btn').forEach((b) => {
        b.className = 'speed-btn px-2 py-1 rounded-lg font-semibold bg-white border border-slate-200 text-slate-600';
    });
    if (btn) btn.className = 'speed-btn px-2 py-1 rounded-lg font-semibold bg-emerald-700 text-white';
}

function attachPenilaianListeners() {
    const keys = ['tajwid', 'makhraj', 'kelancaran', 'fashahah'];
    const updateDisplay = () => {
        const score = calcWeightedScore(app.scoreDraft, app.settings);
        const kkm = Number(app.settings?.passing_score ?? 75);
        const ok = score >= kkm;
        document.getElementById('finalScoreDisplay').textContent = score;
        document.getElementById('finalPredikat').textContent = getPredikat(score);
        const badge = document.getElementById('finalStatusBadge');
        badge.textContent = ok ? 'LULUS SERTIFIKASI' : 'PERLU PERBAIKAN';
        badge.className = `inline-block mt-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold ${ok ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'}`;
    };
    keys.forEach((k) => {
        const rng = document.getElementById('range_' + k);
        const num = document.getElementById('num_' + k);
        if (!rng || !num) return;
        rng.addEventListener('input', () => {
            const v = Math.max(0, Math.min(100, parseInt(rng.value, 10) || 0));
            num.value = v;
            app.scoreDraft[k] = v;
            updateDisplay();
        });
        num.addEventListener('input', () => {
            const v = Math.max(0, Math.min(100, parseInt(num.value, 10) || 0));
            rng.value = v;
            app.scoreDraft[k] = v;
            updateDisplay();
        });
    });
    const gn = document.getElementById('inputGeneralNotes');
    if (gn) gn.addEventListener('input', () => { app.scoreDraft.general_notes = gn.value; });
}

async function saveAssessment(event, recId, goNext) {
    if (event && event.preventDefault) event.preventDefault();
    try {
        const saved = await apiFetch(`/recordings/${recId}/assess`, {
            method: 'POST',
            json: {
                score_tajwid: app.scoreDraft.tajwid,
                score_makhraj: app.scoreDraft.makhraj,
                score_kelancaran: app.scoreDraft.kelancaran,
                score_fashahah: app.scoreDraft.fashahah,
                ayah_notes: app.ayahDraft,
                general_notes: app.scoreDraft.general_notes,
            },
        });
        const idx = app.recordings.findIndex((r) => r.id === recId);
        if (idx >= 0) app.recordings[idx] = saved;
        showToast(`Penilaian untuk ${saved.student_name} disimpan (Skor ${saved.assessment.final_score}).`, 'success');
        if (goNext) {
            const nextPending = app.recordings.find((r) => r.status === 'menunggu' && r.id !== recId);
            if (nextPending) {
                openPenilaian(nextPending.id);
                return;
            }
            showToast('Semua rekaman dalam antrean sudah dinilai.', 'info');
        }
        renderSidebar();
        document.getElementById('mainContent').innerHTML = renderPenilaianView();
        attachPenilaianListeners();
        lucide.createIcons();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

// ============================================================
// VIEW 5: LAPORAN INDIVIDU (Per-Ayah Breakdown + Certificate)
// ============================================================
function renderLaporanView() {
    const isSantri = app.user.role === 'santri';
    const list = app.recordings.filter((r) => {
        if (app.filters.status === 'menunggu') return r.status === 'menunggu';
        if (app.filters.status === 'sudah_dinilai') return r.status === 'sudah_dinilai';
        return true;
    });

    return `
        <div class="max-w-5xl mx-auto space-y-5 fade-in">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="font-bold text-slate-800">${isSantri ? 'Laporan Hasil Asesmen — ' + esc(app.user.full_name) : 'Rekap Laporan Seluruh Santri'}</h3>
                    <p class="text-xs text-slate-500">${isSantri ? esc(studentMeta(app.user)) + ' · ' : ''}Total ${list.length} rekaman bacaan Surat Al-Fatihah</p>
                </div>
                <button onclick="navigateTo('rekam')" class="px-4 py-2 bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold rounded-xl flex items-center gap-1.5 w-fit">
                    <i data-lucide="plus" class="w-4 h-4"></i> Setor Rekaman Baru
                </button>
            </div>

            ${!isSantri ? renderFilterToolbar() : ''}

            ${list.length === 0 ? `
                <div class="bg-white rounded-2xl border border-slate-200 p-12 text-center">
                    <i data-lucide="file-text" class="w-12 h-12 mx-auto text-slate-300 mb-3"></i>
                    <h4 class="font-bold text-slate-700">Belum Ada Rekaman</h4>
                    <p class="text-sm text-slate-500 mt-1 mb-4">Silakan rekam atau unggah bacaan Surat Al-Fatihah terlebih dahulu.</p>
                    <button onclick="navigateTo('rekam')" class="px-4 py-2.5 bg-emerald-700 text-white text-sm font-semibold rounded-xl">Rekam Sekarang</button>
                </div>
            ` : `
                <div class="space-y-5">
                    ${list.map((r) => {
                        const a = r.assessment;
                        const cert = r.certificate && !r.certificate.revoked_at ? r.certificate : null;
                        const videoOpen = !!app.openVideoIds[r.id];
                        return `
                            <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
                                <div class="px-6 py-4 bg-slate-50/70 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <div class="font-bold text-slate-800">${esc(r.student_name)} <span class="text-xs font-normal text-slate-500">&bull; Percobaan #${r.attempt_number}</span></div>
                                        <div class="text-xs text-slate-500 mt-0.5">${esc(studentMeta(r))} &bull; ${esc(r.created_at)} &bull; ${fmtDur(r.duration_seconds)}</div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button" onclick="toggleInlineVideo(${r.id})" class="px-3 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-slate-700 text-xs font-semibold flex items-center gap-1.5">
                                            <i data-lucide="play-circle" class="w-3.5 h-3.5"></i> ${videoOpen ? 'Tutup Video' : 'Putar Video'}
                                        </button>
                                        ${r.status === 'sudah_dinilai' && a ? `
                                            <span class="px-3 py-1 rounded-full text-xs font-bold ${a.is_passed ? 'bg-emerald-600 text-white' : 'bg-rose-100 text-rose-700'}">
                                                ${a.is_passed ? 'LULUS' : 'Perlu Perbaikan'}
                                            </span>
                                        ` : `
                                            <span class="px-3 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-700">Menunggu Penilaian</span>
                                        `}
                                    </div>
                                </div>

                                ${videoOpen ? `
                                    <div class="bg-slate-900 p-2">
                                        <video src="${esc(r.stream_url)}" controls playsinline preload="metadata" class="w-full max-h-80 mx-auto object-contain rounded-xl"></video>
                                    </div>
                                ` : ''}

                                <div class="p-6">
                                    ${a ? `
                                        <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-5 tabular-nums">
                                            <div class="col-span-2 md:col-span-1 bg-emerald-50 rounded-2xl p-4 text-center border border-emerald-100">
                                                <div class="text-xs font-semibold text-emerald-700">Skor Akhir</div>
                                                <div class="text-3xl font-extrabold text-emerald-800 mt-1">${a.final_score}</div>
                                                <div class="text-[11px] font-medium text-emerald-600 mt-0.5">${esc(a.predicate)}</div>
                                            </div>
                                            <div class="bg-slate-50 rounded-2xl p-4 text-center border border-slate-100">
                                                <div class="text-xs font-medium text-slate-500">Tajwid</div>
                                                <div class="text-2xl font-bold text-slate-800 mt-1">${a.score_tajwid}</div>
                                            </div>
                                            <div class="bg-slate-50 rounded-2xl p-4 text-center border border-slate-100">
                                                <div class="text-xs font-medium text-slate-500">Makharijul Huruf</div>
                                                <div class="text-2xl font-bold text-slate-800 mt-1">${a.score_makhraj}</div>
                                            </div>
                                            <div class="bg-slate-50 rounded-2xl p-4 text-center border border-slate-100">
                                                <div class="text-xs font-medium text-slate-500">Kelancaran</div>
                                                <div class="text-2xl font-bold text-slate-800 mt-1">${a.score_kelancaran}</div>
                                            </div>
                                            <div class="bg-slate-50 rounded-2xl p-4 text-center border border-slate-100">
                                                <div class="text-xs font-medium text-slate-500">Fashahah / Irama</div>
                                                <div class="text-2xl font-bold text-slate-800 mt-1">${a.score_fashahah}</div>
                                            </div>
                                        </div>

                                        <!-- Per-Ayah Evaluation Breakdown -->
                                        <div class="mb-4">
                                            <div class="flex items-center justify-between mb-2.5">
                                                <h4 class="text-xs font-bold uppercase tracking-wider text-slate-600">Catatan & Saran Perbaikan Per Ayat (${esc(a.assessor_name)})</h4>
                                                <span class="text-[11px] text-slate-400 tabular-nums">${esc(a.updated_at)}</span>
                                            </div>
                                            <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200 overflow-hidden">
                                                ${AL_FATIHAH.map((ayah) => {
                                                    const item = a.ayah_notes?.[String(ayah.idx)] || { status: 'baik', tags: [], note: '' };
                                                    const needFix = item.status === 'perlu_perbaikan';
                                                    return `
                                                        <div class="p-3.5 ${needFix ? 'bg-amber-50/50' : 'bg-white'}">
                                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                                <div class="flex items-center gap-2">
                                                                    <span class="w-6 h-6 rounded-full ${needFix ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800'} font-arabic text-xs font-bold flex items-center justify-center">${ayah.num}</span>
                                                                    <span class="text-xs font-bold text-slate-700">Ayat ${ayah.idx}</span>
                                                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold ${needFix ? 'bg-amber-500 text-white' : 'bg-emerald-100 text-emerald-700'}">${needFix ? 'Perlu Perbaikan' : 'Baik'}</span>
                                                                    ${(item.tags || []).map((t) => `<span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-white border border-amber-200 text-amber-800">${esc(t)}</span>`).join('')}
                                                                </div>
                                                                <p class="arabic-text text-lg text-slate-800 text-right ml-auto" lang="ar">${ayah.arab}</p>
                                                            </div>
                                                            ${item.note ? `<p class="text-xs text-slate-700 mt-1.5 pl-8 leading-relaxed">${esc(item.note)}</p>` : ''}
                                                        </div>
                                                    `;
                                                }).join('')}
                                            </div>
                                        </div>

                                        <div class="bg-amber-50/70 border border-amber-200/70 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                            <div>
                                                <div class="flex items-center gap-1.5 text-xs font-bold text-amber-800 mb-1">
                                                    <i data-lucide="message-square-quote" class="w-4 h-4"></i> Catatan Umum
                                                </div>
                                                <p class="text-sm text-slate-700 leading-relaxed">${esc(a.general_notes || 'Silakan perhatikan catatan per ayat di atas dan terus tingkatkan kualitas bacaan.')}</p>
                                            </div>
                                            ${cert ? `
                                                <a href="${esc(cert.url)}" target="_blank" class="shrink-0 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-xs font-bold flex items-center justify-center gap-2 shadow-sm transition-colors">
                                                    <i data-lucide="award" class="w-4 h-4"></i> Lihat & Cetak Sertifikat
                                                </a>
                                            ` : ''}
                                        </div>
                                    ` : `
                                        <div class="flex flex-wrap items-center justify-between gap-3">
                                            <div class="flex items-center gap-3 text-slate-500 text-sm">
                                                <i data-lucide="hourglass" class="w-5 h-5 text-amber-500 shrink-0"></i>
                                                <span>Rekaman bacaan telah diterima dan sedang menunggu evaluasi dari Ustadz / Ustadzah.</span>
                                            </div>
                                            ${(app.user.role === 'admin' || (app.user.role === 'santri' && r.status === 'menunggu')) ? `
                                                <button type="button" onclick="deleteRecording(${r.id})" class="px-3 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold">Hapus</button>
                                            ` : ''}
                                        </div>
                                    `}
                                </div>
                            </div>
                        `;
                    }).join('')}
                </div>
            `}
        </div>
    `;
}

function toggleInlineVideo(recId) {
    app.openVideoIds[recId] = !app.openVideoIds[recId];
    document.getElementById('mainContent').innerHTML = renderLaporanView();
    lucide.createIcons();
}

async function deleteRecording(recId) {
    confirmModal('Hapus Rekaman?', 'Video rekaman yang dihapus tidak dapat dikembalikan.', async () => {
        try {
            await apiFetch(`/recordings/${recId}`, { method: 'DELETE' });
            showToast('Rekaman berhasil dihapus.', 'success');
            await refreshCurrentView();
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
}

// ============================================================
// VIEW 6: MANAJEMEN PENGGUNA & MASTER ROMBEL (Admin)
// ============================================================
function renderManajemenView() {
    return `
        <div class="max-w-6xl mx-auto space-y-5 fade-in">
            <!-- Quick KKM Card -->
            <div class="bg-white p-5 rounded-2xl border border-emerald-200 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h3 class="font-bold text-emerald-900">Pengaturan Standar Nilai Lulus (KKM)</h3>
                    <p class="text-xs text-slate-500">Santri dengan skor akhir &ge; standar ini otomatis <strong>LULUS</strong> dan berhak atas Sertifikat Tahsin.</p>
                </div>
                <div class="flex items-center gap-2">
                    <input id="quickKkmInput" type="number" min="0" max="100" value="${esc(app.settings?.passing_score ?? 75)}"
                        class="w-20 rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold text-center text-emerald-800 tabular-nums">
                    <button type="button" onclick="saveQuickKkm()" class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold rounded-xl transition-colors">Simpan KKM</button>
                </div>
            </div>

            <!-- Tabs -->
            <div class="flex items-center gap-2">
                <button onclick="app.mgmtTab='users'; refreshCurrentView()" class="px-4 py-2 rounded-xl text-sm font-semibold ${app.mgmtTab === 'users' ? 'bg-emerald-800 text-white' : 'bg-white border border-slate-200 text-slate-600'}">Daftar Pengguna (${app.users.length})</button>
                <button onclick="app.mgmtTab='rombels'; refreshCurrentView()" class="px-4 py-2 rounded-xl text-sm font-semibold ${app.mgmtTab === 'rombels' ? 'bg-emerald-800 text-white' : 'bg-white border border-slate-200 text-slate-600'}">Master Rombel (${app.rombels.length})</button>
            </div>

            ${app.mgmtTab === 'rombels' ? renderRombelTab() : renderUsersTab()}
        </div>
    `;
}

function renderUsersTab() {
    return `
        <div class="space-y-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-slate-800">Daftar Pengguna</h3>
                        <p class="text-xs text-slate-500">Kelola akun Santri (Kholaqoh A/B/C, Rombel, Program), Ustadz/Penilai, dan Admin</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" onclick="openImportCsvModal()" class="px-3.5 py-2.5 bg-white hover:bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs font-semibold rounded-xl flex items-center gap-1.5 transition-colors">
                            <i data-lucide="upload" class="w-4 h-4"></i> Import CSV
                        </button>
                        <button type="button" onclick="exportStudentsCsv()" class="px-3.5 py-2.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-semibold rounded-xl flex items-center gap-1.5 transition-colors">
                            <i data-lucide="download" class="w-4 h-4"></i> Export CSV
                        </button>
                        <button onclick="openUserModal(null)" class="px-4 py-2.5 bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold rounded-xl flex items-center gap-2 w-fit shadow-sm">
                            <i data-lucide="user-plus" class="w-4 h-4"></i> Tambah Pengguna
                        </button>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2.5 pt-3 border-t border-slate-100">
                    <select onchange="app.userFilters.role=this.value; refreshCurrentView()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs">
                        <option value="">Semua Peran</option>
                        <option value="santri" ${app.userFilters.role === 'santri' ? 'selected' : ''}>Santri / Murid</option>
                        <option value="penilai" ${app.userFilters.role === 'penilai' ? 'selected' : ''}>Ustadz / Penilai</option>
                        <option value="admin" ${app.userFilters.role === 'admin' ? 'selected' : ''}>Admin</option>
                    </select>
                    <select onchange="app.userFilters.kelas=this.value; refreshCurrentView()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs">
                        <option value="">Semua Kholaqoh</option>
                        ${['A', 'B', 'C', 'Umum'].map((k) => `<option value="${k}" ${app.userFilters.kelas === k ? 'selected' : ''}>Kholaqoh ${k}</option>`).join('')}
                    </select>
                    <select onchange="app.userFilters.program=this.value; refreshCurrentView()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs">
                        <option value="">Semua Program</option>
                        <option value="Unggulan" ${app.userFilters.program === 'Unggulan' ? 'selected' : ''}>Unggulan</option>
                        <option value="Reguler" ${app.userFilters.program === 'Reguler' ? 'selected' : ''}>Reguler</option>
                    </select>
                    <select onchange="app.userFilters.rombel_id=this.value; refreshCurrentView()" class="bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs">
                        <option value="">Semua Rombel</option>
                        <option value="none" ${app.userFilters.rombel_id === 'none' ? 'selected' : ''}>Belum Ada Rombel</option>
                        ${app.rombels.map((rm) => `<option value="${rm.id}" ${String(app.userFilters.rombel_id) === String(rm.id) ? 'selected' : ''}>${esc(rm.name)}</option>`).join('')}
                    </select>
                    <div class="flex gap-1.5">
                        <input id="userSearchInput" type="search" value="${esc(app.userFilters.q)}" placeholder="Cari nama / NIS..."
                            onkeydown="if(event.key==='Enter'){app.userFilters.q=this.value.trim(); refreshCurrentView();}"
                            class="flex-1 min-w-0 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs">
                        <button type="button" onclick="app.userFilters.q=document.getElementById('userSearchInput').value.trim(); refreshCurrentView()" class="px-3 py-2 rounded-xl bg-emerald-700 text-white text-xs font-semibold">Cari</button>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                            <tr>
                                <th class="px-5 py-3.5 font-semibold">Nama Lengkap</th>
                                <th class="px-5 py-3.5 font-semibold">NIS / NIP</th>
                                <th class="px-5 py-3.5 font-semibold">Peran</th>
                                <th class="px-5 py-3.5 font-semibold">Kholaqoh / Rombel / Program / Cakupan</th>
                                <th class="px-5 py-3.5 font-semibold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            ${app.users.map((u) => {
                                let detail = '';
                                if (u.role === 'santri') {
                                    detail = `<div class="text-xs text-slate-700 font-medium">${esc(studentMeta(u))}</div>`
                                        + (!u.rombel_name ? '<div class="text-[10px] text-amber-600">Rombel belum diisi</div>' : '');
                                } else if (u.role === 'penilai') {
                                    const scopeMap = { putra: 'Santri Putra', putri: 'Santri Putri', all: 'Semua Santri', assigned: 'Penugasan Khusus' };
                                    detail = `<div class="text-xs text-slate-700">${esc(u.jabatan || 'Penguji Tahsin')}</div><div class="text-[11px] text-emerald-700 font-medium">Akses: ${scopeMap[u.assessor_scope] || u.assessor_scope}</div>`;
                                } else {
                                    detail = `<div class="text-xs text-slate-700">${esc(u.jabatan || 'Admin')}</div>`;
                                }
                                return `
                                    <tr class="hover:bg-slate-50/70 ${u.is_active ? '' : 'opacity-50'}">
                                        <td class="px-5 py-3.5 font-semibold text-slate-800">${esc(u.full_name)} ${!u.is_active ? '<span class="text-[10px] text-rose-600">(Nonaktif)</span>' : ''}</td>
                                        <td class="px-5 py-3.5 text-slate-500 font-mono text-xs">${esc(u.username)}</td>
                                        <td class="px-5 py-3.5">
                                            ${u.role === 'santri' ? '<span class="px-2.5 py-1 rounded-full text-xs font-medium bg-emerald-100 text-emerald-700">Santri</span>' : ''}
                                            ${u.role === 'penilai' ? '<span class="px-2.5 py-1 rounded-full text-xs font-medium bg-amber-100 text-amber-700">Penilai</span>' : ''}
                                            ${u.role === 'admin' ? '<span class="px-2.5 py-1 rounded-full text-xs font-medium bg-teal-100 text-teal-700">Admin</span>' : ''}
                                        </td>
                                        <td class="px-5 py-3.5">${detail}</td>
                                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                            <button onclick="openUserModal(${u.id})" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold mr-1">Edit</button>
                                            <button onclick="openResetPassModal(${u.id}, '${esc(u.full_name).replace(/'/g, '')}')" class="px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-semibold mr-1">Reset PW</button>
                                            ${u.id !== app.user.id ? `<button onclick="deleteUser(${u.id}, '${esc(u.full_name).replace(/'/g, '')}')" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold">Hapus</button>` : ''}
                                        </td>
                                    </tr>
                                `;
                            }).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    `;
}

function renderRombelTab() {
    return `
        <div class="space-y-4">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h3 class="font-bold text-slate-800">Master Rombel</h3>
                    <p class="text-xs text-slate-500">Tambahkan nama rombel sesuai pembagian Wikrama IBS kapan saja. Setelah dibuat, rombel otomatis muncul di form santri & filter.</p>
                </div>
                <button onclick="openRombelModal(null)" class="px-4 py-2.5 bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold rounded-xl flex items-center gap-2 w-fit shadow-sm">
                    <i data-lucide="plus" class="w-4 h-4"></i> Tambah Rombel
                </button>
            </div>
            <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-slate-50 text-slate-500 text-xs uppercase">
                            <tr>
                                <th class="px-6 py-3.5 font-semibold">Nama Rombel</th>
                                <th class="px-6 py-3.5 font-semibold">Kholaqoh</th>
                                <th class="px-6 py-3.5 font-semibold">Program</th>
                                <th class="px-6 py-3.5 font-semibold">Gender</th>
                                <th class="px-6 py-3.5 font-semibold">Tahun Ajaran</th>
                                <th class="px-6 py-3.5 font-semibold text-center">Santri</th>
                                <th class="px-6 py-3.5 font-semibold text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            ${app.rombels.length === 0 ? `
                                <tr><td colspan="7" class="px-6 py-10 text-center text-slate-400">Belum ada rombel. Klik <strong>Tambah Rombel</strong> untuk menambahkan nanti.</td></tr>
                            ` : app.rombels.map((rm) => `
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-6 py-3.5 font-semibold text-slate-800">${esc(rm.name)}</td>
                                    <td class="px-6 py-3.5">Kholaqoh ${esc(rm.kelas)}</td>
                                    <td class="px-6 py-3.5"><span class="px-2 py-0.5 rounded-full text-xs font-medium ${rm.program === 'Unggulan' ? 'bg-amber-100 text-amber-800' : 'bg-slate-100 text-slate-600'}">${esc(rm.program)}</span></td>
                                    <td class="px-6 py-3.5 capitalize">${esc(rm.gender)}</td>
                                    <td class="px-6 py-3.5 text-slate-500 tabular-nums">${esc(rm.academic_year)}</td>
                                    <td class="px-6 py-3.5 text-center tabular-nums font-semibold">${rm.student_count}</td>
                                    <td class="px-6 py-3.5 text-right whitespace-nowrap">
                                        <button onclick="openRombelModal(${rm.id})" class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold mr-1">Edit</button>
                                        <button onclick="deleteRombel(${rm.id}, '${esc(rm.name).replace(/'/g, '')}')" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-semibold">Hapus</button>
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    `;
}

async function saveQuickKkm() {
    const val = parseInt(document.getElementById('quickKkmInput').value, 10);
    try {
        const res = await apiFetch('/settings', { method: 'POST', json: { passing_score: val } });
        app.settings = res.public_settings;
        showToast(`Standar nilai lulus (KKM) diperbarui menjadi ${val}.`, 'success');
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function openRombelModal(id) {
    const rm = id ? app.rombels.find((x) => x.id === id) : null;
    openModal(rm ? 'Edit Rombel' : 'Tambah Rombel Baru', `
        <form onsubmit="submitRombelForm(event, ${rm ? rm.id : 'null'})" class="space-y-4">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Rombel</label>
                <input id="rmName" type="text" required value="${esc(rm?.name || '')}" placeholder="Contoh: Rombel Al-Kindi 1" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Kholaqoh</label>
                    <select id="rmKelas" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        ${['A', 'B', 'C', 'Umum'].map((k) => `<option value="${k}" ${(rm?.kelas || 'A') === k ? 'selected' : ''}>Kholaqoh ${k}</option>`).join('')}
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Program</label>
                    <select id="rmProgram" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="Unggulan" ${(rm?.program || 'Unggulan') === 'Unggulan' ? 'selected' : ''}>Unggulan</option>
                        <option value="Reguler" ${rm?.program === 'Reguler' ? 'selected' : ''}>Reguler</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Gender</label>
                    <select id="rmGender" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="putra" ${rm?.gender === 'putra' ? 'selected' : ''}>Putra</option>
                        <option value="putri" ${rm?.gender === 'putri' ? 'selected' : ''}>Putri</option>
                        <option value="campuran" ${(rm?.gender || 'campuran') === 'campuran' ? 'selected' : ''}>Campuran</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Tahun Ajaran</label>
                    <input id="rmYear" type="text" value="${esc(rm?.academic_year || app.settings?.academic_year || '2026/2027')}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-sm font-semibold">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">Simpan</button>
            </div>
        </form>
    `);
}

async function submitRombelForm(e, id) {
    e.preventDefault();
    const body = {
        name: document.getElementById('rmName').value.trim(),
        kelas: document.getElementById('rmKelas').value,
        program: document.getElementById('rmProgram').value,
        gender: document.getElementById('rmGender').value,
        academic_year: document.getElementById('rmYear').value.trim(),
    };
    try {
        if (id) {
            await apiFetch(`/rombels/${id}`, { method: 'PUT', json: body });
        } else {
            await apiFetch('/rombels', { method: 'POST', json: body });
        }
        closeModal();
        showToast('Data rombel berhasil disimpan.', 'success');
        await refreshCurrentView();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function deleteRombel(id, name) {
    confirmModal('Hapus Rombel?', `Rombel "${name}" akan dihapus. Santri yang terhubung tidak terhapus, hanya kolom rombelnya dikosongkan.`, async () => {
        try {
            await apiFetch(`/rombels/${id}`, { method: 'DELETE' });
            showToast('Rombel berhasil dihapus.', 'success');
            await refreshCurrentView();
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
}

function openUserModal(id) {
    const u = id ? app.users.find((x) => x.id === id) : null;
    const role = u?.role || 'santri';
    const firstAssign = u?.assignments?.[0] || {};
    openModal(u ? 'Edit Pengguna' : 'Tambah Pengguna Baru', `
        <form onsubmit="submitUserForm(event, ${u ? u.id : 'null'})" class="space-y-3.5">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Lengkap</label>
                    <input id="ufName" type="text" required value="${esc(u?.full_name || '')}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">NIS / NIP / Username</label>
                    <input id="ufUsername" type="text" required value="${esc(u?.username || '')}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono">
                </div>
            </div>
            ${!u ? `
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Password Awal (min. 6 karakter)</label>
                    <input id="ufPassword" type="password" required minlength="6" placeholder="Contoh: santri123" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                </div>
            ` : ''}
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Peran</label>
                    <select id="ufRole" onchange="toggleUserModalFields()" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="santri" ${role === 'santri' ? 'selected' : ''}>Santri / Murid</option>
                        <option value="penilai" ${role === 'penilai' ? 'selected' : ''}>Ustadz / Ustadzah (Penilai)</option>
                        <option value="admin" ${role === 'admin' ? 'selected' : ''}>Admin / Pimpinan</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Gender</label>
                    <select id="ufGender" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        <option value="L" ${(u?.gender || 'L') === 'L' ? 'selected' : ''}>Putra (L)</option>
                        <option value="P" ${u?.gender === 'P' ? 'selected' : ''}>Putri (P)</option>
                    </select>
                </div>
            </div>

            <!-- Santri Fields -->
            <div id="ufSantriFields" class="${role === 'santri' ? '' : 'hidden'} space-y-3 rounded-xl bg-emerald-50/50 border border-emerald-100 p-3">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Kholaqoh</label>
                        <select id="ufKelas" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                            ${['A', 'B', 'C', 'Umum'].map((k) => `<option value="${k}" ${(u?.kelas || 'A') === k ? 'selected' : ''}>Kholaqoh ${k}</option>`).join('')}
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Program</label>
                        <select id="ufProgram" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                            <option value="Unggulan" ${(u?.program || 'Unggulan') === 'Unggulan' ? 'selected' : ''}>Unggulan</option>
                            <option value="Reguler" ${u?.program === 'Reguler' ? 'selected' : ''}>Reguler</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Rombel (Opsional, bisa diisi nanti)</label>
                    <select id="ufRombel" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                        <option value="">— Belum diisi —</option>
                        ${app.rombels.map((rm) => `<option value="${rm.id}" ${Number(u?.rombel_id) === rm.id ? 'selected' : ''}>${esc(rm.name)} (Kholaqoh ${esc(rm.kelas)} · ${esc(rm.program)})</option>`).join('')}
                    </select>
                </div>
            </div>

            <!-- Staff Fields -->
            <div id="ufStaffFields" class="${role !== 'santri' ? '' : 'hidden'} space-y-3 rounded-xl bg-amber-50/50 border border-amber-100 p-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-600 mb-1">Jabatan / Keterangan</label>
                    <input id="ufJabatan" type="text" value="${esc(u?.jabatan || '')}" placeholder="Contoh: Penguji Tahsin Putra" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                </div>
                <div id="ufPenilaiScopeWrap" class="${role === 'penilai' ? '' : 'hidden'} space-y-2.5">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600 mb-1">Cakupan Akses Video Santri</label>
                        <select id="ufScope" onchange="toggleUserModalFields()" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm">
                            <option value="putra" ${u?.assessor_scope === 'putra' ? 'selected' : ''}>Semua Santri Putra</option>
                            <option value="putri" ${u?.assessor_scope === 'putri' ? 'selected' : ''}>Semua Santri Putri</option>
                            <option value="assigned" ${(u?.assessor_scope || 'putra') === 'assigned' ? 'selected' : ''}>Penugasan Kholaqoh / Rombel / Program</option>
                            <option value="all" ${u?.assessor_scope === 'all' ? 'selected' : ''}>Semua Santri (Putra & Putri)</option>
                        </select>
                    </div>
                    <div id="ufAssignWrap" class="${u?.assessor_scope === 'assigned' ? '' : 'hidden'} grid grid-cols-2 gap-2">
                        <select id="ufAssKelas" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                            <option value="">Semua Kholaqoh</option>
                            ${['A', 'B', 'C', 'Umum'].map((k) => `<option value="${k}" ${firstAssign.kelas === k ? 'selected' : ''}>Kholaqoh ${k}</option>`).join('')}
                        </select>
                        <select id="ufAssProgram" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                            <option value="">Semua Program</option>
                            <option value="Unggulan" ${firstAssign.program === 'Unggulan' ? 'selected' : ''}>Unggulan</option>
                            <option value="Reguler" ${firstAssign.program === 'Reguler' ? 'selected' : ''}>Reguler</option>
                        </select>
                        <select id="ufAssGender" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                            <option value="">Putra & Putri</option>
                            <option value="putra" ${firstAssign.gender === 'putra' ? 'selected' : ''}>Hanya Putra</option>
                            <option value="putri" ${firstAssign.gender === 'putri' ? 'selected' : ''}>Hanya Putri</option>
                        </select>
                        <select id="ufAssRombel" class="rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                            <option value="">Semua Rombel</option>
                            ${app.rombels.map((rm) => `<option value="${rm.id}" ${Number(firstAssign.rombel_id) === rm.id ? 'selected' : ''}>${esc(rm.name)}</option>`).join('')}
                        </select>
                    </div>
                </div>
            </div>

            ${u ? `
                <label class="inline-flex items-center gap-2 text-xs text-slate-600 cursor-pointer">
                    <input id="ufActive" type="checkbox" ${u.is_active ? 'checked' : ''} class="accent-emerald-700"> Akun Aktif
                </label>
            ` : ''}

            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-sm font-semibold">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold">Simpan Pengguna</button>
            </div>
        </form>
    `, 'max-w-lg');
}

function toggleUserModalFields() {
    const role = document.getElementById('ufRole').value;
    const scope = document.getElementById('ufScope').value;
    document.getElementById('ufSantriFields').classList.toggle('hidden', role !== 'santri');
    document.getElementById('ufStaffFields').classList.toggle('hidden', role === 'santri');
    document.getElementById('ufPenilaiScopeWrap').classList.toggle('hidden', role !== 'penilai');
    document.getElementById('ufAssignWrap').classList.toggle('hidden', role !== 'penilai' || scope !== 'assigned');
}

async function submitUserForm(e, id) {
    e.preventDefault();
    const role = document.getElementById('ufRole').value;
    const body = {
        full_name: document.getElementById('ufName').value.trim(),
        username: document.getElementById('ufUsername').value.trim(),
        role,
        gender: document.getElementById('ufGender').value,
    };
    if (!id) body.password = document.getElementById('ufPassword').value;
    if (id && document.getElementById('ufActive')) body.is_active = document.getElementById('ufActive').checked;

    if (role === 'santri') {
        body.kelas = document.getElementById('ufKelas').value;
        body.program = document.getElementById('ufProgram').value;
        body.rombel_id = document.getElementById('ufRombel').value || null;
    } else {
        body.jabatan = document.getElementById('ufJabatan').value.trim();
        if (role === 'penilai') {
            body.assessor_scope = document.getElementById('ufScope').value;
            if (body.assessor_scope === 'assigned') {
                body.assignments = [{
                    kelas: document.getElementById('ufAssKelas').value || null,
                    program: document.getElementById('ufAssProgram').value || null,
                    gender: document.getElementById('ufAssGender').value || null,
                    rombel_id: document.getElementById('ufAssRombel').value || null,
                }];
            }
        }
    }
    try {
        if (id) {
            await apiFetch(`/users/${id}`, { method: 'PUT', json: body });
        } else {
            await apiFetch('/users', { method: 'POST', json: body });
        }
        closeModal();
        showToast('Data pengguna berhasil disimpan.', 'success');
        await refreshCurrentView();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function openResetPassModal(id, name) {
    openModal('Reset Password — ' + name, `
        <form onsubmit="submitResetPass(event, ${id})" class="space-y-4">
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Password Baru (min. 6 karakter)</label>
                <input id="rpNew" type="text" required minlength="6" placeholder="Contoh: santri2026" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono">
            </div>
            <div class="flex justify-end gap-2">
                <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-sm font-semibold">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold">Reset Password</button>
            </div>
        </form>
    `);
}

async function submitResetPass(e, id) {
    e.preventDefault();
    try {
        await apiFetch(`/users/${id}/reset-password`, {
            method: 'POST',
            json: { new_password: document.getElementById('rpNew').value },
        });
        closeModal();
        showToast('Password pengguna berhasil direset.', 'success');
    } catch (err) {
        showToast(err.message, 'error');
    }
}

function deleteUser(id, name) {
    confirmModal('Hapus Pengguna?', `Akun "${name}" beserta riwayat rekaman miliknya akan dihapus permanen.`, async () => {
        try {
            await apiFetch(`/users/${id}`, { method: 'DELETE' });
            showToast('Pengguna berhasil dihapus.', 'success');
            await refreshCurrentView();
        } catch (err) {
            showToast(err.message, 'error');
        }
    });
}

function exportStudentsCsv() {
    const qs = buildQuery({
        kelas: app.userFilters.kelas,
        program: app.userFilters.program,
        rombel_id: app.userFilters.rombel_id,
        q: app.userFilters.q,
    });
    window.location.href = '/api/students/export-csv' + qs;
}

function openImportCsvModal() {
    openModal('Import Data Siswa (CSV)', `
        <form onsubmit="submitImportCsv(event)" class="space-y-4">
            <div class="rounded-xl bg-emerald-50 border border-emerald-100 p-3.5 text-xs text-emerald-900 space-y-1.5">
                <div class="font-bold">Format Kolom CSV (mendukung pemisah koma <code>,</code> maupun titik koma <code>;</code> Excel Indonesia)</div>
                <p>Wajib: <code class="font-mono bg-white px-1 rounded">nis</code>, <code class="font-mono bg-white px-1 rounded">nama_lengkap</code>, <code class="font-mono bg-white px-1 rounded">gender</code> (Putra/Putri atau L/P), <code class="font-mono bg-white px-1 rounded">kholaqoh</code> (A/B/C/Umum)</p>
                <p>Opsional: <code class="font-mono bg-white px-1 rounded">program</code> (Unggulan/Reguler, default Reguler), <code class="font-mono bg-white px-1 rounded">rombel</code> (otomatis dibuat jika belum ada), <code class="font-mono bg-white px-1 rounded">password</code> (otomatis = NIS jika &ge; 6 karakter, atau <code class="font-mono bg-white px-1 rounded">santri123</code>)</p>
                <a href="/api/students/template-csv" class="inline-flex items-center gap-1.5 mt-1 font-semibold text-emerald-700 hover:underline">
                    <i data-lucide="file-down" class="w-3.5 h-3.5"></i> Download Template CSV
                </a>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-600 mb-1">Pilih File CSV (maks. 5 MB)</label>
                <input id="csvFileInput" type="file" required accept=".csv,text/csv,.txt" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs bg-white">
            </div>
            <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                <input id="csvUpdateDup" type="checkbox" class="accent-emerald-700">
                Perbarui data siswa jika NIS sudah terdaftar
            </label>
            <div id="csvImportResult" class="hidden"></div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-sm font-semibold">Tutup</button>
                <button id="btnSubmitCsv" type="submit" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:bg-slate-400 text-white text-sm font-semibold">Proses Import</button>
            </div>
        </form>
    `, 'max-w-lg');
}

async function submitImportCsv(e) {
    e.preventDefault();
    const input = document.getElementById('csvFileInput');
    const file = input?.files?.[0];
    if (!file) {
        showToast('Pilih file CSV terlebih dahulu.', 'error');
        return;
    }
    const btn = document.getElementById('btnSubmitCsv');
    const resBox = document.getElementById('csvImportResult');
    btn.disabled = true;
    btn.textContent = 'Memproses...';

    const fd = new FormData();
    fd.append('csv', file);
    fd.append('on_duplicate', document.getElementById('csvUpdateDup').checked ? 'update' : 'skip');

    try {
        const res = await apiFetch('/students/import-csv', { method: 'POST', body: fd });
        resBox.className = 'rounded-xl border border-emerald-200 bg-emerald-50 p-3.5 text-xs text-emerald-900 space-y-1.5';
        resBox.innerHTML = `
            <div class="font-bold">Hasil Import CSV</div>
            <div class="tabular-nums">Ditambahkan: <strong>${res.imported}</strong> &bull; Diperbarui: <strong>${res.updated}</strong> &bull; Dilewati: <strong>${res.skipped}</strong> &bull; Rombel baru: <strong>${res.created_rombels}</strong></div>
            ${res.error_count > 0 ? `
                <div class="mt-2 pt-2 border-t border-emerald-200 text-rose-700 space-y-0.5 max-h-32 overflow-y-auto">
                    <div class="font-semibold">Gagal diproses (${res.error_count} baris):</div>
                    ${res.errors.map((err) => `<div>&bull; ${esc(err)}</div>`).join('')}
                </div>
            ` : ''}
        `;
        resBox.classList.remove('hidden');
        showToast(`Import selesai: ${res.imported} ditambah, ${res.updated} diperbarui.`, 'success');
        app.rombels = await apiFetch('/rombels');
        app.users = await apiFetch('/users' + buildQuery(app.userFilters));
        const main = document.getElementById('mainContent');
        if (app.view === 'manajemen' && main) {
            main.innerHTML = renderManajemenView();
            lucide.createIcons();
        }
    } catch (err) {
        resBox.className = 'rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700';
        resBox.textContent = err.message;
        resBox.classList.remove('hidden');
    } finally {
        btn.disabled = false;
        btn.textContent = 'Proses Import';
    }
}

// ============================================================
// VIEW 7: PENGATURAN SISTEM & GOOGLE DRIVE EDU (Admin)
// ============================================================
function renderPengaturanView() {
    const s = app.adminSettings || {};
    const cred = s.gdrive_credential || { configured: false };
    const wSum = Number(s.weight_tajwid || 25) + Number(s.weight_makhraj || 25) + Number(s.weight_kelancaran || 25) + Number(s.weight_fashahah || 25);

    return `
        <div class="max-w-4xl mx-auto space-y-6 fade-in">
            <!-- Profile & Certificate Assets -->
            <form onsubmit="saveGeneralSettings(event)" class="space-y-6">
                <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-4">
                    <div>
                        <h3 class="font-bold text-lg text-slate-800">Profil Lembaga & Sertifikat</h3>
                        <p class="text-xs text-slate-500">Data ini ditampilkan pada halaman login, footer, dan Sertifikat Tahsin PDF.</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Lembaga</label>
                            <input id="stInstName" type="text" value="${esc(s.institution_name)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Singkat</label>
                            <input id="stInstShort" type="text" value="${esc(s.institution_short)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Alamat Lembaga</label>
                            <input id="stInstAddr" type="text" value="${esc(s.institution_address)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Pimpinan (Penandatangan)</label>
                            <input id="stHeadName" type="text" value="${esc(s.headmaster_name)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Jabatan Pimpinan</label>
                            <input id="stHeadTitle" type="text" value="${esc(s.headmaster_title)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Tahun Ajaran</label>
                            <input id="stYear" type="text" value="${esc(s.academic_year)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Prefix Nomor Sertifikat</label>
                            <input id="stPrefix" type="text" value="${esc(s.certificate_prefix)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-3 border-t border-slate-100">
                        ${[
                            { type: 'logo', label: 'Logo Lembaga', file: s.logo_file },
                            { type: 'signature', label: 'Tanda Tangan Digital', file: s.signature_file },
                            { type: 'stamp', label: 'Stempel Lembaga', file: s.stamp_file },
                        ].map((a) => `
                            <div class="rounded-xl border border-slate-200 p-3 text-center">
                                <div class="text-xs font-semibold text-slate-700 mb-2">${a.label}</div>
                                <div class="h-16 flex items-center justify-center bg-slate-50 rounded-lg mb-2 overflow-hidden">
                                    ${a.file ? `<img src="/api/assets/${esc(a.file)}" alt="${a.label}" class="max-h-14 object-contain">` : '<span class="text-[11px] text-slate-400">Belum diunggah</span>'}
                                </div>
                                <label class="cursor-pointer inline-block px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-xs font-semibold text-slate-700">
                                    Upload PNG/JPG
                                    <input type="file" accept="image/png,image/jpeg,image/webp" onchange="uploadCertAsset('${a.type}', event)" class="hidden">
                                </label>
                            </div>
                        `).join('')}
                    </div>
                </div>

                <!-- Exam & Rubric Weights -->
                <div class="bg-white rounded-3xl border border-slate-200 shadow-sm p-6 space-y-4">
                    <div>
                        <h3 class="font-bold text-lg text-slate-800">Pengaturan Ujian & Bobot Rubrik</h3>
                        <p class="text-xs text-slate-500">Total bobot keempat aspek penilaian harus tepat 100%.</p>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Standar Nilai Lulus (KKM)</label>
                            <input id="stKkm" type="number" min="0" max="100" value="${esc(s.passing_score)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-bold text-emerald-800 tabular-nums">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Mode Teks Al-Fatihah</label>
                            <select id="stExamMode" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                                <option value="bin_nazhar" ${s.exam_mode === 'bin_nazhar' ? 'selected' : ''}>Bin-Nazhar (Teks Tampil)</option>
                                <option value="bil_ghaib" ${s.exam_mode === 'bil_ghaib' ? 'selected' : ''}>Bil-Ghaib (Tutup Saat Rekam)</option>
                                <option value="student_choice" ${s.exam_mode === 'student_choice' ? 'selected' : ''}>Pilihan Santri</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Maks Durasi (detik)</label>
                            <input id="stMaxDur" type="number" min="30" max="600" value="${esc(s.max_duration_seconds)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm tabular-nums">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Maks Upload (MB)</label>
                            <input id="stMaxMb" type="number" min="5" max="250" value="${esc(s.max_upload_mb)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm tabular-nums">
                        </div>
                    </div>

                    <div class="pt-3 border-t border-slate-100">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-semibold text-slate-700">Bobot Penilaian (%)</span>
                            <span id="weightSumBadge" class="text-xs font-bold tabular-nums px-2.5 py-0.5 rounded-full ${wSum === 100 ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'}">Total: ${wSum}%</span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-500 mb-1">Tajwid</label>
                                <input id="stWTajwid" type="number" min="0" max="100" value="${esc(s.weight_tajwid)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm tabular-nums">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-500 mb-1">Makhraj</label>
                                <input id="stWMakhraj" type="number" min="0" max="100" value="${esc(s.weight_makhraj)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm tabular-nums">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-500 mb-1">Kelancaran</label>
                                <input id="stWKelancaran" type="number" min="0" max="100" value="${esc(s.weight_kelancaran)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm tabular-nums">
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-500 mb-1">Fashahah</label>
                                <input id="stWFashahah" type="number" min="0" max="100" value="${esc(s.weight_fashahah)}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm tabular-nums">
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Storage: Google Drive Edu -->
                <div class="bg-white rounded-3xl border border-emerald-200 shadow-sm p-6 space-y-4">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <h3 class="font-bold text-lg text-emerald-900">Penyimpanan Video — Google Drive Edu</h3>
                            <p class="text-xs text-slate-500">Menggunakan <strong>Shared Drive + Service Account</strong> resmi (100% legal & privat, tidak dibagikan ke publik).</p>
                        </div>
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600">DB: ${esc((s.db_driver || 'sqlite').toUpperCase())}</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Driver Penyimpanan Aktif</label>
                            <select id="stDriver" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold">
                                <option value="local" ${s.storage_driver === 'local' ? 'selected' : ''}>Penyimpanan Lokal Server (Pengujian)</option>
                                <option value="gdrive" ${s.storage_driver === 'gdrive' ? 'selected' : ''}>Google Drive for Education (Shared Drive)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Nama Folder Root di Shared Drive</label>
                            <input id="stGdriveRoot" type="text" value="${esc(s.gdrive_root_folder_name || 'ASSET_AlFatihah')}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-600 mb-1">Shared Drive ID</label>
                            <input id="stGdriveId" type="text" value="${esc(s.gdrive_shared_drive_id || '')}" placeholder="Contoh: 0APxxxxxxxxxxxxxxxxUk9PVA" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm font-mono">
                        </div>
                    </div>

                    <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="text-xs">
                            <div class="font-semibold text-slate-800">File JSON Service Account Google Cloud</div>
                            ${cred.configured
                                ? `<div class="text-emerald-700 font-medium mt-0.5">Tersimpan aman di luar webroot &bull; <span class="font-mono">${esc(cred.client_email)}</span></div>`
                                : `<div class="text-amber-700 mt-0.5">Belum diunggah. Unggah kunci JSON dari Google Cloud Console untuk mengaktifkan Drive Edu.</div>`}
                        </div>
                        <label class="shrink-0 cursor-pointer px-3.5 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-100 text-xs font-semibold text-slate-700">
                            ${cred.configured ? 'Ganti JSON' : 'Upload JSON'}
                            <input type="file" accept=".json,application/json" onchange="uploadGdriveCredentials(event)" class="hidden">
                        </label>
                    </div>

                    <div class="flex flex-wrap items-center gap-3">
                        <button type="button" onclick="testGdriveConnection()" class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold flex items-center gap-2">
                            <i data-lucide="plug-zap" class="w-4 h-4"></i> Uji Koneksi Google Drive
                        </button>
                        <span class="text-xs text-slate-500">Lihat panduan lengkap di <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded">docs/PANDUAN_GOOGLE_DRIVE_EDU.md</code></span>
                    </div>
                    <div id="gdriveTestResult" class="hidden"></div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-6 py-3 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-semibold flex items-center gap-2 shadow-sm">
                        <i data-lucide="save" class="w-4 h-4"></i> Simpan Semua Pengaturan
                    </button>
                </div>
            </form>
        </div>
    `;
}

function attachSettingsWeightListeners() {
    const ids = ['stWTajwid', 'stWMakhraj', 'stWKelancaran', 'stWFashahah'];
    const recalc = () => {
        const sum = ids.reduce((acc, id) => acc + (parseInt(document.getElementById(id)?.value, 10) || 0), 0);
        const badge = document.getElementById('weightSumBadge');
        if (!badge) return;
        badge.textContent = `Total: ${sum}%`;
        badge.className = `text-xs font-bold tabular-nums px-2.5 py-0.5 rounded-full ${sum === 100 ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'}`;
    };
    ids.forEach((id) => document.getElementById(id)?.addEventListener('input', recalc));
}

async function saveGeneralSettings(e) {
    e.preventDefault();
    try {
        const res = await apiFetch('/settings', {
            method: 'POST',
            json: {
                institution_name: document.getElementById('stInstName').value.trim(),
                institution_short: document.getElementById('stInstShort').value.trim(),
                institution_address: document.getElementById('stInstAddr').value.trim(),
                headmaster_name: document.getElementById('stHeadName').value.trim(),
                headmaster_title: document.getElementById('stHeadTitle').value.trim(),
                academic_year: document.getElementById('stYear').value.trim(),
                certificate_prefix: document.getElementById('stPrefix').value.trim(),
                passing_score: parseInt(document.getElementById('stKkm').value, 10),
                exam_mode: document.getElementById('stExamMode').value,
                max_duration_seconds: parseInt(document.getElementById('stMaxDur').value, 10),
                max_upload_mb: parseInt(document.getElementById('stMaxMb').value, 10),
                weight_tajwid: parseInt(document.getElementById('stWTajwid').value, 10),
                weight_makhraj: parseInt(document.getElementById('stWMakhraj').value, 10),
                weight_kelancaran: parseInt(document.getElementById('stWKelancaran').value, 10),
                weight_fashahah: parseInt(document.getElementById('stWFashahah').value, 10),
                storage_driver: document.getElementById('stDriver').value,
                gdrive_shared_drive_id: document.getElementById('stGdriveId').value.trim(),
                gdrive_root_folder_name: document.getElementById('stGdriveRoot').value.trim(),
            },
        });
        app.adminSettings = res;
        app.settings = res.public_settings;
        updateBrandText();
        showToast('Pengaturan sistem berhasil disimpan.', 'success');
        lucide.createIcons();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function uploadCertAsset(type, event) {
    const file = event.target.files?.[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('type', type);
    fd.append('file', file);
    try {
        await apiFetch('/settings/asset', { method: 'POST', body: fd });
        showToast('Gambar berhasil diunggah.', 'success');
        await refreshCurrentView();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function uploadGdriveCredentials(event) {
    const file = event.target.files?.[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('credentials', file);
    try {
        await apiFetch('/settings/gdrive-credentials', { method: 'POST', body: fd });
        showToast('Kredensial Service Account Google Drive berhasil disimpan.', 'success');
        await refreshCurrentView();
    } catch (err) {
        showToast(err.message, 'error');
    }
}

async function testGdriveConnection() {
    const el = document.getElementById('gdriveTestResult');
    el.className = 'rounded-2xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600';
    el.textContent = 'Menguji koneksi ke Google Drive API v3...';
    el.classList.remove('hidden');
    try {
        const res = await apiFetch('/settings/gdrive-test', {
            method: 'POST',
            json: { gdrive_shared_drive_id: document.getElementById('stGdriveId').value.trim() },
        });
        el.className = 'rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-xs text-emerald-900 space-y-1.5';
        el.innerHTML = `<div class="font-bold">Koneksi Google Drive Edu Berhasil (${esc(res.drive_name)})</div>`
            + res.steps.map((st) => `<div>✓ <strong>${esc(st.name)}:</strong> ${esc(st.detail)}</div>`).join('');
    } catch (err) {
        el.className = 'rounded-2xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800';
        el.textContent = 'Gagal: ' + err.message;
    }
}

// ============================================================
// INIT
// ============================================================
window.addEventListener('DOMContentLoaded', bootstrapApp);
