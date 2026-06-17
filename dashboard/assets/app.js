// WiFi Guardian — Frontend
(function() {
    'use strict';

    // ==================== API ====================
    async function api(endpoint, params, method, body) {
        let url = 'api/' + endpoint + '.php';
        if (params) {
            url += '?' + new URLSearchParams(params).toString();
        }
        const opts = { method: method || 'GET', headers: {} };
        if (body) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        const res = await fetch(url, opts);
        if (res.status === 401) {
            window.location.href = 'login.php';
            return;
        }
        return res.json();
    }

    // ==================== NAVIGATION ====================
    let currentPage = 'dashboard';

    document.querySelectorAll('.nav-item[data-page]').forEach(function(item) {
        item.addEventListener('click', function() {
            navigateTo(this.dataset.page);
        });
    });

    function navigateTo(page) {
        currentPage = page;
        document.querySelectorAll('.nav-item').forEach(function(n) { n.classList.remove('active'); });
        document.querySelector('.nav-item[data-page="' + page + '"]').classList.add('active');
        document.querySelectorAll('.page').forEach(function(p) { p.classList.remove('active'); });
        document.getElementById('page-' + page).classList.add('active');

        switch (page) {
            case 'dashboard': loadDashboard(); break;
            case 'devices': loadDevices(); break;
            case 'rules': loadRules(); break;
            case 'overrides': loadOverrides(); break;
            case 'logs': loadLogs(); break;
        }
    }

    // ==================== TOAST ====================
    function toast(msg, type) {
        var container = document.getElementById('toast-container');
        var el = document.createElement('div');
        el.className = 'toast ' + (type || 'success');
        el.textContent = msg;
        container.appendChild(el);
        setTimeout(function() { el.remove(); }, 3000);
    }

    // ==================== MODAL ====================
    window.closeModal = function() {
        document.querySelectorAll('.modal-overlay').forEach(function(m) { m.classList.remove('open'); });
    };
    document.querySelectorAll('.modal-overlay').forEach(function(m) {
        m.addEventListener('click', function(e) {
            if (e.target === m) closeModal();
        });
    });

    // ==================== DASHBOARD ====================
    async function loadDashboard() {
        var data = await api('sync', { action: 'status' });
        if (!data) return;

        document.getElementById('stat-total').textContent = data.total_devices;
        document.getElementById('stat-enfants').textContent = data.enfant_devices;
        document.getElementById('stat-blocked').textContent = data.blocked_devices;
        document.getElementById('stat-online').textContent = data.online_devices;
        document.getElementById('stat-overrides').textContent = data.active_overrides;
        document.getElementById('server-time').textContent = data.server_time;

        var banner = document.getElementById('curfew-banner');
        var statusText = document.getElementById('curfew-status-text');
        var nextText = document.getElementById('curfew-next-text');

        if (data.curfew_active) {
            banner.className = 'curfew-banner active';
            banner.querySelector('.banner-icon').innerHTML = '&#128721;';
            statusText.textContent = 'Couvre-feu ACTIF';
            nextText.textContent = data.next_transition ? 'Deblocage ' + data.next_transition.human : '';
        } else {
            banner.className = 'curfew-banner inactive';
            banner.querySelector('.banner-icon').innerHTML = '&#9989;';
            statusText.textContent = 'Internet autorise';
            nextText.textContent = data.next_transition ? 'Blocage dans ' + data.next_transition.human : '';
        }

        // Recent logs
        var logsHtml = '';
        if (data.recent_logs && data.recent_logs.length > 0) {
            data.recent_logs.forEach(function(log) {
                logsHtml += renderLogEntry(log);
            });
        } else {
            logsHtml = '<div class="empty-state"><p>Aucune activite recente</p></div>';
        }
        document.getElementById('recent-logs').innerHTML = logsHtml;
    }

    // ==================== DEVICES ====================
    var allDevices = [];
    var staleDevices = [];
    var staleOpen = false;

    async function loadDevices() {
        var params = {};
        var profile = document.getElementById('device-filter-profile').value;
        var search = document.getElementById('device-search').value;
        if (profile) params.profile = profile;
        if (search) params.search = search;

        var data = await api('devices', Object.assign({ action: 'list' }, params));
        if (!data) return;
        allDevices = data.devices || [];
        staleDevices = data.stale || [];
        renderDevices();
        renderStaleDevices();
        populateOverrideDeviceSelect(allDevices);
    }

    function renderDevices() {
        var tbody = document.getElementById('devices-table-body');
        var total = allDevices.length + staleDevices.length;
        document.getElementById('device-count').textContent = total + ' appareil(s)';
        document.getElementById('recent-count').textContent = '(' + allDevices.length + ')';

        if (allDevices.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8"><div class="empty-state"><div class="empty-icon">&#128241;</div><p>Aucun appareil actif recent.</p></div></td></tr>';
            return;
        }

        tbody.innerHTML = allDevices.map(function(d) { return renderDeviceRow(d, false); }).join('');
    }

    function renderStaleDevices() {
        var section = document.getElementById('stale-section');
        if (staleDevices.length === 0) {
            section.style.display = 'none';
            return;
        }
        section.style.display = 'block';
        document.getElementById('stale-count').textContent = '(' + staleDevices.length + ')';

        var tbody = document.getElementById('stale-table-body');
        tbody.innerHTML = staleDevices.map(function(d) { return renderDeviceRow(d, true); }).join('');
    }

    window.toggleStale = function() {
        staleOpen = !staleOpen;
        document.getElementById('stale-card').style.display = staleOpen ? 'block' : 'none';
        document.getElementById('stale-toggle-icon').innerHTML = staleOpen ? '&#9660;' : '&#9654;';
    };

    window.bulkIgnoreStale = async function() {
        if (!confirm('Ignorer tous les ' + staleDevices.length + ' anciens appareils ?')) return;
        await api('devices', { action: 'bulk_ignore' }, 'POST', {});
        toast(staleDevices.length + ' appareils ignores');
        loadDevices();
    };

    function renderDeviceRow(d, isStale) {
        var icon = getDeviceIcon(d.device_type);
        var profileBadge = '<span class="badge badge-' + d.profile + '">' + d.profile + '</span>';

        var actions = '<select class="profile-select" onchange="setProfile(' + d.id + ', this.value)">' +
            ['parent', 'enfant', 'autre', 'ignore'].map(function(p) {
                return '<option value="' + p + '"' + (d.profile === p ? ' selected' : '') + '>' + p + '</option>';
            }).join('') + '</select> ';

        if (isStale) {
            var lastSeen = d.last_seen ? formatDate(d.last_seen) : 'Jamais';
            return '<tr style="opacity:0.7">' +
                '<td><span class="device-icon">' + icon + '</span></td>' +
                '<td>' + escHtml(d.name || '(sans nom)') + '</td>' +
                '<td style="font-family:monospace;font-size:11px;color:var(--text-dim)">' + d.mac + '</td>' +
                '<td style="font-size:12px;color:var(--text-muted)">' + escHtml(d.vendor || '-') + '</td>' +
                '<td>' + profileBadge + '</td>' +
                '<td style="font-size:12px;color:var(--text-dim)">' + lastSeen + '</td>' +
                '<td>' + actions + '</td>' +
                '</tr>';
        }

        var blocked = parseInt(d.is_blocked) === 1;
        var online = !!d.is_online;
        var statusBadge = blocked ?
            '<span class="badge badge-blocked">Bloque</span>' :
            '<span class="badge badge-allowed">OK</span>';
        var onlineBadge = online ?
            '<span class="badge badge-online">En ligne</span>' :
            '<span class="badge badge-offline">Hors ligne</span>';

        if (blocked) {
            actions += '<button class="btn btn-success" onclick="instantBlock(' + d.id + ', \'unblock\')" style="min-width:120px">&#9989; Debloquer</button>';
        } else {
            actions += '<button class="btn btn-danger btn-sm" onclick="instantBlock(' + d.id + ', \'block\')">&#128721; Bloquer</button>';
            actions += ' <button class="btn btn-ghost btn-sm btn-icon" onclick="quickOverride(' + d.id + ', \'block\', \'' + escHtml(d.name || d.mac) + '\')" title="Bloquer avec duree...">&#9200;</button>';
        }
        actions += ' <button class="btn btn-ghost btn-sm btn-icon" onclick="renameDevice(' + d.id + ', \'' + escHtml(d.name) + '\')" title="Renommer">&#9998;</button>';

        return '<tr>' +
            '<td><span class="device-icon">' + icon + '</span></td>' +
            '<td><strong>' + escHtml(d.name || '(sans nom)') + '</strong></td>' +
            '<td style="font-family:monospace;font-size:11px;color:var(--text-dim)">' + d.mac + '</td>' +
            '<td style="font-size:12px;color:var(--text-muted)">' + escHtml(d.vendor || '-') + '</td>' +
            '<td>' + profileBadge + '</td>' +
            '<td>' + statusBadge + '</td>' +
            '<td>' + onlineBadge + '</td>' +
            '<td>' + actions + '</td>' +
            '</tr>';
    }

    function getDeviceIcon(type) {
        var icons = {
            'phone': '&#128241;',
            'tablet': '&#128218;',
            'laptop': '&#128187;',
            'desktop': '&#128421;',
            'tv': '&#128250;',
            'console': '&#127918;',
            'speaker': '&#128264;',
            'watch': '&#8986;',
            'other': '&#128268;'
        };
        return icons[type] || icons['other'];
    }

    window.instantBlock = async function(deviceId, action) {
        await api('override', { action: 'quick_block' }, 'POST', { device_id: deviceId, action: action });
        toast(action === 'block' ? 'Bloque !' : 'Debloque !');
        loadDevices();
        if (currentPage === 'dashboard') loadDashboard();
    };

    document.getElementById('device-search').addEventListener('input', debounce(loadDevices, 300));
    document.getElementById('device-filter-profile').addEventListener('change', loadDevices);

    window.setProfile = async function(id, profile) {
        await api('devices', { action: 'set_profile' }, 'POST', { id: id, profile: profile });
        toast('Profil mis a jour');
        loadDevices();
    };

    window.renameDevice = function(id, currentName) {
        document.getElementById('rename-input').value = currentName;
        document.getElementById('modal-rename').classList.add('open');
        document.getElementById('modal-rename-confirm').onclick = async function() {
            var name = document.getElementById('rename-input').value.trim();
            await api('devices', { action: 'rename' }, 'POST', { id: id, name: name });
            closeModal();
            toast('Appareil renomme');
            loadDevices();
        };
    };

    // ==================== QUICK OVERRIDE (from devices) ====================
    var quickOverrideState = {};

    window.quickOverride = function(deviceId, action, deviceName) {
        quickOverrideState = { deviceId: deviceId, action: action };
        document.getElementById('modal-override-title').textContent =
            (action === 'block' ? 'Bloquer' : 'Debloquer') + ' — ' + deviceName;
        document.getElementById('modal-quick-override').classList.add('open');

        // Default: 1h from now
        var now = new Date();
        now.setHours(now.getHours() + 1);
        document.getElementById('quick-override-custom').value = toLocalISOString(now);
    };

    document.getElementById('quick-override-duration').addEventListener('change', function() {
        document.getElementById('quick-override-custom-group').style.display =
            this.value === 'custom' ? 'flex' : 'none';
    });

    document.getElementById('modal-override-confirm').addEventListener('click', async function() {
        var duration = document.getElementById('quick-override-duration').value;
        var until;
        if (duration === 'custom') {
            until = document.getElementById('quick-override-custom').value;
        } else {
            var d = new Date();
            d.setMinutes(d.getMinutes() + parseInt(duration));
            until = toLocalISOString(d);
        }
        var reason = document.getElementById('quick-override-reason').value.trim();

        await api('override', { action: 'create' }, 'POST', {
            device_id: quickOverrideState.deviceId,
            action: quickOverrideState.action,
            until: until.replace('T', ' '),
            reason: reason
        });
        closeModal();
        toast('Exception creee');
        loadDevices();
    });

    // ==================== RULES ====================
    async function loadRules() {
        var data = await api('rules', { action: 'list' });
        if (!data) return;

        var tbody = document.getElementById('rules-table-body');
        var rules = data.rules || [];

        if (rules.length === 0) {
            tbody.innerHTML = '<tr><td colspan="4"><div class="empty-state"><p>Aucune regle. Ajoutez-en une ci-dessus.</p></div></td></tr>';
            return;
        }

        var dayNames = { all: 'Tous les jours', mon: 'Lundi', tue: 'Mardi', wed: 'Mercredi', thu: 'Jeudi', fri: 'Vendredi', sat: 'Samedi', sun: 'Dimanche' };

        tbody.innerHTML = rules.map(function(r) {
            var dayLabel = dayNames[r.day_of_week] || r.day_of_week;
            var statusBadge = r.is_active == 1 ?
                '<span class="badge badge-blocked">Actif</span>' :
                '<span class="badge badge-offline">Inactif</span>';

            return '<tr>' +
                '<td>' + dayLabel + '</td>' +
                '<td style="font-weight:600">' + r.block_start.substr(0,5) + ' &rarr; ' + r.block_end.substr(0,5) + '</td>' +
                '<td>' + statusBadge + '</td>' +
                '<td>' +
                    '<button class="btn btn-ghost btn-sm" onclick="toggleRule(' + r.id + ')">' + (r.is_active == 1 ? 'Desactiver' : 'Activer') + '</button> ' +
                    '<button class="btn btn-danger btn-sm btn-icon" onclick="deleteRule(' + r.id + ')">&#128465;</button>' +
                '</td>' +
                '</tr>';
        }).join('');
    }

    window.createRule = async function() {
        var day = document.getElementById('rule-day').value;
        var start = document.getElementById('rule-start').value;
        var end = document.getElementById('rule-end').value;
        if (!start || !end) { toast('Remplissez les heures', 'error'); return; }

        await api('rules', { action: 'create' }, 'POST', {
            day_of_week: day,
            block_start: start,
            block_end: end
        });
        toast('Regle creee');
        loadRules();
    };

    window.toggleRule = async function(id) {
        await api('rules', { action: 'toggle' }, 'POST', { id: id });
        toast('Regle mise a jour');
        loadRules();
    };

    window.deleteRule = async function(id) {
        if (!confirm('Supprimer cette regle ?')) return;
        await api('rules', { action: 'delete' }, 'POST', { id: id });
        toast('Regle supprimee');
        loadRules();
    };

    // ==================== OVERRIDES ====================
    function populateOverrideDeviceSelect(devices) {
        var sel = document.getElementById('override-device');
        sel.innerHTML = '<option value="">-- Choisir --</option>' +
            devices.map(function(d) {
                return '<option value="' + d.id + '">' + escHtml(d.name || d.mac) + ' (' + d.profile + ')</option>';
            }).join('');
    }

    async function loadOverrides() {
        // Also load devices for the select
        if (allDevices.length === 0) {
            var dd = await api('devices', { action: 'list' });
            if (dd) {
                allDevices = dd.devices || [];
                populateOverrideDeviceSelect(allDevices);
            }
        }

        var data = await api('override', { action: 'list', active: '1' });
        if (!data) return;

        var overrides = data.overrides || [];
        var container = document.getElementById('overrides-list');

        if (overrides.length === 0) {
            container.innerHTML = '<div class="empty-state"><div class="empty-icon">&#128275;</div><p>Aucune exception active</p></div>';
            return;
        }

        container.innerHTML = overrides.map(function(o) {
            var icon = o.action === 'block' ? '&#128721;' : '&#9989;';
            var actionLabel = o.action === 'block' ? 'Bloque' : 'Debloque';
            var remaining = getCountdown(o.until_datetime);

            return '<div class="override-card">' +
                '<span class="ov-icon">' + icon + '</span>' +
                '<div class="ov-info">' +
                    '<strong>' + escHtml(o.device_name || o.mac) + '</strong> &mdash; ' + actionLabel +
                    '<div class="ov-detail">' + (o.reason ? escHtml(o.reason) + ' &bull; ' : '') + 'Jusqu\'a ' + formatDate(o.until_datetime) + '</div>' +
                '</div>' +
                '<span class="ov-countdown">' + remaining + '</span>' +
                '<button class="btn btn-danger btn-sm btn-icon" onclick="deleteOverride(' + o.id + ')">&#10005;</button>' +
                '</div>';
        }).join('');

        // Set default until to tonight 23h
        var tonight = new Date();
        tonight.setHours(23, 0, 0, 0);
        if (tonight < new Date()) tonight.setDate(tonight.getDate() + 1);
        document.getElementById('override-until').value = toLocalISOString(tonight);
    }

    window.createOverride = async function() {
        var deviceId = document.getElementById('override-device').value;
        var action = document.getElementById('override-action').value;
        var until = document.getElementById('override-until').value;
        var reason = document.getElementById('override-reason').value.trim();

        if (!deviceId || !until) { toast('Choisissez un appareil et une date', 'error'); return; }

        await api('override', { action: 'create' }, 'POST', {
            device_id: parseInt(deviceId),
            action: action,
            until: until.replace('T', ' '),
            reason: reason
        });
        toast('Exception creee');
        document.getElementById('override-reason').value = '';
        loadOverrides();
    };

    window.deleteOverride = async function(id) {
        await api('override', { action: 'delete' }, 'POST', { id: id });
        toast('Exception supprimee');
        loadOverrides();
    };

    // ==================== LOGS ====================
    var logOffset = 0;

    window.loadLogs = async function() {
        logOffset = 0;
        var params = { limit: 50, offset: 0 };
        var action = document.getElementById('log-filter-action').value;
        var from = document.getElementById('log-date-from').value;
        var to = document.getElementById('log-date-to').value;
        if (action) params.action = action;
        if (from) params.date_from = from;
        if (to) params.date_to = to;

        var data = await api('logs', params);
        if (!data) return;

        var logs = data.logs || [];
        var container = document.getElementById('logs-list');
        document.getElementById('log-count').textContent = data.total + ' entree(s)';

        if (logs.length === 0) {
            container.innerHTML = '<div class="empty-state"><div class="empty-icon">&#128196;</div><p>Aucun log</p></div>';
            document.getElementById('logs-load-more').style.display = 'none';
            return;
        }

        container.innerHTML = logs.map(renderLogEntry).join('');
        logOffset = logs.length;
        document.getElementById('logs-load-more').style.display = logs.length < data.total ? 'inline-flex' : 'none';
    };

    window.loadMoreLogs = async function() {
        var params = { limit: 50, offset: logOffset };
        var action = document.getElementById('log-filter-action').value;
        var from = document.getElementById('log-date-from').value;
        var to = document.getElementById('log-date-to').value;
        if (action) params.action = action;
        if (from) params.date_from = from;
        if (to) params.date_to = to;

        var data = await api('logs', params);
        if (!data) return;

        var logs = data.logs || [];
        var container = document.getElementById('logs-list');
        container.innerHTML += logs.map(renderLogEntry).join('');
        logOffset += logs.length;
        document.getElementById('logs-load-more').style.display = logOffset < data.total ? 'inline-flex' : 'none';
    };

    function renderLogEntry(log) {
        var icons = { block: '&#128721;', unblock: '&#9989;', sync: '&#128260;', override: '&#128275;', error: '&#9888;' };
        var icon = icons[log.action] || '&#128196;';
        return '<div class="log-entry">' +
            '<span class="log-time">' + formatDate(log.created_at) + '</span>' +
            '<span class="log-icon">' + icon + '</span>' +
            '<span class="log-text">' +
                (log.device_name ? '<strong>' + escHtml(log.device_name) + '</strong> &mdash; ' : '') +
                escHtml(log.detail || log.action) +
            '</span>' +
            '<span class="log-source badge badge-' + (log.source === 'manual' ? 'parent' : 'autre') + '">' + log.source + '</span>' +
            '</div>';
    }

    // ==================== HELPERS ====================
    function escHtml(s) {
        if (!s) return '';
        var div = document.createElement('div');
        div.textContent = s;
        return div.innerHTML;
    }

    function formatDate(dt) {
        if (!dt) return '-';
        var d = new Date(dt.replace(' ', 'T'));
        var pad = function(n) { return n < 10 ? '0' + n : n; };
        return pad(d.getDate()) + '/' + pad(d.getMonth() + 1) + ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    function getCountdown(dt) {
        var target = new Date(dt.replace(' ', 'T'));
        var now = new Date();
        var diff = Math.max(0, target - now);
        var mins = Math.floor(diff / 60000);
        if (mins < 60) return mins + 'min';
        var hours = Math.floor(mins / 60);
        var m = mins % 60;
        return hours + 'h' + (m < 10 ? '0' : '') + m;
    }

    function toLocalISOString(d) {
        var pad = function(n) { return n < 10 ? '0' + n : n; };
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()) +
            'T' + pad(d.getHours()) + ':' + pad(d.getMinutes());
    }

    function debounce(fn, ms) {
        var timer;
        return function() {
            clearTimeout(timer);
            timer = setTimeout(fn, ms);
        };
    }

    // ==================== AUTO-REFRESH ====================
    setInterval(function() {
        if (currentPage === 'dashboard') loadDashboard();
    }, 30000);

    // ==================== INIT ====================
    loadDashboard();

})();
