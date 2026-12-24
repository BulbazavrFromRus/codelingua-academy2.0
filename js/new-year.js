(() => {
    const start = Date.parse('2026-12-24T00:00:00+03:00');
    const end = Date.parse('2027-01-11T00:00:00+03:00');
    const now = Date.now();
    if (now < start || now >= end) return;

    document.body.classList.add('new-year');
    const hero = document.querySelector('.student-hero--dashboard, .student-hero--login');
    if (hero) {
        const scene = document.createElement('div');
        scene.className = 'new-year-scene';
        scene.setAttribute('aria-hidden', 'true');
        scene.innerHTML = '<span class="new-year-tree"><span>★</span></span><span class="new-year-santa">🎅🏻</span><span class="new-year-gift">🎁</span>';
        hero.append(scene);
    }

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const snow = document.createElement('div');
    snow.className = 'new-year-snow';
    snow.setAttribute('aria-hidden', 'true');
    for (let i = 0; i < 38; i++) {
        const flake = document.createElement('span');
        flake.textContent = i % 4 === 0 ? '❄' : '•';
        flake.style.setProperty('--flake-x', ((i * 43) % 101) + '%');
        flake.style.setProperty('--flake-size', (8 + (i * 7) % 11) + 'px');
        flake.style.setProperty('--flake-delay', -((i * 1.73) % 18) + 's');
        flake.style.setProperty('--flake-duration', (10 + i % 9) + 's');
        flake.style.setProperty('--flake-drift', (i % 2 ? 80 : -65) + 'px');
        snow.append(flake);
    }
    document.body.append(snow);

    const block = document.querySelector('.hero-grid, .student-hero--dashboard, .student-hero--login');
    if (!block) return;

    const drift = document.createElement('button');
    drift.type = 'button';
    drift.className = 'new-year-drift';
    drift.setAttribute('aria-label', 'Смахнуть снег');
    const hint = document.createElement('span');
    hint.textContent = 'Смахни снег ❄';
    drift.append(hint);
    const pile = document.createElement('span');
    pile.className = 'new-year-pile';
    pile.setAttribute('aria-hidden', 'true');
    drift.append(pile);
    block.append(drift);

    const cells = Array.from({ length: 24 }, (_, i) => {
        const cell = document.createElement('span');
        cell.style.height = (9 + i * 7 % 13) + 'px';
        pile.append(cell);
        return cell;
    });
    let last = null;
    function sweep(event) {
        if (event.pointerType === 'touch' && event.buttons === 0) return;
        const bounds = drift.getBoundingClientRect();
        const index = Math.max(0, Math.min(cells.length - 1,
            Math.floor((event.clientX - bounds.left) / bounds.width * cells.length)));
        const from = Math.max(0, Math.min(index, last ?? index) - 1);
        const to = Math.min(cells.length - 1, Math.max(index, last ?? index) + 1);
        for (let i = from; i <= to; i++) cells[i].style.height = '0px';
        last = index;
    }

    drift.addEventListener('pointermove', sweep);
    for (const event of ['pointerleave', 'pointerup', 'pointercancel']) {
        drift.addEventListener(event, () => { last = null; });
    }
    drift.addEventListener('click', event => {
        // Keyboard activation (or a plain tap) clears the whole drift.
        if (event.detail === 0 || event.pointerType !== 'mouse') {
            cells.forEach(cell => { cell.style.height = '0px'; });
        }
    });
    window.setInterval(() => {
        const cell = cells[Math.floor(Math.random() * cells.length)];
        const height = parseFloat(cell.style.height);
        cell.style.height = Math.min(24, height + 4) + 'px';
    }, 420);

})();
