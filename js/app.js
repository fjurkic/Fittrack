'use strict';

/* =========================================================
 *  FitTrack – klijentska logika (SPA)
 *  Sva komunikacija s poslužiteljem ide AJAX-om (fetch) u JSON formatu,
 *  a sadržaj se mijenja bez ponovnog učitavanja stranice.
 * ========================================================= */

const API = 'api/index.php?path=';

const state = {
    user: null,
    exercises: [],
    workouts: [],
    category: '',
};

const VIEWS = {
    pocetna:        { auth: false },
    prijava:        { guest: true },
    registracija:   { guest: true },
    treninzi:       { auth: true,  load: loadWorkouts },
    vjezbe:         { auth: true,  load: loadExercises },
    statistika:     { auth: true,  load: loadStats },
    profil:         { auth: true,  load: fillProfile },
    korisnici:      { admin: true, load: loadUsers },
    'svi-treninzi': { admin: true, load: loadAllWorkouts },
    dnevnik:        { admin: true, load: loadLogs },
};

/* ---------------- Pomoćne funkcije ---------------- */

/** AJAX poziv prema PHP API-ju; vraća JSON ili baca grešku s porukom poslužitelja. */
async function api(method, path, data) {
    const opts = { method, headers: { 'Accept': 'application/json' }, credentials: 'same-origin' };
    if (data !== undefined) {
        opts.headers['Content-Type'] = 'application/json';
        opts.body = JSON.stringify(data);
    }
    const res = await fetch(API + path, opts);
    let json;
    try {
        json = await res.json();
    } catch {
        throw new Error('Poslužitelj nije vratio ispravan JSON. Provjerite radi li PHP.');
    }
    if (!res.ok) {
        if (res.status === 401 && state.user) {
            setUser(null);
            location.hash = '#prijava';
        }
        throw new Error(json.error || 'Došlo je do pogreške.');
    }
    return json;
}

const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) =>
    ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

const fmtDate = (iso) => {
    if (!iso) return '';
    const [y, m, d] = iso.slice(0, 10).split('-');
    return `${d}.${m}.${y}.`;
};
const fmtDateTime = (s) => s ? `${fmtDate(s)} ${s.slice(11, 16)}` : '';
const fmtNum = (n) => Number(n).toLocaleString('hr-HR', { maximumFractionDigits: 1 });
const today = () => new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);

function toast(message, type = 'success') {
    const el = document.getElementById('appToast');
    el.className = `toast align-items-center border-0 text-bg-${type}`;
    document.getElementById('appToastBody').textContent = message;
    bootstrap.Toast.getOrCreateInstance(el, { delay: 3000 }).show();
}

function showFormError(form, message) {
    const box = form.querySelector('[data-error]');
    box.textContent = message;
    box.classList.toggle('d-none', !message);
}

function formData(form) {
    return Object.fromEntries(new FormData(form).entries());
}

function setLoading(container, text = 'Učitavanje...') {
    container.innerHTML = `<div class="col-12 text-center text-secondary py-4">
        <div class="spinner-border spinner-border-sm me-2"></div>${text}</div>`;
}

function emptyState(icon, text) {
    return `<div class="col-12"><div class="text-center text-secondary py-5 bg-white rounded-3 shadow-sm">
        <i class="bi ${icon} fs-1 d-block mb-2"></i>${text}</div></div>`;
}

/* ---------------- Korisnik i navigacija ---------------- */

function setUser(user) {
    state.user = user;
    const loggedIn = !!user;
    const admin = loggedIn && user.role === 'ADMIN';
    document.querySelectorAll('.auth-only').forEach((el) => el.classList.toggle('d-none', !loggedIn));
    document.querySelectorAll('.guest-only').forEach((el) => el.classList.toggle('d-none', loggedIn));
    document.querySelectorAll('.admin-only').forEach((el) => el.classList.toggle('d-none', !admin));
    if (loggedIn) {
        document.getElementById('navUserName').textContent = `${user.firstName} ${user.lastName}`;
        document.getElementById('welcomeName').textContent = user.firstName;
        document.getElementById('navRoleBadge').classList.toggle('d-none', !admin);
    }
}

function route() {
    let name = location.hash.replace('#', '') || 'pocetna';
    if (!VIEWS[name]) name = 'pocetna';
    const v = VIEWS[name];

    if ((v.auth || v.admin) && !state.user) { location.hash = '#prijava'; return; }
    if (v.admin && state.user.role !== 'ADMIN') { location.hash = '#pocetna'; return; }
    if (v.guest && state.user) { location.hash = '#pocetna'; return; }

    document.querySelectorAll('.view').forEach((s) => s.classList.toggle('d-none', s.dataset.view !== name));
    document.querySelectorAll('[data-nav]').forEach((a) => a.classList.toggle('active', a.dataset.nav === name));

    // Na mobitelu zatvori izbornik nakon odabira
    const nav = document.getElementById('mainNav');
    if (nav.classList.contains('show')) bootstrap.Collapse.getOrCreateInstance(nav).hide();

    if (name === 'pocetna' && state.user) loadHomeStats();
    if (v.load) v.load();
    window.scrollTo(0, 0);
}

/** Promjena prikaza; ako je hash već isti, ručno pokreni route(). */
function go(hash) {
    if (location.hash === hash) route(); else location.hash = hash;
}

/* ---------------- Prijava / registracija / odjava ---------------- */

document.getElementById('loginForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.target;
    const data = formData(form);
    if (!data.email || !data.password) return showFormError(form, 'Unesite e-mail i zaporku.');
    try {
        const res = await api('POST', 'auth/login', data);
        form.reset();
        showFormError(form, '');
        setUser(res.user);
        toast(`Dobrodošli, ${res.user.firstName}!`);
        go('#pocetna');
    } catch (err) {
        showFormError(form, err.message);
    }
});

document.getElementById('registerForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.target;
    const data = formData(form);
    if (!data.firstName.trim() || !data.lastName.trim()) return showFormError(form, 'Unesite ime i prezime.');
    if (!/^\S+@\S+\.\S+$/.test(data.email)) return showFormError(form, 'Unesite ispravnu e-mail adresu.');
    if (data.password.length < 8 || !/\d/.test(data.password) || !/[A-Za-z]/.test(data.password)) {
        return showFormError(form, 'Zaporka mora imati barem 8 znakova, uključujući slovo i broj.');
    }
    if (data.password !== data.password2) return showFormError(form, 'Zaporke se ne podudaraju.');
    delete data.password2;
    try {
        const res = await api('POST', 'auth/register', data);
        form.reset();
        showFormError(form, '');
        setUser(res.user);
        toast('Račun je uspješno kreiran!');
        go('#treninzi');
    } catch (err) {
        showFormError(form, err.message);
    }
});

document.getElementById('logoutBtn').addEventListener('click', async (e) => {
    e.preventDefault();
    try { await api('POST', 'auth/logout'); } catch { /* svejedno odjavi lokalno */ }
    setUser(null);
    toast('Uspješno ste se odjavili.', 'secondary');
    go('#pocetna');
});

/* ---------------- Početna – brza statistika ---------------- */

function statCard(icon, color, label, value) {
    return `<div class="col-6 col-md-3"><div class="card stat-card border-0 shadow-sm h-100"><div class="card-body d-flex align-items-center gap-3">
        <i class="bi ${icon} text-${color}"></i>
        <div><div class="stat-value">${value}</div><div class="text-secondary small">${label}</div></div>
    </div></div></div>`;
}

async function loadHomeStats() {
    const box = document.getElementById('homeStats');
    try {
        const { stats } = await api('GET', 'stats');
        box.innerHTML =
            statCard('bi-trophy', 'success', 'Ukupno treninga', stats.totalWorkouts) +
            statCard('bi-calendar-week', 'primary', 'Zadnjih 7 dana', stats.last7Days) +
            statCard('bi-stopwatch', 'warning', 'Minuta vježbanja', fmtNum(stats.totalMinutes)) +
            statCard('bi-box', 'danger', 'Podignuto (kg)', fmtNum(stats.totalVolume));
    } catch {
        box.innerHTML = '';
    }
}

/* ---------------- Treninzi ---------------- */

function workoutCard(w, { showUser = false, editable = true } = {}) {
    const rows = w.items.map((i) => `<tr>
        <td><span class="badge badge-${esc(i.category)} me-1">&nbsp;</span>${esc(i.name)}</td>
        <td class="text-center">${i.sets}</td><td class="text-center">${i.reps}</td>
        <td class="text-end">${i.weightKg > 0 ? fmtNum(i.weightKg) + ' kg' : '—'}</td></tr>`).join('');
    return `<div class="col-md-6 col-xl-4"><div class="card workout-card shadow-sm border-0 h-100">
        <div class="card-header border-0 pt-3">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <h5 class="mb-0">${esc(w.title)}</h5>
                    <small class="text-secondary"><i class="bi bi-calendar3"></i> ${fmtDate(w.date)}
                    &nbsp;<i class="bi bi-stopwatch"></i> ${w.durationMin} min</small>
                    ${showUser ? `<div class="small"><i class="bi bi-person"></i> ${esc(w.userName)}</div>` : ''}
                </div>
                ${editable ? `<div class="btn-group btn-group-sm">
                    <button class="btn btn-outline-primary" data-edit-workout="${w.id}" title="Uredi"><i class="bi bi-pencil"></i></button>
                    <button class="btn btn-outline-danger" data-delete-workout="${w.id}" title="Obriši"><i class="bi bi-trash"></i></button>
                </div>` : ''}
            </div>
        </div>
        <div class="card-body pt-2">
            <div class="table-responsive"><table class="table table-sm mb-2">
                <thead><tr><th>Vježba</th><th class="text-center">Serije</th><th class="text-center">Pon.</th><th class="text-end">Kilaža</th></tr></thead>
                <tbody>${rows}</tbody>
            </table></div>
            ${w.notes ? `<p class="small text-secondary mb-1"><i class="bi bi-chat-left-text"></i> ${esc(w.notes)}</p>` : ''}
            ${w.totalVolume > 0 ? `<span class="badge text-bg-light">Ukupni volumen: ${fmtNum(w.totalVolume)} kg</span>` : ''}
        </div>
    </div></div>`;
}

async function loadWorkouts() {
    const box = document.getElementById('workoutList');
    const q = document.getElementById('workoutSearch').value.trim();
    if (!state.workouts.length) setLoading(box);
    try {
        const { workouts } = await api('GET', 'workouts' + (q ? '&q=' + encodeURIComponent(q) : ''));
        state.workouts = workouts;
        box.innerHTML = workouts.length
            ? workouts.map((w) => workoutCard(w)).join('')
            : emptyState('bi-journal-x', q ? 'Nema treninga koji odgovaraju pretrazi.' : 'Još nemate zapisanih treninga. Kliknite "Novi trening" i započnite!');
    } catch (err) {
        box.innerHTML = emptyState('bi-exclamation-triangle', esc(err.message));
    }
}

async function loadAllWorkouts() {
    const box = document.getElementById('allWorkoutList');
    setLoading(box);
    try {
        const { workouts } = await api('GET', 'workouts&all=1');
        state.workouts = workouts;
        box.innerHTML = workouts.length
            ? workouts.map((w) => workoutCard(w, { showUser: true })).join('')
            : emptyState('bi-journal-x', 'Nema zapisanih treninga.');
    } catch (err) {
        box.innerHTML = emptyState('bi-exclamation-triangle', esc(err.message));
    }
}

let searchTimer;
document.getElementById('workoutSearch').addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(loadWorkouts, 300);
});

async function ensureExercises() {
    if (!state.exercises.length) {
        const { exercises } = await api('GET', 'exercises');
        state.exercises = exercises;
    }
}

function addItemRow(item = {}) {
    const options = ['Snaga', 'Kardio', 'Fleksibilnost'].map((cat) => {
        const opts = state.exercises.filter((e) => e.category === cat)
            .map((e) => `<option value="${e.id}" ${e.id === item.exerciseId ? 'selected' : ''}>${esc(e.name)}</option>`).join('');
        return opts ? `<optgroup label="${cat}">${opts}</optgroup>` : '';
    }).join('');
    const row = document.createElement('div');
    row.className = 'item-row row g-2 align-items-end mx-0';
    row.innerHTML = `
        <div class="col-12 col-md-5"><label class="form-label small mb-1">Vježba</label>
            <select class="form-select form-select-sm" data-f="exerciseId" required><option value="">Odaberite...</option>${options}</select></div>
        <div class="col-4 col-md-2"><label class="form-label small mb-1">Serije</label>
            <input type="number" class="form-control form-control-sm" data-f="sets" min="1" max="50" value="${item.sets ?? 3}"></div>
        <div class="col-4 col-md-2"><label class="form-label small mb-1">Ponavljanja</label>
            <input type="number" class="form-control form-control-sm" data-f="reps" min="1" max="1000" value="${item.reps ?? 10}"></div>
        <div class="col-4 col-md-2"><label class="form-label small mb-1">Kilaža (kg)</label>
            <input type="number" class="form-control form-control-sm" data-f="weightKg" min="0" max="1000" step="0.5" value="${item.weightKg ?? 0}"></div>
        <div class="col-12 col-md-1 text-end"><button type="button" class="btn btn-sm btn-outline-danger w-100" data-remove-row title="Ukloni"><i class="bi bi-x-lg"></i></button></div>`;
    document.getElementById('itemRows').appendChild(row);
}

document.getElementById('addItemBtn').addEventListener('click', () => addItemRow());
document.getElementById('itemRows').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-remove-row]');
    if (btn) btn.closest('.item-row').remove();
});

async function openWorkoutModal(workout = null) {
    try {
        await ensureExercises();
    } catch (err) {
        return toast(err.message, 'danger');
    }
    const form = document.getElementById('workoutForm');
    form.reset();
    showFormError(form, '');
    document.getElementById('itemRows').innerHTML = '';
    document.getElementById('workoutModalTitle').textContent = workout ? 'Uredi trening' : 'Novi trening';
    form.elements.id.value = workout ? workout.id : '';
    form.elements.title.value = workout ? workout.title : '';
    form.date.value = workout ? workout.date : today();
    form.date.max = today();
    form.durationMin.value = workout ? workout.durationMin : 45;
    form.notes.value = workout ? (workout.notes || '') : '';
    (workout ? workout.items : [{}]).forEach(addItemRow);
    bootstrap.Modal.getOrCreateInstance('#workoutModal').show();
}

document.getElementById('newWorkoutBtn').addEventListener('click', () => openWorkoutModal());

document.getElementById('workoutForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.target;
    const items = [...document.querySelectorAll('#itemRows .item-row')].map((row) => {
        const get = (f) => row.querySelector(`[data-f="${f}"]`).value;
        return { exerciseId: Number(get('exerciseId')), sets: Number(get('sets')), reps: Number(get('reps')), weightKg: Number(get('weightKg') || 0) };
    });
    const data = {
        title: form.elements.title.value.trim(),
        date: form.date.value,
        durationMin: Number(form.durationMin.value),
        notes: form.notes.value.trim(),
        items,
    };
    if (!data.title) return showFormError(form, 'Unesite naziv treninga.');
    if (!data.date) return showFormError(form, 'Odaberite datum.');
    if (!items.length) return showFormError(form, 'Dodajte barem jednu vježbu.');
    if (items.some((i) => !i.exerciseId)) return showFormError(form, 'Odaberite vježbu u svakom retku.');

    const id = form.elements.id.value;
    try {
        await api(id ? 'PUT' : 'POST', id ? `workouts/${id}` : 'workouts', data);
        bootstrap.Modal.getInstance('#workoutModal').hide();
        toast(id ? 'Trening je ažuriran.' : 'Trening je spremljen!');
        refreshWorkoutViews();
    } catch (err) {
        showFormError(form, err.message);
    }
});

function refreshWorkoutViews() {
    const view = location.hash.replace('#', '');
    if (view === 'svi-treninzi') loadAllWorkouts(); else loadWorkouts();
}

// Uređivanje / brisanje (delegirani događaji za obje liste)
document.addEventListener('click', async (e) => {
    const edit = e.target.closest('[data-edit-workout]');
    const del = e.target.closest('[data-delete-workout]');
    if (edit) {
        const w = state.workouts.find((x) => x.id === Number(edit.dataset.editWorkout));
        if (w) openWorkoutModal(w);
    }
    if (del) {
        const id = Number(del.dataset.deleteWorkout);
        const w = state.workouts.find((x) => x.id === id);
        if (!confirm(`Obrisati trening "${w ? w.title : id}"?`)) return;
        try {
            await api('DELETE', `workouts/${id}`);
            toast('Trening je obrisan.', 'secondary');
            refreshWorkoutViews();
        } catch (err) {
            toast(err.message, 'danger');
        }
    }
});

/* ---------------- Vježbe ---------------- */

async function loadExercises() {
    const box = document.getElementById('exerciseList');
    setLoading(box);
    try {
        const { exercises } = await api('GET', 'exercises' + (state.category ? '&category=' + encodeURIComponent(state.category) : ''));
        if (!state.category) state.exercises = exercises;
        const admin = state.user.role === 'ADMIN';
        box.innerHTML = exercises.length ? exercises.map((ex) => `
            <div class="col-sm-6 col-lg-4"><div class="card h-100 shadow-sm border-0"><div class="card-body d-flex flex-column">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <h5 class="card-title mb-0">${esc(ex.name)}</h5>
                    <span class="badge badge-${esc(ex.category)}">${esc(ex.category)}</span>
                </div>
                <h6 class="card-subtitle mb-2 text-secondary small"><i class="bi bi-bullseye"></i> ${esc(ex.muscleGroup)}</h6>
                <p class="card-text small flex-grow-1">${esc(ex.description)}</p>
                <div class="d-flex justify-content-between align-items-center">
                    <small class="text-secondary">Korišteno ${ex.usageCount}×</small>
                    ${admin ? `<div class="btn-group btn-group-sm">
                        <button class="btn btn-outline-primary" data-edit-exercise="${ex.id}"><i class="bi bi-pencil"></i></button>
                        <button class="btn btn-outline-danger" data-delete-exercise="${ex.id}"><i class="bi bi-trash"></i></button>
                    </div>` : ''}
                </div>
            </div></div></div>`).join('') : emptyState('bi-inbox', 'Nema vježbi u ovoj kategoriji.');
        box.dataset.items = JSON.stringify(exercises);
    } catch (err) {
        box.innerHTML = emptyState('bi-exclamation-triangle', esc(err.message));
    }
}

document.getElementById('categoryFilter').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-category]');
    if (!btn) return;
    document.querySelectorAll('#categoryFilter .btn').forEach((b) => b.classList.toggle('active', b === btn));
    state.category = btn.dataset.category;
    loadExercises();
});

function openExerciseModal(ex = null) {
    const form = document.getElementById('exerciseForm');
    form.reset();
    showFormError(form, '');
    document.getElementById('exerciseModalTitle').textContent = ex ? 'Uredi vježbu' : 'Nova vježba';
    form.elements.id.value = ex ? ex.id : '';
    form.elements.name.value = ex ? ex.name : '';
    form.category.value = ex ? ex.category : 'Snaga';
    form.muscleGroup.value = ex ? ex.muscleGroup : '';
    form.description.value = ex ? ex.description : '';
    bootstrap.Modal.getOrCreateInstance('#exerciseModal').show();
}

document.getElementById('newExerciseBtn').addEventListener('click', () => openExerciseModal());

document.getElementById('exerciseList').addEventListener('click', async (e) => {
    const list = JSON.parse(e.currentTarget.dataset.items || '[]');
    const edit = e.target.closest('[data-edit-exercise]');
    const del = e.target.closest('[data-delete-exercise]');
    if (edit) openExerciseModal(list.find((x) => x.id === Number(edit.dataset.editExercise)));
    if (del) {
        const ex = list.find((x) => x.id === Number(del.dataset.deleteExercise));
        if (!confirm(`Obrisati vježbu "${ex.name}"?`)) return;
        try {
            await api('DELETE', `exercises/${ex.id}`);
            state.exercises = [];
            toast('Vježba je obrisana.', 'secondary');
            loadExercises();
        } catch (err) {
            toast(err.message, 'danger');
        }
    }
});

document.getElementById('exerciseForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.target;
    const data = formData(form);
    const id = data.id;
    delete data.id;
    if (!data.name.trim() || !data.muscleGroup.trim() || !data.description.trim()) {
        return showFormError(form, 'Sva polja su obavezna.');
    }
    try {
        await api(id ? 'PUT' : 'POST', id ? `exercises/${id}` : 'exercises', data);
        bootstrap.Modal.getInstance('#exerciseModal').hide();
        state.exercises = [];
        toast(id ? 'Vježba je ažurirana.' : 'Vježba je dodana.');
        loadExercises();
    } catch (err) {
        showFormError(form, err.message);
    }
});

/* ---------------- Statistika ---------------- */

async function loadStats() {
    const box = document.getElementById('statsContent');
    box.innerHTML = '<div class="text-center text-secondary py-4"><div class="spinner-border spinner-border-sm me-2"></div>Učitavanje...</div>';
    try {
        const { stats } = await api('GET', 'stats');
        const maxWeek = Math.max(1, ...stats.weekly.map((w) => w.count));
        const catTotal = Object.values(stats.byCategory).reduce((a, b) => a + b, 0) || 1;
        const catColors = { Snaga: 'primary', Kardio: 'danger', Fleksibilnost: 'info' };
        const maxTop = Math.max(1, ...stats.topExercises.map((t) => t.count));

        box.innerHTML = `
        <div class="row g-3 mb-3">
            ${statCard('bi-trophy', 'success', 'Ukupno treninga', stats.totalWorkouts)}
            ${statCard('bi-calendar-week', 'primary', 'Zadnjih 7 dana', stats.last7Days)}
            ${statCard('bi-stopwatch', 'warning', 'Sati vježbanja', fmtNum(stats.totalMinutes / 60))}
            ${statCard('bi-box', 'danger', 'Ukupni volumen (kg)', fmtNum(stats.totalVolume))}
        </div>
        <div class="row g-3">
            <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
                <h5 class="card-title">Treninzi po tjednima</h5>
                <div class="week-bar mt-3">
                    ${stats.weekly.map((w) => `<div class="bar-wrap" title="${w.count} treninga">
                        <div class="small fw-semibold">${w.count}</div>
                        <div class="bar" style="height:${(w.count / maxWeek) * 100}%"></div>
                        <small>${w.label}</small></div>`).join('')}
                </div>
            </div></div></div>
            <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
                <h5 class="card-title">Raspodjela po kategorijama</h5>
                ${Object.entries(stats.byCategory).map(([cat, n]) => `
                    <div class="d-flex justify-content-between small mt-3"><span>${cat}</span><span>${n} (${Math.round(n / catTotal * 100)}%)</span></div>
                    <div class="progress" role="progressbar" aria-label="${cat}" aria-valuenow="${n}" aria-valuemin="0" aria-valuemax="${catTotal}">
                        <div class="progress-bar bg-${catColors[cat]}" style="width:${n / catTotal * 100}%"></div></div>`).join('')}
            </div></div></div>
            <div class="col-12"><div class="card border-0 shadow-sm"><div class="card-body">
                <h5 class="card-title">Najčešće vježbe</h5>
                ${stats.topExercises.length ? stats.topExercises.map((t, i) => `
                    <div class="d-flex align-items-center gap-2 mt-2">
                        <span class="badge text-bg-dark">${i + 1}</span>
                        <span class="flex-shrink-0" style="width:11rem">${esc(t.name)}</span>
                        <div class="progress flex-grow-1"><div class="progress-bar bg-success" style="width:${t.count / maxTop * 100}%">${t.count}×</div></div>
                    </div>`).join('') : '<p class="text-secondary mb-0">Zapišite prvi trening kako biste vidjeli statistiku.</p>'}
            </div></div></div>
        </div>`;
    } catch (err) {
        box.innerHTML = `<div class="alert alert-danger">${esc(err.message)}</div>`;
    }
}

/* ---------------- Profil ---------------- */

function fillProfile() {
    const form = document.getElementById('profileForm');
    form.reset();
    showFormError(form, '');
    document.getElementById('profEmail').value = state.user.email;
    form.firstName.value = state.user.firstName;
    form.lastName.value = state.user.lastName;
}

document.getElementById('profileForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.target;
    const data = formData(form);
    if (data.newPassword && !data.currentPassword) return showFormError(form, 'Za promjenu zaporke unesite trenutnu zaporku.');
    try {
        const res = await api('PUT', `users/${state.user.id}`, data);
        setUser(res.user);
        fillProfile();
        toast('Profil je spremljen.');
    } catch (err) {
        showFormError(form, err.message);
    }
});

/* ---------------- Administracija ---------------- */

async function loadUsers() {
    const tbody = document.getElementById('usersTable');
    tbody.innerHTML = '<tr><td colspan="7" class="text-center text-secondary py-3">Učitavanje...</td></tr>';
    try {
        const { users } = await api('GET', 'users');
        tbody.innerHTML = users.map((u) => {
            const self = u.id === state.user.id;
            return `<tr>
                <td>${u.id}</td>
                <td>${esc(u.firstName)} ${esc(u.lastName)} ${self ? '<span class="badge text-bg-secondary">Vi</span>' : ''}</td>
                <td>${esc(u.email)}</td>
                <td>${u.workoutCount}</td>
                <td>${fmtDate(u.createdAt)}</td>
                <td><select class="form-select form-select-sm" style="min-width:7rem" data-role-user="${u.id}" ${self ? 'disabled' : ''}>
                    <option value="USER" ${u.role === 'USER' ? 'selected' : ''}>Korisnik</option>
                    <option value="ADMIN" ${u.role === 'ADMIN' ? 'selected' : ''}>Admin</option></select></td>
                <td class="text-end">${self ? '' : `<button class="btn btn-sm btn-outline-danger" data-delete-user="${u.id}" data-email="${esc(u.email)}"><i class="bi bi-trash"></i></button>`}</td>
            </tr>`;
        }).join('');
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-danger">${esc(err.message)}</td></tr>`;
    }
}

document.getElementById('usersTable').addEventListener('change', async (e) => {
    const sel = e.target.closest('[data-role-user]');
    if (!sel) return;
    try {
        await api('PUT', `users/${sel.dataset.roleUser}`, { role: sel.value });
        toast('Uloga je promijenjena.');
    } catch (err) {
        toast(err.message, 'danger');
        loadUsers();
    }
});

document.getElementById('usersTable').addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-delete-user]');
    if (!btn) return;
    if (!confirm(`Obrisati korisnika ${btn.dataset.email} i sve njegove treninge?`)) return;
    try {
        await api('DELETE', `users/${btn.dataset.deleteUser}`);
        toast('Korisnik je obrisan.', 'secondary');
        loadUsers();
    } catch (err) {
        toast(err.message, 'danger');
    }
});

async function loadLogs() {
    const tbody = document.getElementById('logsTable');
    try {
        const { logs } = await api('GET', 'logs&limit=200');
        tbody.innerHTML = logs.length ? logs.map((l) => `<tr>
            <td class="text-nowrap">${fmtDateTime(l.createdAt)}</td>
            <td>${esc(l.user)}</td>
            <td><span class="badge text-bg-${l.action.includes('NEUSPJELA') ? 'danger' : l.action.includes('OBRISAN') ? 'warning' : 'secondary'}">${esc(l.action)}</span></td>
            <td class="small">${esc(l.details)}</td>
            <td class="d-none d-md-table-cell small text-secondary">${esc(l.ip)}</td></tr>`).join('')
            : '<tr><td colspan="5" class="text-center text-secondary">Dnevnik je prazan.</td></tr>';
    } catch (err) {
        tbody.innerHTML = `<tr><td colspan="5" class="text-danger">${esc(err.message)}</td></tr>`;
    }
}

document.getElementById('refreshLogsBtn').addEventListener('click', loadLogs);

/* ---------------- Pokretanje ---------------- */

window.addEventListener('hashchange', route);

(async function init() {
    try {
        const { user } = await api('GET', 'auth/me');
        setUser(user);
    } catch (err) {
        setUser(null);
        toast(err.message, 'danger');
    }
    route();
})();
