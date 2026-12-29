const key = 'due.offline.v1';
const panel = document.querySelector('#snapshot');
const clear = document.querySelector('#clear');
function erase() {
    panel.hidden = clear.hidden = true;
    localStorage.removeItem(key);
}
try {
    const saved = JSON.parse(localStorage.getItem(key));
    const remaining = saved?.time + 86400000 - Date.now();
    if (remaining > 0 && remaining <= 86400000 && [saved.open, saved.late, saved.receipts].every(Number.isSafeInteger)) {
        document.querySelector('#counts').textContent = saved.open + ' open · ' + saved.late + ' overdue · ' + saved.receipts + ' receipts';
        document.querySelector('#timestamp').textContent = 'Read only · Saved ' + new Date(saved.time).toLocaleString();
        panel.hidden = clear.hidden = false;
        clear.addEventListener('click', erase);
        setTimeout(() => {
            panel.hidden = clear.hidden = true;
            if (JSON.parse(localStorage.getItem(key))?.time === saved.time) erase();
        }, remaining);
    } else if (saved) erase();
} catch { panel.hidden = true; }
