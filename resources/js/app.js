const scenarios = document.querySelectorAll('[data-scenario]');

for (const button of scenarios) {
    button.addEventListener('click', () => {
        for (const option of scenarios) {
            const selected = option === button;
            option.classList.toggle('active', selected);
            option.setAttribute('aria-pressed', String(selected));
            document.getElementById(option.dataset.scenario).hidden = !selected;
        }
    });
}
