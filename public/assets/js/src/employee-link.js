/* global $, globalRootUrl, globalTranslate */
$(function () {
    const form = document.getElementById('extensions-form');
    const menu = document.getElementById('extensions-menu');
    const record = window.location.pathname.match(/\/extensions\/modify\/([1-9][0-9]*)\/?$/);
    const lastTab = Array.from(form?.children || []).filter(node => node.matches('.ui.tab')).at(-1);
    const tabName = 'qr-provisioning';
    if (!menu || !lastTab || !record || menu.querySelector('[data-tab="' + tabName + '"]')) return;
    const title = globalTranslate.qr_open || 'QR Provisioning';

    const link = document.createElement('a');
    link.className = 'item';
    link.dataset.tab = tabName;
    link.href = '#' + tabName;

    const icon = document.createElement('i');
    icon.className = 'qrcode icon';
    icon.setAttribute('aria-hidden', 'true');
    link.appendChild(icon);
    link.appendChild(document.createTextNode(title));

    const panel = document.createElement('div');
    panel.className = 'ui bottom attached tab segment';
    panel.dataset.tab = tabName;
    lastTab.after(panel);

    const frame = document.createElement('iframe');
    frame.title = title;
    frame.style.cssText = 'display:block;width:100%;height:560px;border:0';
    let resizeObserver;
    frame.addEventListener('load', () => {
        resizeObserver?.disconnect();
        const content = frame.contentDocument?.getElementById('qr-provisioning-ui');
        if (!content) return;
        resizeObserver = new ResizeObserver(() => {
            frame.style.height = Math.ceil(content.getBoundingClientRect().height) + 'px';
        });
        resizeObserver.observe(content);
    });

    let wasActive = false;
    function activate() {
        const active = panel.classList.contains('active');
        if (active && !wasActive) {
            if (!frame.isConnected) {
                frame.src = globalRootUrl + 'module-q-r-provisioning/module-q-r-provisioning/employee?employee=' + record[1];
                panel.appendChild(frame);
            } else {
                frame.contentWindow.dispatchEvent(new Event('qrp:employee-tab-open'));
            }
        }
        wasActive = active;
    }
    new MutationObserver(activate).observe(panel, { attributes: true, attributeFilter: ['class'] });

    const nativeTabs = $(menu).children('.item');
    nativeTabs.tab('destroy');
    menu.appendChild(link);
    const tabs = $(menu).children('.item').tab({ history: true, historyType: 'hash' });
    if (window.location.hash === '#' + tabName) tabs.tab('change tab', tabName);
    activate();
});
