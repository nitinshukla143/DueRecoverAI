import './mobile.js';
import './devices.js';

const scenarios = document.querySelectorAll('[data-scenario]');

for (const button of scenarios) {
    button.addEventListener('click', () => {
        const paid = button.dataset.scenario === 'paid';
        document.querySelector('#sample-balance').textContent = paid ? 'GBP 2,000' : 'GBP 3,000';
        document.querySelector('#sample-progress').value = paid ? 1000 : 0;
        for (const option of scenarios) {
            const selected = option === button;
            option.classList.toggle('active', selected);
            option.setAttribute('aria-pressed', String(selected));
            document.getElementById(option.dataset.scenario).hidden = !selected;
        }
    });
}

import Offcanvas from 'bootstrap/js/dist/offcanvas';

const root = document.documentElement;
const theme = document.querySelector('#theme');
theme.setAttribute('aria-pressed', String(root.dataset.bsTheme === 'dark'));
theme.addEventListener('click', () => {
    root.dataset.bsTheme = root.dataset.bsTheme === 'dark' ? 'light' : 'dark';
    theme.setAttribute('aria-pressed', String(root.dataset.bsTheme === 'dark'));
    try { localStorage.setItem('theme', root.dataset.bsTheme); } catch {}
});

const timezone = document.querySelector('[data-detect-zone]');
if (timezone) {
    const zone = Intl.DateTimeFormat().resolvedOptions().timeZone;
    if (Array.from(timezone.options).some(option => option.value === zone)) {
        timezone.value = zone;
    }
}

const analytics = document.querySelector('#analytics');
if (analytics) {
    import('./analytics').then(({ renderAnalytics }) => renderAnalytics(analytics));
}

document.addEventListener('submit', event => {
    const message = event.target.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
});

const copyPortal = document.querySelector('#copy-portal');
copyPortal?.addEventListener('click', async () => {
    const link = document.querySelector('#portal-link');
    try {
        await navigator.clipboard.writeText(link.value);
        copyPortal.textContent = 'Copied';
    } catch {
        link.select();
        copyPortal.textContent = 'Select and copy';
    }
});

const reason = document.querySelector('#portal-kind');
if (reason) {
    const fields = document.querySelector('#promise-fields');
    const togglePromise = () => {
        fields.hidden = reason.value !== 'promise';
        for (const input of fields.querySelectorAll('input')) {
            input.disabled = fields.hidden;
            input.required = !fields.hidden;
        }
    };
    reason.addEventListener('change', togglePromise);
    togglePromise();
}

const menuSearch = document.querySelector('[data-menu-search]');
if (menuSearch) {
    const drawer = document.getElementById('menu');
    const navigation = drawer.querySelector('.rail-links');
    const sections = [...navigation.querySelectorAll('details')];
    const shortcut = drawer.querySelector('kbd');
    if (!/Mac|iPhone|iPad/.test(navigator.platform)) shortcut.textContent = 'Ctrl K';
    let prior;
    function filterMenu() {
        const query = menuSearch.value.trim().toLocaleLowerCase();
        if (query && !prior) prior = sections.map(section => section.open);
        for (const link of navigation.querySelectorAll('a')) {
            link.hidden = !link.textContent.toLocaleLowerCase().includes(query);
        }
        for (const group of navigation.querySelectorAll('[data-menu-group]')) {
            group.hidden = !group.querySelector('a:not([hidden])');
        }
        if (prior) sections.forEach((section, index) => section.open = query ? !section.hidden : prior[index]);
        if (!query) prior = null;
        shortcut.hidden = !!query;
        navigation.querySelector('.rail-label').hidden = !!query;
        document.querySelector('[data-menu-empty]').hidden = !!navigation.querySelector('a:not([hidden])');
    }
    menuSearch.addEventListener('input', filterMenu);
    menuSearch.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            navigation.querySelector('a:not([hidden])')?.click();
        }
    });
    drawer.addEventListener('shown.bs.offcanvas', () => menuSearch.focus());
    document.addEventListener('keydown', event => {
        if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            if (matchMedia('(max-width:991.98px)').matches) Offcanvas.getOrCreateInstance(drawer).show();
            else menuSearch.select();
        }
    });
    for (const menu of document.querySelectorAll('.profile-menu,.action-menu')) {
        document.addEventListener('click', event => { if (!menu.contains(event.target)) menu.open = false; });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && menu.open) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    }

}

const siteToggle = document.querySelector('.site-toggle');
if (siteToggle) {
    const header = siteToggle.closest('header');
    const toggleNavigation = open => {
        header.classList.toggle('menu-open', open);
        siteToggle.setAttribute('aria-expanded', String(open));
    };
    siteToggle.hidden = false;
    header.classList.add('menu-ready');
    siteToggle.addEventListener('click', () => {
        const open = !header.classList.contains('menu-open');
        toggleNavigation(open);
        if (open) header.querySelector('.site-links a').focus();
    });
    header.addEventListener('keydown', event => {
        if (event.key === 'Escape' && header.classList.contains('menu-open')) {
            toggleNavigation(false);
            siteToggle.focus();
        }
    });
}

const tour = document.querySelector('#tour');
if (tour) {
    for (const chapter of document.querySelectorAll('[data-seek]')) {
        chapter.addEventListener('click', event => {
            event.preventDefault();
            tour.currentTime = Number(chapter.dataset.seek);
            tour.focus();
            tour.play().catch(() => tour.focus());
        });
    }
}

const contactFields = document.querySelector('#new-contact');
if (contactFields) {
    const customer = contactFields.closest('form').elements.customer_id;
    const updateContact = () => {
        contactFields.disabled = contactFields.hidden = Boolean(customer.value);
        contactFields.querySelectorAll('input').forEach(input => input.required = !customer.value);
    };
    customer.addEventListener('change', updateContact);
    updateContact();
}

// Keep draft lines and the prices the user reviewed when paging through a large catalog.
document.addEventListener('click', async event => {
    const link = event.target.closest('[data-picker] a');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const pager = link.closest('[data-picker]');
    if (pager.hasAttribute('aria-busy')) return;
    const form = link.closest('form');
    const key = pager.dataset.picker;
    const selector = `[data-options="${key}"]`;
    pager.setAttribute('aria-busy', 'true');
    try {
        const response = await fetch(link.href, { cache: 'no-store' });
        if (!response.ok || response.redirected) throw new Error();
        const page = new DOMParser().parseFromString(await response.text(), 'text/html');
        const next = page.querySelector(`[data-picker="${key}"]`);
        const source = page.querySelector(selector);
        if (!next || !source) throw new Error();
        const fields = [...form.querySelectorAll(selector)];
        if (key === 'items_page') {
            const selected = new Set(fields.map(field => `prices[${field.value}]`));
            for (const input of form.querySelectorAll('input[name^="prices["]')) {
                if (!selected.has(input.name)) input.remove();
            }
            for (const price of source.form.querySelectorAll('input[name^="prices["]')) {
                if (!selected.has(price.name)) form.append(price.cloneNode());
            }
        }
        for (const field of fields) {
            const value = field.value;
            const previous = field.selectedOptions[0];
            field.replaceChildren(...Array.from(source.options, option => option.cloneNode(true)));
            if (value && !Array.from(field.options).some(option => option.value === value)) field.add(previous);
            field.value = value;
        }
        pager.replaceWith(next);
        next.tabIndex = -1;
        next.focus({ preventScroll: true });
    } catch {
        pager.removeAttribute('aria-busy');
        if (!pager.querySelector('[role="alert"]')) {
            const error = document.createElement('span');
            error.setAttribute('role', 'alert');
            error.textContent = 'Could not load options. Your draft is unchanged. Please retry.';
            pager.append(error);
        }
    }
});
