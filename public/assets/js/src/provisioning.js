function initializeQrProvisioning() {
    const root = document.getElementById('qr-provisioning-ui');
    if (!root || root.dataset.initialized) return;
    const employeeTab = root.dataset.employee || '';
    const core = employeeTab ? window.parent : window;
    const { jQuery: $, PbxApiClient } = core;
    if (!$ || !PbxApiClient) return;
    root.dataset.initialized = 'true';

    const labels = JSON.parse(document.getElementById('qrp-labels').textContent);
    const tr = key => labels['qr_' + key] || key;
    const byId = id => document.getElementById('qrp-' + id);
    const named = name => root.querySelector('[name="' + name + '"]');
    const form = byId('form');
    const defaultsForm = byId('defaults');
    const emailButton = byId('email');
    const emailStatus = byId('email-status');
    let accounts = [];
    let profiles = [];
    let selected = null;
    let previewId = null;
    let copyData = null;
    let imageUrl = null;
    let activeTimer = null;
    let expiryTimer = null;
    let activeQuery = 0;
    let defaults = {};
    let pbx = {};
    let automaticPort = '';

    const http = new PbxApiClient({ endpoint: '/pbxcore/api/v3/module-qr-provisioning' });
    function request(path, method = 'GET', data = null) {
        return new Promise((resolve, reject) => {
            const settings = http.getBaseApiSettings(
                response => resolve(response.data),
                response => reject(response.messages && response.messages.error && response.messages.error[0])
            );
            settings.url = http.apiUrl + path;
            settings.method = method;
            if (data !== null) {
                settings.data = JSON.stringify(data);
                settings.contentType = 'application/json; charset=UTF-8';
            }
            $.api(settings);
        });
    }

    function notice(key) {
        byId('notice').textContent = key ? tr(key) : '';
        byId('notice').hidden = !key;
    }

    function error(reason) {
        const key = 'error_' + reason;
        notice(tr(key) === key ? 'error_internal' : key);
    }

    function element(tag, value, className) {
        const node = document.createElement(tag);
        if (value != null) node.textContent = value;
        if (className) node.className = className;
        return node;
    }

    function isOn(name) {
        return named(name).getAttribute('aria-checked') === 'true';
    }

    function setSwitch(name, value) {
        named(name).setAttribute('aria-checked', value ? 'true' : 'false');
    }

    function setVisible(name, visible) {
        const container = root.querySelector('[data-field="' + name + '"]');
        container.hidden = !visible;
        named(name).disabled = !visible;
    }

    function profile() {
        return profiles.find(item => item.id === named('profile').value);
    }

    function fillModes() {
        const chosen = profile();
        named('mode').textContent = '';
        chosen.modes.forEach(mode => {
            const option = element('option', tr('mode_' + mode));
            option.value = mode;
            named('mode').appendChild(option);
        });
        named('caller_id_method').value = chosen.caller_id_default || 'from_username';
    }

    function refreshProfile(resetConsent) {
        const chosen = profile();
        const mode = named('mode').value;
        setVisible('caller_id_method', !!chosen.caller_id);
        if (!employeeTab) {
            const consent = chosen.credential && (mode === 'direct' || (mode === 'manual' && isOn('copy')));
            if (resetConsent || !consent) setSwitch('allow_sensitive', false);
            named('allow_sensitive').hidden = !consent;
            const note = mode === 'token' ? 'note_' + chosen.id
                : (chosen.id === 'custom' ? 'note_custom_direct' : 'note_' + chosen.id);
            byId('profile-note').textContent = tr(note);
        }
        byId('generate').textContent = tr(employeeTab ? 'refresh_qr' : mode === 'manual' ? 'manual_show' : 'generate');
    }

    function showAccounts() {
        const target = byId('accounts');
        target.textContent = '';
        const search = named('search').value.trim().toLocaleLowerCase();
        accounts.filter(account => [account.extension, account.display_name, account.auth_username]
            .some(value => value.toLocaleLowerCase().indexOf(search) >= 0)).forEach(account => {
            const row = element('tr');
            if (selected && selected.id === account.id) row.className = 'qrp-selected-row';
            // Show what a new code will contain: the saved server defaults override the account's own values.
            const transport = defaults.transport || account.transport;
            const server = defaults.server || account.server;
            const port = defaults.port || account.ports?.[transport] || account.port;
            const endpoint = (server.indexOf(':') >= 0 && server.charAt(0) !== '['
                ? '[' + server + ']' : server) + ':' + port;
            [account.extension, account.display_name, account.auth_username, endpoint, transport.toUpperCase(),
                tr(account.status)].forEach(value => row.appendChild(element('td', value)));

            const action = element('td');
            const button = element('button', tr('choose'), 'ui basic button qrp-button');
            button.type = 'button';
            button.disabled = account.status !== 'enabled';
            button.setAttribute('aria-label', tr('choose') + ' ' + account.extension);
            button.addEventListener('click', () => {
                choose(account);
                named('profile').focus();
            });
            action.appendChild(button);
            row.appendChild(action);
            target.appendChild(row);
        });
        if (!target.children.length) {
            const row = element('tr');
            const empty = element('td', tr('no_accounts'));
            empty.colSpan = 7;
            row.appendChild(empty);
            target.appendChild(row);
        }
    }

    function choose(account) {
        selected = account;
        clearPreview();
        byId('selected').textContent = account.extension + ' · ' + account.display_name;
        if (!employeeTab) {
            setSwitch('copy', false);
            byId('refresh').disabled = false;
            showAccounts();
            refreshActive();
        }
        refreshProfile(true);
        byId('fields').disabled = false;
        notice(null);
    }

    function fillDefaults({ pbx: connection = {}, ...settings }) {
        defaults = settings;
        pbx = connection;
        ['transport', 'voicemail_number', 'expires_in'].forEach(key => {
            named('default_' + key).value = settings[key] ?? '';
        });
        automaticPort = pbxPort();
        named('default_server').value = settings.server ?? pbx.server ?? '';
        named('default_port').value = settings.port ?? automaticPort;
    }

    function pbxPort() {
        return String(pbx.ports?.[named('default_transport').value || 'udp'] ?? '');
    }

    function clearPreview() {
        clearTimeout(expiryTimer);
        previewId = null;
        copyData = null;
        if (imageUrl) URL.revokeObjectURL(imageUrl);
        imageUrl = null;
        byId('image').removeAttribute('src');
        byId('download').removeAttribute('href');
        byId('manual').textContent = '';
        byId('copy-text').value = '';
        ['image', 'download', 'copy', 'copy-field', 'expiry', 'manual', 'clear'].forEach(id => { byId(id).hidden = true; });
        byId('preview-empty').hidden = false;
        if (emailButton) {
            emailButton.hidden = true;
            emailStatus.hidden = true;
            emailStatus.textContent = '';
        }
    }

    function showManual(settings) {
        const list = byId('manual');
        const labels = {
            title: 'display_name', username: 'username', auth_username: 'auth_username',
            domain: 'server', transport: 'transport', caller_id_method: 'caller_id', password: 'password'
        };
        const callerLabels = {
            from_username: 'From Username', p_preferred_identity: 'P-Preferred-Identity',
            p_asserted_identity: 'P-Asserted-Identity', remote_party_id: 'Remote-Party-ID'
        };
        Object.keys(labels).forEach(key => {
            list.appendChild(element('dt', tr(labels[key])));
            list.appendChild(element('dd', key === 'password'
                ? tr(copyData ? 'password_copy' : 'password_hidden')
                : (key === 'caller_id_method' ? callerLabels[settings[key]] : settings[key])));
        });
        list.hidden = false;
    }

    function showPreview(data) {
        clearPreview();
        previewId = data.id || null;
        copyData = typeof data.copy_data === 'string' ? data.copy_data : null;
        byId('copy').hidden = !copyData;
        byId('clear').hidden = false;
        byId('preview-empty').hidden = true;
        if (data.qr_png) {
            const bytes = Uint8Array.from(atob(data.qr_png), char => char.charCodeAt(0));
            imageUrl = URL.createObjectURL(new Blob([bytes], { type: 'image/png' }));
            byId('image').src = imageUrl;
            byId('image').hidden = false;
            byId('download').href = imageUrl;
            byId('download').hidden = false;
            if (emailButton && data.mode === 'token') {
                const email = selected?.email;
                emailButton.hidden = !email;
                emailStatus.hidden = false;
                emailStatus.textContent = email ? tr('email_recipient').replace('%s', () => email) : tr('email_missing');
            }
        }
        if (data.manual) showManual(data.manual);
        if (data.expires_at) {
            const when = new Date(data.expires_at * 1000);
            if (data.mode === 'token') {
                byId('expiry').textContent = tr('valid_until') + ' ' + when.toLocaleString(document.documentElement.lang || undefined);
                byId('expiry').hidden = false;
            }
            expiryTimer = setTimeout(clearPreview, Math.max(0, when.getTime() - Date.now()));
        }
    }

    function refreshActive() {
        if (!selected) return;
        const sequence = ++activeQuery;
        const target = byId('tickets');
        clearTimeout(activeTimer);
        request('/requests/?employee=' + encodeURIComponent(selected.id)).then(rows => {
            if (sequence !== activeQuery) return;
            target.textContent = '';
            if (!rows.length) target.appendChild(element('p', tr('no_tickets'), 'qrp-note'));
            rows.forEach(row => {
                const item = element('div');
                item.appendChild(element('span', tr(row.profile) + ' · ' + new Date(row.expires_at * 1000).toLocaleString(document.documentElement.lang || undefined)));
                const button = element('button', tr('revoke'), 'ui basic button qrp-button');
                button.type = 'button';
                button.addEventListener('click', () => revoke(row.id, button));
                item.appendChild(button);
                target.appendChild(item);
            });
            activeTimer = setTimeout(refreshActive, 15000);
        }).catch(reason => {
            if (sequence === activeQuery) {
                target.textContent = '';
                error(reason);
            }
        });
    }

    function revoke(id, button) {
        button.disabled = true;
        request('/requests/' + id, 'DELETE').then(() => {
            if (previewId === id) clearPreview();
            notice('revoked');
            refreshActive();
        }).catch(reason => {
            button.disabled = false;
            error(reason);
        });
    }

    named('search').addEventListener('input', showAccounts);
    named('profile').addEventListener('change', () => {
        fillModes();
        refreshProfile(true);
        if (employeeTab) submitRequest(false);
    });
    named('mode').addEventListener('change', () => refreshProfile(true));
    named('caller_id_method').addEventListener('change', () => {
        if (employeeTab) submitRequest(false);
    });
    ['copy', 'allow_sensitive'].forEach(name => {
        named(name)?.addEventListener('click', () => { setSwitch(name, !isOn(name)); refreshProfile(false); });
    });
    byId('refresh')?.addEventListener('click', refreshActive);
    byId('clear').addEventListener('click', clearPreview);
    emailButton?.addEventListener('click', async () => {
        const id = previewId;
        const recipient = selected?.email;
        if (!id || !recipient || emailButton.disabled
            || !window.confirm(tr('email_confirm').replace('%s', () => recipient))) return;
        emailButton.disabled = true;
        try {
            await request('/requests/' + id + ':email', 'POST', { recipient });
            if (previewId === id) emailStatus.textContent = tr('email_sent');
        } catch (reason) {
            const key = 'error_' + reason;
            if (previewId === id) emailStatus.textContent = tr(key) === key ? tr('error_mail_send') : tr(key);
        } finally {
            emailButton.disabled = false;
        }
    });
    function revealCopyField(value) {
        if (copyData !== value) return;
        const field = byId('copy-text');
        field.value = value;
        byId('copy-field').hidden = false;
        field.focus();
        field.select();
    }
    byId('copy').addEventListener('click', () => {
        const value = copyData;
        if (!value) return;
        if (navigator.clipboard) {
            navigator.clipboard.writeText(value)
                .then(() => { if (copyData === value) notice('copied'); })
                .catch(() => revealCopyField(value));
        } else {
            revealCopyField(value);
        }
    });

    function submitRequest(refresh) {
        if (!selected || byId('generate').disabled || !form.reportValidity()) return;
        if (!employeeTab && !named('allow_sensitive').hidden && !isOn('allow_sensitive')) {
            notice('error_consent');
            named('allow_sensitive').focus();
            return;
        }
        const accountId = selected.id;
        const data = { employee: accountId, profile: profile().id, mode: named('mode').value };
        if (employeeTab) {
            data.employee_tab = true;
            data.refresh = refresh;
        } else {
            const { expires_in, ...serverSettings } = defaults;
            Object.assign(data, serverSettings);
            if (data.mode === 'token') data.expires_in = expires_in;
            data.allow_sensitive = isOn('allow_sensitive');
            data.copy = isOn('copy');
            setSwitch('allow_sensitive', false);
        }
        const callerMethod = named('caller_id_method');
        if (!callerMethod.disabled) data.caller_id_method = callerMethod.value;
        clearPreview();
        notice(null);
        byId('generate').disabled = true;
        named('profile').disabled = true;
        callerMethod.disabled = true;
        request('/requests/', 'POST', data).then(result => {
            if (selected && selected.id === accountId) {
                showPreview(result);
                if (!employeeTab && data.mode === 'token') refreshActive();
            }
        }).catch(error).finally(() => {
            byId('generate').disabled = false;
            named('profile').disabled = false;
            setVisible('caller_id_method', !!profile().caller_id);
        });
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        submitRequest(!!employeeTab);
    });
    if (employeeTab) window.addEventListener('qrp:employee-tab-open', () => submitRequest(false));

    named('default_transport')?.addEventListener('change', () => {
        const input = named('default_port');
        const useAutomatic = defaults.port == null && input.value === automaticPort;
        automaticPort = pbxPort();
        if (useAutomatic) input.value = automaticPort;
    });

    defaultsForm?.addEventListener('submit', event => {
        event.preventDefault();
        const button = defaultsForm.querySelector('button[type="submit"]');
        const server = named('default_server').value.trim();
        const port = named('default_port').value;
        const inheritedServer = defaults.server == null && server === pbx.server;
        const inheritedPort = defaults.port == null && port === automaticPort;
        button.disabled = true;
        request('/settings/', 'POST', {
            server: inheritedServer ? '' : server,
            transport: named('default_transport').value,
            port: port === '' || inheritedPort ? null : Number(port),
            voicemail_number: named('default_voicemail_number').value,
            expires_in: Number(named('default_expires_in').value)
        }).then(settings => {
            fillDefaults(settings);
            showAccounts();
            notice('defaults_saved');
        }).catch(error).finally(() => { button.disabled = false; });
    });

    window.addEventListener('pagehide', clearPreview);
    byId('http-note').hidden = window.location.protocol !== 'http:';
    notice('loading');
    const accountQuery = employeeTab ? '?employee=' + encodeURIComponent(employeeTab) : '';
    Promise.all([request('/accounts/' + accountQuery), request('/profiles/'),
        defaultsForm ? request('/settings/') : null]).then(results => {
        accounts = results[0];
        if (defaultsForm) fillDefaults(results[2]);
        profiles = employeeTab ? results[1].filter(item => item.modes.includes('token'))
            .map(item => ({ ...item, modes: ['token'] })) : results[1];
        profiles.forEach(item => {
            const option = element('option', tr(item.label));
            option.value = item.id;
            // The employee tab issues a code for the selected profile as soon as it opens.
            option.selected = item.id === 'linphone';
            named('profile').appendChild(option);
        });
        fillModes();
        refreshProfile(true);
        byId('body').hidden = false;
        notice(null);
        byId('selected').textContent = tr('choose_account');
        const employeeId = employeeTab || new URLSearchParams(window.location.search).get('employee');
        const account = accounts.find(item => item.id === employeeId && item.status === 'enabled');
        if (account) {
            choose(account);
            if (employeeTab) submitRequest(false);
            else form.scrollIntoView({ block: 'nearest' });
        } else {
            if (!employeeTab) showAccounts();
            if (employeeId) notice('error_account');
        }
    }).catch(error);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeQrProvisioning, { once: true });
} else {
    initializeQrProvisioning();
}
