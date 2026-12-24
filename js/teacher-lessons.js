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
