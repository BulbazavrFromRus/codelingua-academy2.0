const avatarQuiz = document.getElementById('avatar-demo-quiz');
const avatarAnswer = document.getElementById('avatar-demo-answer');
const avatarFeedback = document.getElementById('avatar-demo-feedback');

avatarQuiz.addEventListener('submit', event => {
    event.preventDefault();
    avatarFeedback.textContent = avatarAnswer.value === 'open'
        ? 'Верно! После did ставим глагол в начальной форме — open.'
        : 'Попробуй ещё раз. После did нужна начальная форма глагола.';
});

avatarAnswer.addEventListener('change', () => {
    avatarFeedback.textContent = '';
});

const avatarVideo = document.getElementById('missing-avatar-video');
if (avatarVideo && 'IntersectionObserver' in window) {
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    let inView = false;
    const visibilityThreshold = 0.45;

    new IntersectionObserver(([entry]) => {
        const visible = entry.isIntersecting && entry.intersectionRatio >= visibilityThreshold;
        if (inView === visible) return;
        inView = visible;

        if (!visible) {
            avatarVideo.pause();
        } else if (!reducedMotion.matches && avatarVideo.paused) {
            avatarVideo.muted = true;
            avatarVideo.play().catch(() => {
                // The native controls remain available if autoplay is blocked.
            });
        }
    }, { threshold: visibilityThreshold }).observe(avatarVideo);
}
