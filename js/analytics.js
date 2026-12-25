(() => {
    if (window.self !== window.top) return;

    const page = {
        '/': 'home',
        '/index.html': 'home',
        '/student.php': new URLSearchParams(location.search).has('lesson') ? 'lesson' : 'student',
        '/junior-interview.html': 'interview',
    }[location.pathname];
    if (!page) return;

    let visitor = '';
    try {
        visitor = localStorage.getItem('codelingua-visitor') || '';
        if (!/^[a-f0-9]{32}$/.test(visitor)) {
            visitor = Array.from(crypto.getRandomValues(new Uint8Array(16)),
                byte => byte.toString(16).padStart(2, '0')).join('');
            localStorage.setItem('codelingua-visitor', visitor);
        }
    } catch {
        visitor = '';
    }

    function visitSource() {
        const campaign = new URLSearchParams(location.search).get('utm_source')?.trim().toLowerCase();
        if (campaign === 'telegram' || campaign === 'tg') return 'telegram';
        if (campaign) return 'other';
        if (!document.referrer) return 'direct';

        const referrer = new URL(document.referrer);
        const host = referrer.hostname.toLowerCase();
        if (host === location.hostname) return 'unknown';
        if (['t.me', 'telegram.me', 'telegram.org', 'web.telegram.org', 'org.telegram.messenger'].includes(host)) {
            return 'telegram';
        }
        if (/(^|\.)(google\.[a-z.]+|yandex\.(ru|com|by|kz|uz|com\.tr)|ya\.ru|bing\.com|duckduckgo\.com|search\.yahoo\.com)$/.test(host)) {
            return 'search';
        }
        return 'other';
    }

    function record(type, key, source = 'unknown') {
        const data = new URLSearchParams({ type, key, visitor, source });
        if (navigator.sendBeacon?.('content.php', data)) return;
        fetch('content.php', { method: 'POST', body: data, keepalive: true }).catch(() => {});
    }

    record('view', page, visitSource());
    function countContact(event) {
        const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
        if (!link || link.protocol !== 'https:') return;
        if (link.hostname === 'max.ru') record('click', 'max');
        if (link.hostname === 't.me') record('click', 'telegram');
    }
    document.addEventListener('click', countContact);
    document.addEventListener('auxclick', event => {
        if (event.button === 1) countContact(event);
    });
})();
