(() => {
    const $ = (selector) => document.querySelector(selector);
    const rows = $('#site-rows');
    const dialog = $('#site-dialog');
    const form = $('#site-form');
    const searchForm = $('#site-search-form');
    const searchInput = $('#site-search');
    const sortSelect = $('#site-sort');
    let sites = [];
    let visibleToken = null;
    let searchQuery = '';
    let sortMode = 'input';
    let siteView = 'detail';

    const readPreference = (key) => {
        try { return localStorage.getItem(key); } catch { return null; }
    };
    const savePreference = (key, value) => {
        try { localStorage.setItem(key, value); } catch { /* The current view still works without storage. */ }
    };

    const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
    const HEALTH = {
        healthy: 'SEHAT',
        warning: 'PERINGATAN',
        error: 'ERROR',
        pending: 'PENDING',
        stale: 'TIDAK ADA PEMBARUAN',
        offline: 'OFFLINE',
    };
    const number = new Intl.NumberFormat('id-ID', {minimumFractionDigits: 1, maximumFractionDigits: 2});
    const mb = (value) => value === null || value === undefined ? '—' : `${number.format(Number(value))} MB`;
    const online = (value, offlineLabel = 'OFFLINE') => value === null || value === undefined
        ? '<span class="online-tag online-unknown">TIDAK TERKONFIRMASI</span>'
        : value
            ? '<span class="online-tag online-up"><i></i>ONLINE</span>'
            : `<span class="online-tag online-down"><i></i>${offlineLabel}</span>`;
    const ago = (seconds) => {
        if (seconds === null || seconds === undefined) return '—';
        seconds = Math.max(0, Number(seconds));
        if (seconds < 60) return `${Math.floor(seconds)} detik lalu`;
        if (seconds < 3600) return `${Math.floor(seconds / 60)} menit lalu`;
        if (seconds < 86400) return `${Math.floor(seconds / 3600)} jam lalu`;
        return `${Math.floor(seconds / 86400)} hari lalu`;
    };
    const clock = (iso) => {
        if (!iso) return '';
        const date = new Date(iso);
        return Number.isNaN(date.getTime()) ? '' : date.toLocaleTimeString('id-ID', {hour: '2-digit', minute: '2-digit', second: '2-digit'});
    };
    const setBanner = (message) => {
        const banner = $('#status-banner');
        banner.textContent = message || '';
        banner.hidden = !message;
    };
    const healthTag = (health) => {
        const key = HEALTH[health] ? health : 'warning';
        return `<span class="health-tag health-${esc(key)}"><i></i>${esc(HEALTH[key])}</span>`;
    };
    const renderSites = () => {
        const query = searchQuery.trim().toLocaleLowerCase('id-ID');
        const healthOrder = {error: 0, offline: 1, stale: 2, warning: 3, pending: 4, healthy: 5};
        const filtered = sites.filter(site => [site.number, `#${site.number}`, site.name, site.hostname, site.id, site.agent_id, site.master_host, site.backup_host]
            .some(value => String(value ?? '').toLocaleLowerCase('id-ID').includes(query)));
        const visibleSites = sortMode === 'input'
            ? filtered
            : [...filtered].sort((a, b) => {
                if (sortMode === 'number') return (Number(a.number) || Infinity) - (Number(b.number) || Infinity);
                if (sortMode === 'name') return String(a.name).localeCompare(String(b.name), 'id');
                if (sortMode === 'health') return (healthOrder[a.health] ?? 3) - (healthOrder[b.health] ?? 3) || String(a.name).localeCompare(String(b.name), 'id');
                const ageA = a.age_sec === null || a.age_sec === undefined ? Infinity : Number(a.age_sec);
                const ageB = b.age_sec === null || b.age_sec === undefined ? Infinity : Number(b.age_sec);
                return ageA - ageB;
            });
        $('#site-count').textContent = `(${visibleSites.length}${query ? ` dari ${sites.length}` : ''})`;
        if (!visibleSites.length) {
            rows.innerHTML = `<div class="empty-card">${query ? 'Tidak ada site yang cocok dengan pencarian.' : 'Belum ada site.'}</div>`;
            return;
        }
        rows.innerHTML = visibleSites.map(site => {
            const hostLine = [site.master_host, site.backup_host].filter(Boolean).join(' → ');
            const identity = [site.agent_id, site.version ? `v${site.version}` : null].filter(Boolean).join(' · ');
            const uptime = site.uptime_24h === null || site.uptime_24h === undefined
                ? 'Riwayat 24 jam belum tersedia'
                : `24 jam: ${number.format(site.uptime_24h)}% sehat · ${site.history_samples} sampel`;
            const cause = site.problems && site.problems.length
                ? `${site.health === 'stale' ? 'Laporan terakhir' : 'Penyebab'}: ${site.problems[0]}` : '';
            const expanded = siteView === 'detail' || rows.dataset.expanded === site.id;
            return `<article class="site-card${expanded ? ' is-expanded' : ''}" data-site-card="${esc(site.id)}">
                <button class="site-summary" type="button" data-toggle-site="${esc(site.id)}" aria-expanded="${expanded}" aria-label="${expanded ? 'Tutup' : 'Buka'} detail ${esc(site.name)}">
                    <span class="site-summary-name"><b class="site-number">#${esc(site.number)}</b>${esc(site.name)}</span>
                    <span class="site-summary-status">${healthTag(site.health)}</span>
                    <span class="site-summary-chevron" aria-hidden="true">⌄</span>
                </button>
                <div class="site-details"${expanded ? '' : ' hidden'}>
                    <div class="site-card-head">
                        <div class="site-title"><h3 class="site-name"><span class="site-number">#${esc(site.number)}</span>${esc(site.name)}</h3><span class="site-host">${esc(site.hostname || hostLine || site.id)}</span>${identity ? `<span class="site-agent">${esc(identity)}</span>` : ''}${online(site.machine_online, 'TANPA SINYAL')}</div>
                        ${healthTag(site.health)}
                    </div>
                    <span class="health-detail" title="${esc(site.detail)}">${esc(site.detail)}</span>
                    ${cause ? `<span class="health-detail reason" title="${esc(cause)}">${esc(cause)}</span>` : ''}
                    <span class="health-detail uptime">${esc(uptime)}</span>
                    <div class="site-databases">
                        <div class="database-tile"><span class="database-label">MASTER</span><strong class="db-size">${mb(site.master_mb)}</strong><span class="db-name">${esc(site.master_db || 'master')} · ${esc(site.master_host || '—')}</span>${online(site.master_online)}</div>
                        <div class="database-tile"><span class="database-label">BACKUP</span><strong class="db-size">${mb(site.backup_mb)}</strong><span class="db-name">${esc(site.backup_db || 'backup')} · ${esc(site.backup_host || '—')}</span>${online(site.backup_online)}</div>
                    </div>
                    <div class="site-card-foot"><span class="report-time">Laporan ${ago(site.age_sec)} · ${esc(clock(site.received_at) || '—')}</span><div class="row-actions"><button data-token="${esc(site.id)}" type="button" title="Tampilkan token agent">Token</button><button data-edit="${esc(site.id)}" type="button">Edit</button><button data-delete="${esc(site.id)}" type="button">Hapus</button></div></div>
                    ${visibleToken?.id === site.id ? `<span class="site-token" role="status">${esc(visibleToken.token)}</span>` : ''}
                </div>
            </article>`;
        }).join('');
    };
    const render = (payload) => {
        sites = payload.sites || [];
        $('#nav-count').textContent = sites.length;
        $('#site-count').textContent = `(${sites.length})`;
        const healthy = sites.filter(site => site.health === 'healthy').length;
        const attention = sites.length - healthy;
        const knownMb = sites.reduce((sum, site) => sum + (Number(site.master_mb) || 0) + (Number(site.backup_mb) || 0), 0);
        $('#metric-sites').textContent = sites.length;
        $('#metric-healthy').textContent = healthy;
        $('#metric-attention').textContent = attention;
        $('#metric-size').textContent = knownMb ? mb(knownMb) : '—';
        $('#last-updated').textContent = new Date(payload.updated_at).toLocaleTimeString('id-ID', {hour: '2-digit', minute: '2-digit', second: '2-digit'});
        renderSites();
    };
    const refresh = async () => {
        try {
            const response = await fetch('api.php?action=status', {cache: 'no-store'});
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.error || 'Permintaan status gagal.');
            render(payload);
        } catch (error) {
            setBanner(`Gagal memuat status: ${error.message}`);
        }
    };
    const apiPost = async (action, body) => {
        const response = await fetch(`api.php?action=${action}`, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)});
        const result = await response.json().catch(() => { throw new Error(`API mengembalikan respons bukan JSON (HTTP ${response.status}). Periksa log PHP dan izin tulis registry site.`); });
        if (!response.ok) throw new Error(result.error || 'Permintaan gagal.');
        return result;
    };
    const openForm = (site = null) => {
        form.reset();
        $('#form-error').hidden = true;
        $('#dialog-title').textContent = site ? 'Edit site' : 'Tambah site';
        form.elements.id.value = site?.id || '';
        form.elements.name.value = site?.name || '';
        form.elements.number.value = site?.number || '';
        form.elements.token.value = '';
        updateNumberSuggestion(site);
        dialog.showModal();
    };
    $('#add-site').addEventListener('click', () => openForm());
    $('#refresh-now').addEventListener('click', refresh);
    searchInput.addEventListener('input', () => {
        searchQuery = searchInput.value;
        renderSites();
    });
    searchForm.addEventListener('submit', (event) => {
        event.preventDefault();
        searchQuery = searchInput.value;
        renderSites();
    });
    sortSelect.addEventListener('change', () => {
        sortMode = sortSelect.value;
        savePreference('replicator-site-sort', sortMode);
        renderSites();
    });
    const viewOptions = document.querySelectorAll('[data-site-view]');
    const setSiteView = (view) => {
        siteView = view;
        rows.dataset.view = view;
        rows.dataset.expanded = '';
        viewOptions.forEach(option => option.setAttribute('aria-pressed', String(option.dataset.siteView === view)));
        renderSites();
    };
    viewOptions.forEach(button => button.addEventListener('click', () => {
        setSiteView(button.dataset.siteView);
        savePreference('replicator-site-view', button.dataset.siteView);
    }));
    const savedSort = readPreference('replicator-site-sort');
    if (['input', 'number', 'name', 'health', 'recent'].includes(savedSort)) {
        sortMode = savedSort;
        sortSelect.value = savedSort;
    }
    const savedView = readPreference('replicator-site-view');
    if (savedView === 'minimal' || savedView === 'detail') {
        siteView = savedView;
        rows.dataset.view = savedView;
        viewOptions.forEach(option => option.setAttribute('aria-pressed', String(option.dataset.siteView === savedView)));
    }
    const layoutOptions = document.querySelectorAll('[data-layout-columns]');
    const setColumns = (columns) => {
        rows.dataset.columns = columns;
        layoutOptions.forEach((option) => {
            option.setAttribute('aria-pressed', String(option.dataset.layoutColumns === columns));
        });
    };
    layoutOptions.forEach((button) => {
        button.addEventListener('click', () => {
            setColumns(button.dataset.layoutColumns);
            savePreference('replicator-site-columns', button.dataset.layoutColumns);
        });
    });
    const savedColumns = readPreference('replicator-site-columns');
    if (savedColumns === '1' || savedColumns === '2') setColumns(savedColumns);
    $('.close-dialog').addEventListener('click', () => dialog.close());
    $('#cancel-dialog').addEventListener('click', () => dialog.close());
    $('#theme-toggle').addEventListener('click', () => {
        const next = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = next;
        savePreference('replicator-theme', next);
    });
    const savedTheme = readPreference('replicator-theme');
    if (savedTheme === 'dark' || savedTheme === 'light') document.documentElement.dataset.theme = savedTheme;
    const numberInput = form.elements.number;
    const numberSuggestion = $('#site-number-suggestion-option');
    const updateNumberSuggestion = (site = null) => {
        const used = new Set(sites.map(item => Number(item.number)).filter(Number.isFinite));
        if (site?.number) used.delete(Number(site.number));
        let next = 1;
        while (used.has(next)) next++;
        numberSuggestion.value = String(site?.number || next);
        numberInput.placeholder = site ? `Saat ini #${site.number}` : `Saran #${next}`;
    };
    rows.addEventListener('click', async (event) => {
        const toggle = event.target.closest('[data-toggle-site]');
        if (toggle && siteView === 'minimal') {
            const id = toggle.dataset.toggleSite;
            rows.dataset.expanded = rows.dataset.expanded === id ? '' : id;
            renderSites();
            return;
        }
        const edit = event.target.closest('[data-edit]');
        if (edit) openForm(sites.find(site => site.id === edit.dataset.edit));
        const token = event.target.closest('[data-token]');
        if (token) {
            const details = token.closest('.site-details');
            token.disabled = true;
            try {
                const result = await apiPost('token', {id: token.dataset.token});
                visibleToken = {id: token.dataset.token, token: result.token};
                const display = details.querySelector('.site-token') || document.createElement('span');
                display.className = 'site-token';
                display.setAttribute('role', 'status');
                display.textContent = result.token;
                details.append(display);
            }
            catch (error) { setBanner(error.message); }
            token.disabled = false;
        }
        const del = event.target.closest('[data-delete]');
        if (del && confirm(`Hapus ${sites.find(site => site.id === del.dataset.delete)?.name || 'site ini'} dari dashboard? Laporan dan riwayatnya juga dihapus.`)) {
            try {
                await apiPost('delete', {id: del.dataset.delete});
                if (visibleToken?.id === del.dataset.delete) visibleToken = null;
                await refresh();
            } catch (error) {
                setBanner(error.message);
            }
        }
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const data = Object.fromEntries(new FormData(form).entries());
        try {
            const result = await apiPost('save', data);
            visibleToken = null;
            dialog.close();
            await refresh();
            if (result.token) setBanner(`Site #${result.site.number} "${result.site.name}" disimpan. Token agent: ${result.token} — salin ke installer atau bagian [monitor] di agent.ini.`);
        } catch (error) {
            const field = $('#form-error');
            field.textContent = error.message;
            field.hidden = false;
        }
    });
    refresh();
    window.setInterval(refresh, 15000);
})();
