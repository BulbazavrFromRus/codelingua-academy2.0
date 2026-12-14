"use strict";

(() => {
    const byId = id => document.getElementById(id);
    const section = byId("quiz");
    const menu = byId("quiz-menu");
    const game = byId("quiz-game");
    const result = byId("quiz-result");
    const grade = byId("quiz-grade");
    const topic = byId("quiz-progress");
    const track = byId("quiz-track");
    const question = byId("quiz-question");
    const options = byId("quiz-options");
    const feedback = byId("quiz-feedback");
    const next = byId("quiz-next");
    const resultTitle = byId("quiz-result-title");
    const resultDetail = byId("quiz-result-detail");
    const review = byId("quiz-review");
    const reviewList = byId("quiz-review-list");
    const levels = Object.keys(englishQuestions);
    let round;

    function show(view, heading) {
        menu.hidden = view !== menu;
        game.hidden = view !== game;
        result.hidden = view !== result;
        heading.focus();
    }

    function shuffle(items) {
        const copy = items.slice();
        for (let i = copy.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [copy[i], copy[j]] = [copy[j], copy[i]];
        }
        return copy;
    }

    function start(selectedGrade) {
        round = {
            grade: selectedGrade,
            stage: 0,
            position: 0,
            score: 0,
            misses: [],
            answered: false,
            advance: false,
            questions: selectedGrade ? shuffle(mathQuestions[selectedGrade]) : englishQuestions[levels[0]]
        };
        renderQuestion();
    }

    function renderQuestion() {
        const [subject, prompt, answer, ...distractors] = round.questions[round.position];
        const explanation = distractors.pop();
        round.answered = false;

        question.lang = options.lang = round.grade ? "ru" : "en";
        question.textContent = prompt;
        topic.textContent = round.grade
            ? `${round.grade} класс · ${subject} · ${round.position + 1} из ${round.questions.length}`
            : `Английский · Раунд ${round.stage + 1} из ${levels.length} · Вопрос ${round.position + 1} из ${round.questions.length}`;
        track.max = round.questions.length;
        track.value = round.position;
        options.replaceChildren();
        feedback.textContent = "";
        next.hidden = true;

        for (const value of shuffle([answer, ...distractors])) {
            const button = document.createElement("button");
            button.type = "button";
            button.className = "quiz-option";
            button.textContent = value;
            button.addEventListener("click", () => submit(value, answer, prompt, explanation));
            options.append(button);
        }
        show(game, question);
    }

    function submit(selected, answer, prompt, explanation) {
        if (round.answered) return;
        round.answered = true;
        track.value = round.position + 1;

        const correct = selected === answer;
        if (correct) {
            round.score++;
        } else {
            round.misses.push({ prompt, selected, answer, explanation });
        }

        for (const button of options.children) {
            button.setAttribute("aria-disabled", "true");
            if (round.grade && button.textContent === answer) {
                button.dataset.state = "correct";
            } else if (button.textContent === selected) {
                button.dataset.state = round.grade ? "incorrect" : "chosen";
            }
        }

        feedback.textContent = round.grade
            ? `${correct ? "Верно!" : `Правильный ответ — ${answer}.`} ${explanation}`
            : "Ответ принят.";
        const lastQuestion = round.position + 1 === round.questions.length;
        round.advance = !round.grade && lastQuestion && round.score >= 2 && round.stage < levels.length - 1;
        next.textContent = !lastQuestion ? "Дальше →" : round.advance ? "Следующий раунд →" : "Показать результат →";
        next.hidden = false;
    }

    function finish() {
        if (round.grade) {
            resultTitle.textContent = `${round.score} из ${round.questions.length} · ${round.grade} класс`;
            resultDetail.textContent = round.misses.length
                ? "Посмотри разбор и попробуй решить эти задачи ещё раз."
                : "Отлично! Все задачи решены верно.";
        } else {
            const level = levels[round.score >= 2 ? round.stage : round.stage - 1];
            resultTitle.textContent = level ? `Ориентир по английскому — ${level}` : "Ориентир по английскому — начальный уровень";
            resultDetail.textContent = "Оценка примерная и основана на чтении, словах и грамматике. Аудирование и разговорную речь можно оценить на пробном уроке.";
        }

        review.open = false;
        review.hidden = round.misses.length === 0;
        reviewList.replaceChildren();
        for (const miss of round.misses) {
            const item = document.createElement("li");
            const prompt = document.createElement("strong");
            prompt.lang = round.grade ? "ru" : "en";
            prompt.textContent = miss.prompt;
            const selected = document.createElement("span");
            const answer = document.createElement("span");
            selected.lang = answer.lang = prompt.lang;
            selected.textContent = miss.selected;
            answer.textContent = miss.answer;
            item.append(prompt, document.createElement("br"), "Твой ответ — ", selected, ". Верный ответ — ", answer, `. ${miss.explanation}`);
            reviewList.append(item);
        }

        show(result, resultTitle);
    }

    byId("quiz-math").addEventListener("submit", event => {
        event.preventDefault();
        start(grade.value);
    });
    byId("quiz-english").addEventListener("click", () => start(""));
    byId("quiz-entry").addEventListener("click", () => byId("quiz-title").focus({ preventScroll: true }));
    next.addEventListener("click", () => {
        if (!round.answered) return;
        if (round.position + 1 < round.questions.length) {
            round.position++;
        } else if (round.advance) {
            round.stage++;
            round.position = 0;
            round.score = 0;
            round.questions = englishQuestions[levels[round.stage]];
        } else {
            finish();
            return;
        }
        renderQuestion();
    });

    for (const button of section.querySelectorAll("[data-quiz-menu]")) {
        button.addEventListener("click", () => {
            const startControl = round.grade ? grade : byId("quiz-english");
            round = null;
            show(menu, startControl);
        });
    }

    section.hidden = byId("quiz-entry").hidden = false;
})();
