(() => {
    const start = Date.parse('2026-12-24T00:00:00+03:00');
    const end = Date.parse('2027-01-11T00:00:00+03:00');
    const now = Date.now();
    if (now < start || now >= end) return;

    document.body.classList.add('new-year');
    const hero = document.querySelector('.hero-grid, .student-hero--dashboard, .student-hero--login');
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
})();
