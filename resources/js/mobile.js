const tools = document.querySelector('[data-mobile-tools]');
const snapshotKey = 'due.offline.v1';
const alertsKey = 'due.alerts.v1';

document.addEventListener('submit', event => {
    if (new URL(event.target.getAttribute('action') || '', location.href).pathname === '/logout') {
        try {
            localStorage.removeItem(snapshotKey);
            localStorage.removeItem(alertsKey);
        } catch { /* Storage may be disabled. */ }
    }
});

if (tools) {
    const install = tools.querySelector('[data-install]');
    const status = tools.querySelector('[data-mobile-status]');
    const enable = tools.querySelector('[data-alerts]');
    const save = tools.querySelector('[data-save-counts]');
    window.addEventListener('beforeinstallprompt', event => {
        event.preventDefault();
        install.hidden = false;
        install.onclick = async () => {
            install.hidden = true;
            await event.prompt();
        };
    });
    tools.querySelector('[data-clear-counts]').onclick = () => {
        try {
            localStorage.removeItem(snapshotKey);
            status.textContent = 'Saved counts cleared.';
        } catch { status.textContent = 'Device storage unavailable.'; }
    };
    async function counts() {
        const response = await fetch(tools.dataset.activity, {
            headers: { Accept: 'application/json' }, cache: 'no-store', redirect: 'error',
            signal: AbortSignal.timeout(12000),
        });
        if (!response.ok) throw new Error('Refresh required');
        const data = await response.json();
        if (![data.open, data.late, data.receipts].every(Number.isSafeInteger)) throw new Error('Unexpected counts');
        return { open: data.open, late: data.late, receipts: data.receipts };
    }
    async function start() {
        if (!window.isSecureContext || !('serviceWorker' in navigator)) throw new Error('Unsupported');
        await navigator.serviceWorker.register('/sw.js');
        const registration = await navigator.serviceWorker.ready;
        save.disabled = false;
        save.onclick = async () => {
            try {
                const snapshot = await counts();
                localStorage.setItem(snapshotKey, JSON.stringify({ ...snapshot, time: Date.now() }));
                status.textContent = 'Counts saved for 24 hours.';
            } catch { status.textContent = 'Unable to save. Check connectivity and device storage.'; }
        };
        if (!('Notification' in window) || !registration.showNotification) {
            status.textContent = 'Device alerts unavailable in this browser.';
            return;
        }
        const key = tools.dataset.key;
        const read = () => {
            const state = JSON.parse(localStorage.getItem(alertsKey));
            return state?.key === key ? state : null;
        };
        const render = () => {
            enable.textContent = read() ? 'Disable alerts' : 'Enable alerts';
        };
        let busy = false;
        async function refresh() {
            if (document.hidden || busy || !read()) return;
            busy = true;
            try {
                const current = await counts();
                if (document.hidden) return;
                const prior = read();
                if (!prior) return;
                const messages = [];
                if (current.receipts > prior.receipts) messages.push('A payment was recorded.');
                if (current.late > prior.late) messages.push('More invoices are overdue.');
                if (messages.length && Notification.permission === 'granted') {
                    await registration.showNotification('DueRecover AI', {
                        body: messages.join(' '), tag: 'due-activity', icon: '/icon-192.png',
                    });
                }
                if (read()) localStorage.setItem(alertsKey, JSON.stringify({ key, receipts: current.receipts, late: current.late }));
                status.textContent = messages.join(' ') || 'Alerts active · Last checked ' + new Date().toLocaleTimeString();
            } catch { status.textContent = 'Alerts paused. Check your connection or refresh the dashboard.'; }
            finally { busy = false; }
        }
        enable.onclick = async () => {
            try {
                if (read()) {
                    localStorage.removeItem(alertsKey);
                    status.textContent = 'Alerts off.';
                } else {
                    if (await Notification.requestPermission() !== 'granted') {
                        status.textContent = 'Allow notifications in browser settings to enable alerts.';
                        return;
                    }
                    const current = await counts();
                    localStorage.setItem(alertsKey, JSON.stringify({ key, receipts: current.receipts, late: current.late }));
                    status.textContent = 'Dashboard alerts enabled.';
                }
                render();
            } catch { status.textContent = 'Unable to change alerts. Refresh and try again.'; }
        };
        if (Notification.permission !== 'granted' && read()) localStorage.removeItem(alertsKey);
        render();
        enable.disabled = false;
        window.addEventListener('storage', render);
        document.addEventListener('visibilitychange', refresh);
        setInterval(refresh, 30000);
        refresh();
    }
    start().catch(() => { status.textContent = 'Mobile features require a supported browser, device storage and HTTPS or localhost.'; });
}
