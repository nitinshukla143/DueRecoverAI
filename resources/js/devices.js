async function api(url, data = {}, method = 'POST') {
    const response = await fetch(url, {
        method, body: JSON.stringify(data), redirect: 'error',
        headers: {'Content-Type':'application/json', Accept:'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content},
    });
    if (!response.ok) throw new Error('Request declined');
    return response.status === 204 ? {} : response.json();
}

const login = document.querySelector('[data-passkey-login]');
const form = document.querySelector('[data-device-form]');
const status = document.querySelector('[data-device-status]');
const supported = window.isSecureContext && window.PublicKeyCredential?.parseCreationOptionsFromJSON &&
    window.PublicKeyCredential?.parseRequestOptionsFromJSON && PublicKeyCredential.prototype.toJSON;
if (login && supported) {
    login.hidden = false;
    login.onclick = async () => {
        login.disabled = true;
        try {
            const {options} = await api('/login/passkey/options');
            const credential = await navigator.credentials.get({publicKey:PublicKeyCredential.parseRequestOptionsFromJSON(options)});
            const {next} = await api('/login/passkey', {credential:credential.toJSON()});
            const target = new URL(next, location.href);
            location.assign(target.origin === location.origin ? target.href : '/dashboard');
        } catch {
            status.textContent = 'Passkey sign-in was cancelled or unavailable. Try again or use your password.';
            login.disabled = false;
        }
    };
}
if (form) {
    if (supported) {
        form.querySelector('[data-device-add]').disabled = false;
        status.textContent = '';
    }
    form.onsubmit = async event => {
        event.preventDefault();
        if (form.dataset.busy) return;
        form.dataset.busy = '1';
        const data = Object.fromEntries(new FormData(form));
        const remove = event.submitter?.dataset.remove;
        try {
            if (remove) {
                if (!confirm('Remove this passkey from your account?')) return;
                await api('/account/passkeys/' + remove, data, 'DELETE');
            } else {
                const {options} = await api('/account/passkeys/options', data);
                const credential = await navigator.credentials.create({publicKey:PublicKeyCredential.parseCreationOptionsFromJSON(options)});
                await api('/account/passkeys', {name:data.name.trim() || 'My device',credential:credential.toJSON()});
            }
            location.assign('/account/protection');
        } catch {
            status.textContent = 'Change cancelled or unavailable. Check your password and use a fresh code if enabled.';
        } finally {
            form.reset();
            delete form.dataset.busy;
        }
    };
}

const push = document.querySelector('[data-push]');
if (push && window.isSecureContext && 'PushManager' in window && 'serviceWorker' in navigator) {
    const message = document.querySelector('[data-mobile-status]');
    navigator.serviceWorker.ready.then(async registration => {
        const workspace = Number(push.dataset.workspace);
        const label = () => {
            push.textContent = 'Enable background alerts';
            push.disabled = false;
        };
        label();
        const off = document.createElement('button');
        off.className = 'btn border ms-2';
        off.type = 'button';
        off.textContent = 'Stop background alerts';
        push.after(off);
        off.onclick = async () => {
            try {
                await api('/dashboard/push', {}, 'DELETE');
                await (await registration.pushManager.getSubscription())?.unsubscribe();
                message.textContent = 'Background alerts stopped.';
            } catch { message.textContent = 'Could not confirm deactivation. Check browser settings.'; }
        };
        push.onclick = async () => {
            push.disabled = true;
            try {
                if (await Notification.requestPermission() !== 'granted') throw new Error('Permission denied');
                const raw = push.dataset.push.replaceAll('-', '+').replaceAll('_', '/');
                const applicationServerKey = Uint8Array.from(atob(raw), c => c.charCodeAt(0));
                const sub = await registration.pushManager.subscribe({userVisibleOnly:true, applicationServerKey});
                const {endpoint,keys} = sub.toJSON();
                await api('/dashboard/push', {workspace,subscription:{endpoint,keys}});
                message.textContent = 'Background alerts enabled for this workspace.';
            } catch { message.textContent = 'Push unavailable. Check browser permission and device support.'; }
            finally { label(); }
        };
    });
}
