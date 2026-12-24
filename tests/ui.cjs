const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { chromium } = require('playwright-core');

const [fixturePath, browserPath, imagePath] = process.argv.slice(2);
const fixture = JSON.parse(fs.readFileSync(fixturePath, 'utf8'));
const http = process.env.QRP_TEST_HTTP === '1';
const origin = http ? 'http://pbx.example.test:8080' : 'https://pbx.example.test';
const modulePage = '/admin-cabinet/module-q-r-provisioning/module-q-r-provisioning/index';
const employeePage = modulePage.replace(/index$/, 'employee');
const api = '/pbxcore/api/v3/module-qr-provisioning';
const account = {
    id: '12', extension: '101', username: '101', auth_username: '101-pbx',
    display_name: 'Çağrı Şen', server: 'sip.example.test', port: 5060, transport: 'udp',
    ports: { udp: 5060, tcp: 5060, tls: 5061 }, status: 'enabled'
};

async function test() {
    const browser = await chromium.launch({ executablePath: browserPath, headless: true });
    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 }, colorScheme: 'light', locale: 'tr-TR', timezoneId: 'Europe/Istanbul' });
        const errors = [];
        page.on('pageerror', error => errors.push(error));

        await page.addInitScript(apiRoot => {
            window.globalRootUrl = '/admin-cabinet/';
            window.globalTranslate = {
                qr_open: 'QR Provizyonu',
                qr_error_https: 'Open this page over HTTPS to manage provisioning.',
                qr_http_note: 'qr_http_note'
            };
            window.PbxApiClient = class {
                constructor({ endpoint }) { this.apiUrl = endpoint; }
                getBaseApiSettings(onSuccess, onFailure) { return { onSuccess, onFailure }; }
            };
            window.fixtureApi = async settings => {
                try {
                    if (!settings.url.startsWith(apiRoot)) throw new Error('Wrong endpoint');
                    const response = await fetch(settings.url, {
                        method: settings.method, body: settings.data,
                        headers: settings.contentType ? { 'Content-Type': settings.contentType } : {}
                    });
                    const result = await response.json();
                    (response.ok ? settings.onSuccess : settings.onFailure)(result);
                } catch (_) {
                    settings.onFailure({ messages: { error: ['internal'] } });
                }
            };
        }, api);

        let themed = false;
        let ticket = null;
        let request = null;
        let tabTicket = null;
        let tabRequestCount = 0;
        let mailRequests = 0;
        let serverDefaults = { expires_in: 1440, voicemail_number: '' };
        const pbxDefaults = { server: 'pbx.example.test', ports: { udp: 25060, tcp: 25060, tls: 25061 } };
        const recipient = 'employee@example.test';
        const jquery = '<script src="/fixture/jquery.min.js"></script><script>$.api=fixtureApi</script>';
        const coreCss = ['reset', 'site', 'button', 'form', 'segment', 'menu', 'tab'].map(name =>
            '<link rel="stylesheet" href="/admin-cabinet/assets/css/vendor/semantic/' + name + '.min.css">').join('');
        const enrollmentLink = origin + api + '/enrollments#' + 'a'.repeat(64);
        const envelope = data => ({ result: true, data, messages: [] });
        await page.route(origin + '/**', async route => {
            const url = new URL(route.request().url());
            const name = url.pathname;
            if (name === modulePage) {
                return route.fulfill({ contentType: 'text/html; charset=utf-8', body:
                    '<!doctype html><html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                    + coreCss + '<style>body{margin:20px}</style>'
                    + jquery + fixture.html + '<script src="' + fixture.assets['js/provisioning.js'].legacyUrl + '"></script></html>' });
            }
            if (name === employeePage) {
                assert.equal(url.searchParams.get('employee'), '12');
                return route.fulfill({ contentType: 'text/html; charset=utf-8', body: fixture.employeeHtml });
            }
            if (name === '/admin-cabinet/extensions/modify/12') {
                return route.fulfill({ contentType: 'text/html; charset=utf-8', body:
                    '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1">' + coreCss + jquery
                    + '<script src="/fixture/jquery.address.min.js"></script><script src="/fixture/semantic/tab.min.js"></script>'
                    + '<form class="ui form" id="extensions-form"><div id="extensions-menu" class="ui top attached tabular menu"><a href="#general" class="item active" data-tab="general">General settings</a></div>'
                    + '<div class="ui bottom attached tab segment active" data-tab="general"><input id="native-input" type="text" value="Employee details"></div></form>'
                    + '<script>$(function(){$("#extensions-menu .item").tab({history:true,historyType:"hash"})})</script>'
                    + '<script src="' + fixture.assets['js/employee-link.js'].legacyUrl + '"></script>' });
            }
            if (name.startsWith('/fixture/')) {
                return route.fulfill({ path: path.join(process.env.QRP_CORE_JS_VENDOR, name.slice('/fixture/'.length)),
                    contentType: 'text/javascript' });
            }
            if (name === '/admin-cabinet/assets/css/custom.css') {
                return route.fulfill({ contentType: 'text/css', body: themed
                    ? 'body #qr-provisioning-ui{--qr-panel:rgb(74,74,74);--qr-text:rgb(255,255,255)}' : '' });
            }
            if (name.startsWith('/admin-cabinet/assets/css/vendor/')) {
                const relative = name.replace('/admin-cabinet/assets/css/vendor/', '');
                const type = relative.endsWith('.css') ? 'text/css' : 'font/woff2';
                return route.fulfill({ path: path.join(process.env.QRP_CORE_JS_VENDOR, '../../css/vendor', relative), contentType: type });
            }
            const asset = Object.values(fixture.assets).find(item => item.url === name || item.legacyUrl === name);
            if (asset) {
                return route.fulfill({ path: asset.url === name ? asset.file : asset.legacyFile,
                    contentType: name.endsWith('.css') ? 'text/css' : 'text/javascript' });
            }
            if (name === api + '/accounts/') {
                if (url.searchParams.get('employee') === '12') return route.fulfill({ json: envelope([{ ...account, email: recipient }]) });
                return route.fulfill({ json: envelope([account, { ...account, id: '13', extension: '103',
                    display_name: 'Deniz Kaya', auth_username: '103-pbx', status: 'disabled' }]) });
            }
            if (name === api + '/profiles/') return route.fulfill({ json: envelope(fixture.profiles) });
            if (name === api + '/settings/') {
                if (route.request().method() === 'POST') {
                    serverDefaults = Object.fromEntries(Object.entries(route.request().postDataJSON())
                        .filter(([, value]) => value !== '' && value !== null));
                }
                return route.fulfill({ json: envelope({ ...serverDefaults, pbx: pbxDefaults }) });
            }
            if (name === api + '/requests/' + tabTicket?.id + ':email' && route.request().method() === 'POST') {
                assert.deepEqual(route.request().postDataJSON(), { recipient });
                mailRequests++;
                return route.fulfill({ json: envelope({ sent: true }) });
            }
            if (name === api + '/requests/' && route.request().method() === 'POST') {
                request = route.request().postDataJSON();
                if (request.employee_tab) {
                    tabRequestCount++;
                    if (!tabTicket || request.refresh) {
                        tabTicket = { id: tabRequestCount.toString(16).padStart(32, '0'), mode: 'token', profile: request.profile,
                            expires_at: Math.floor(Date.now() / 1000) + serverDefaults.expires_in * 60 };
                    }
                    return route.fulfill({ status: 201, json: envelope({ ...tabTicket, qr_png: fixture.image }) });
                }
                if (request.mode === 'manual') {
                    return route.fulfill({ json: envelope({ manual: { title: request.display_name, username: '101',
                        auth_username: request.auth_username, domain: 'sip.example.test:5060',
                        transport: 'udp', caller_id_method: request.caller_id_method } }) });
                }
                ticket = { id: 'a'.repeat(32), profile: request.profile, mode: request.mode,
                    expires_at: Math.floor(Date.now() / 1000) + (request.expires_in || 10) * 60 };
                return route.fulfill({ status: 201, json: envelope({
                    ...ticket, qr_png: fixture.image, copy_data: request.copy ? enrollmentLink : undefined
                }) });
            }
            if (name === api + '/requests/' && url.searchParams.get('employee') === '12') {
                return route.fulfill({ json: envelope(ticket && ticket.mode === 'token' ? [ticket] : []) });
            }
            if (ticket && name === api + '/requests/' + ticket.id && route.request().method() === 'DELETE') {
                ticket = null;
                return route.fulfill({ json: envelope({ state: 'revoked' }) });
            }
            return route.fulfill({ status: 404 });
        });

        await page.goto(origin + '/admin-cabinet/extensions/modify/12');
        const tab = page.getByRole('link', { name: 'QR Provizyonu' });
        assert.equal(await tab.getAttribute('href'), '#qr-provisioning');
        assert.equal(await page.locator('iframe').count(), 0);
        await tab.click();
        const frame = page.frameLocator('iframe[title="QR Provizyonu"]');
        const regenerate = frame.getByRole('button', { name: 'QR’ı yenile', exact: true });
        await frame.locator('#qrp-image').waitFor();
        assert.equal(mailRequests, 0);
        const sendMail = frame.getByRole('button', { name: 'E-posta gönder', exact: true });
        await frame.locator('#qrp-email-status').getByText(recipient, { exact: false }).waitFor();
        page.once('dialog', async dialog => {
            assert.match(dialog.message(), /employee@example\.test/);
            await dialog.dismiss();
        });
        await sendMail.click();
        assert.equal(mailRequests, 0);
        page.once('dialog', dialog => dialog.accept());
        await sendMail.click();
        await frame.locator('#qrp-email-status').getByText('E-posta çalışana gönderildi.').waitFor();
        assert.equal(mailRequests, 1);
        const qrRoot = frame.locator('#qr-provisioning-ui');
        const coreFont = await page.locator('#native-input').evaluate(node => getComputedStyle(node).fontFamily);
        assert.equal(await qrRoot.locator('[name=profile]').evaluate(node => getComputedStyle(node).fontFamily), coreFont);
        assert.match(coreFont, /Lato/);
        assert.equal(await frame.locator('[name=theme]').count(), 0);
        assert.equal(await frame.locator('[name="profile"]').inputValue(), 'linphone');
        assert.equal(request.profile, 'linphone');
        // The custom profile shows two fields, which this layout check needs.
        await frame.locator('[name="profile"]').selectOption('custom');
        await frame.locator('#qrp-image').waitFor();
        assert.equal(request.profile, 'custom');
        const bounds = await frame.locator('.qrp-grid').evaluate(grid => {
            const fields = Array.from(grid.querySelectorAll('input, select')).filter(node => node.getClientRects().length);
            const rect = node => node.getBoundingClientRect().toJSON();
            return { grid: rect(grid), fields: fields.map(rect) };
        });
        assert.ok(bounds.fields.every(field => field.width > 0 && field.left >= bounds.grid.left
            && field.right <= bounds.grid.right + 1 && field.height === 38));
        assert.equal(bounds.fields[0].top, bounds.fields[1].top);
        assert.ok(bounds.fields[0].right < bounds.fields[1].left);
        const captureFrame = async size => {
            if (!imagePath) return;
            const filename = path.parse(imagePath);
            await page.locator('iframe').screenshot({ path: path.join(filename.dir, filename.name + '-employee-' + size + '.png') });
        };
        await captureFrame('desktop');
        await page.setViewportSize({ width: 390, height: 800 });
        assert.ok(await qrRoot.evaluate(node => {
            const doc = node.ownerDocument.documentElement;
            const form = node.querySelector('.qrp-grid');
            return doc.scrollWidth <= doc.clientWidth && getComputedStyle(form).gridTemplateColumns.split(' ').length === 1;
        }));
        await captureFrame('mobile');
        await page.setViewportSize({ width: 1280, height: 900 });
        assert.equal(request.refresh, false);
        assert.equal(request.expires_in, undefined);
        assert.equal(await frame.locator('#qrp-defaults, #qrp-tickets, [name="server"], [name="copy"]').count(), 0);
        assert.equal(request.employee, '12');
        assert.equal(await frame.locator('#qrp-accounts-title').isVisible(), false);
        assert.equal(await frame.locator('#qrp-http-note').isVisible(), http);
        assert.match(page.url(), /\/extensions\/modify\/12/);
        await page.getByRole('link', { name: 'General settings' }).click();
        await frame.locator('#qrp-image').waitFor({ state: 'hidden' });
        assert.equal(tabRequestCount, 2);
        const firstTabId = tabTicket.id;
        await tab.click();
        await regenerate.waitFor();
        await frame.locator('#qrp-image').waitFor();
        assert.equal(tabRequestCount, 3);
        assert.equal(tabTicket.id, firstTabId);
        await regenerate.click();
        await frame.locator('#qrp-image').waitFor();
        assert.equal(request.refresh, true);
        assert.notEqual(tabTicket.id, firstTabId);
        const refreshedId = tabTicket.id;
        await page.reload();
        await frame.locator('#qrp-image').waitFor();
        assert.equal(request.refresh, false);
        assert.equal(tabTicket.id, refreshedId);
        const panelColours = () => frame.locator('.qrp-panel:visible').first().evaluate(node => {
            const style = getComputedStyle(node);
            return [style.backgroundColor, style.color];
        });
        assert.deepEqual(await panelColours(), ['rgb(255, 255, 255)', 'rgba(0, 0, 0, 0.87)']);
        themed = true;
        await page.reload();
        await frame.locator('#qrp-image').waitFor();
        assert.deepEqual(await panelColours(), ['rgb(74, 74, 74)', 'rgb(255, 255, 255)']);
        themed = false;
        request = null;

        await page.goto(origin + modulePage + '?employee=12');
        await page.locator('#qrp-selected').getByText('101 · Çağrı Şen').waitFor();
        assert.equal(await page.locator('#qrp-http-note').isVisible(), http);
        assert.match(await page.locator('#qrp-http-note').textContent(), /yalnızca güvenilir bir VPN/);
        assert.equal(await page.getByText('Open this page over HTTPS to manage provisioning.').count(), 0);
        assert.equal(await page.locator('[name="profile"]').inputValue(), 'linphone');
        await page.locator('[name="profile"]').selectOption('custom');
        assert.equal(await page.locator('[name="caller_id_method"]').inputValue(), 'p_preferred_identity');
        const endpointCells = async () => (await page.locator('#qrp-accounts tr').first().locator('td').allTextContents()).slice(3, 5);
        assert.deepEqual(await endpointCells(), ['sip.example.test:5060', 'UDP']);

        await page.emulateMedia({ colorScheme: 'dark' });
        assert.equal(await page.locator('#qr-provisioning-ui').evaluate(node => getComputedStyle(node).colorScheme), 'light');
        assert.equal(await page.locator('[name="theme"]').count(), 0);
        const profile = page.locator('[name="profile"]');
        assert.equal(await profile.evaluate(el => getComputedStyle(el).paddingRight), '48px');

        await profile.selectOption('vital');
        assert.equal(await page.locator('[name="expires_in"]').count(), 0);
        await page.locator('#qrp-generate').click();
        await page.locator('#qrp-notice').getByText('Devam etmek için SIP parolasının paylaşılmasına izin verin.').waitFor();
        assert.equal(request, null);
        const consent = page.getByRole('switch', { name: 'SIP parolasının paylaşılmasına izin veriyorum' });
        await consent.focus();
        await page.keyboard.press('Space');
        assert.equal(await consent.getAttribute('aria-checked'), 'true');

        await profile.selectOption('groundwire');
        await page.locator('#qrp-generate').click();
        await page.locator('#qrp-manual').waitFor({ state: 'visible' });
        assert.equal(request.mode, 'manual');
        assert.equal(await page.locator('#qrp-image').isVisible(), false);

        await profile.selectOption('custom');
        assert.equal(await page.locator('[name="default_expires_in"]').inputValue(), '1440');
        assert.equal(await page.locator('[name="default_server"]').inputValue(), 'pbx.example.test');
        assert.equal(await page.locator('[name="default_port"]').inputValue(), '25060');
        await page.locator('[name="default_transport"]').selectOption('tls');
        assert.equal(await page.locator('[name="default_port"]').inputValue(), '25061');
        await page.locator('#qrp-defaults button[type="submit"]').click();
        await page.locator('#qrp-defaults button[type="submit"]:enabled').waitFor();
        assert.equal(serverDefaults.server, undefined);
        assert.equal(serverDefaults.port, undefined);
        assert.deepEqual(await endpointCells(), ['sip.example.test:5061', 'TLS']);
        assert.equal(await page.locator('[name="default_port"]').inputValue(), '25061');
        await page.locator('[name="default_port"]').fill('5061');
        await page.locator('[name="default_voicemail_number"]').fill('*90');
        await page.locator('#qrp-defaults button[type="submit"]').click();
        await page.locator('#qrp-defaults button[type="submit"]:enabled').waitFor();
        await page.locator('#qrp-notice').getByText('Sunucu varsayılanları kaydedildi.').waitFor();
        if (http) await page.locator('button[name="copy"]').click();
        await page.locator('#qrp-generate').click();
        await page.locator('#qrp-image').waitFor({ state: 'visible' });
        await page.waitForFunction(() => document.querySelector('#qrp-image').naturalWidth > 0);
        assert.equal(request.employee, '12');
        assert.equal(request.mode, 'token');
        assert.equal(request.expires_in, 1440);
        assert.equal(request.transport, 'tls');
        assert.equal(request.port, 5061);
        assert.equal(request.voicemail_number, '*90');
        assert.equal(request.caller_id_method, 'p_preferred_identity');
        if (http) {
            assert.equal(await page.evaluate(() => window.isSecureContext), false);
            await page.locator('#qrp-copy').click();
            const copy = page.locator('#qrp-copy-text');
            await copy.waitFor({ state: 'visible' });
            assert.equal(await copy.inputValue(), enrollmentLink);
            assert.equal(await copy.evaluate(field => field.selectionEnd - field.selectionStart), enrollmentLink.length);
        }
        await page.getByRole('button', { name: 'İptal et' }).waitFor();
        if (imagePath) await page.screenshot({ path: imagePath, fullPage: true });

        const download = page.waitForEvent('download');
        await page.getByRole('link', { name: 'PNG indir' }).click();
        assert.equal((await download).suggestedFilename(), 'provisioning.png');
        await page.getByRole('button', { name: 'İptal et' }).click();
        await page.locator('#qrp-image').waitFor({ state: 'hidden' });
        assert.equal(await page.locator('#qrp-copy-text').inputValue(), '');
        await page.locator('#qrp-tickets').getByText('Bu çalışan için etkin kurulum kodu yok.').waitFor();
        await page.setViewportSize({ width: 390, height: 800 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth), 390);
        assert.deepEqual(errors, []);
        console.log('PASS ' + (http ? 'HTTP with manual copying' : 'HTTPS') + ': employee tab, automatic QR, refresh, PNG and mobile layout');
    } finally {
        await browser.close();
    }
}

test().catch(error => { console.error(error); process.exitCode = 1; });
