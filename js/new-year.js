(() => {
    const start = Date.parse('2026-12-24T00:00:00+03:00');
    const end = Date.parse('2027-01-11T00:00:00+03:00');
    const now = Date.now();
    if (now < start || now >= end) return;

    const header = document.querySelector('#siteHeader, .student-header');
    if (!header) return;

    const greeting = document.createElement('p');
    greeting.className = 'new-year-greeting';
    greeting.innerHTML = '<span class="new-year-snow" aria-hidden="true"></span><span class="new-year-message"><span aria-hidden="true">❄</span> С Новым годом! <span aria-hidden="true">❄</span></span>';
    header.before(greeting);
    document.body.classList.add('new-year');

    const snow = greeting.querySelector('.new-year-snow');
    for (let i = 0; i < 24; i++) {
        const flake = document.createElement('span');
        flake.style.setProperty('--flake-x', ((i * 43) % 101) + '%');
        flake.style.setProperty('--flake-delay', -(i * 0.43) + 's');
        flake.style.setProperty('--flake-duration', (3 + i % 5) + 's');
        snow.append(flake);
    }
})();
