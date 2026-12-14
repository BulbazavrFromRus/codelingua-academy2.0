"use strict";

(() => {
    const byId = id => document.getElementById(id);
    const widget = byId("tap-cards");
    const card = byId("tap-card");
    const topic = byId("tap-topic");
    const prompt = byId("tap-prompt");
    const detail = byId("tap-detail");
    const action = byId("tap-action");
    const progress = byId("tap-progress");
    const counter = byId("tap-counter");
    const streakLabel = byId("tap-streak");
    const done = byId("tap-done");
    const doneTitle = byId("tap-done-title");
    const doneText = byId("tap-done-text");
    const more = byId("tap-more");
    const announcement = byId("tap-announcement");
    const storageKey = "codelingua-daily-cards-v1";
    const streakKey = "codelingua-card-streak-v1";
    const dayForms = { one: "день", few: "дня", many: "дней", other: "дня" };
    const pluralRules = new Intl.PluralRules("ru");
    const dailyCount = 6;
    const deckSize = 48;
    let state;
    let streak = { day: null, count: 0 };

    function localDay() {
        const now = new Date();
        return Math.floor(Date.UTC(now.getFullYear(), now.getMonth(), now.getDate()) / 86400000);
    }

    function readStorage(key) {
        try {
            return JSON.parse(localStorage.getItem(key));
        } catch {
            return null;
        }
    }

    function writeStorage(key, value) {
        try {
            localStorage.setItem(key, JSON.stringify(value));
        } catch {
            // Progress stays in memory if this browser disables storage.
        }
    }

    function startDay(day) {
        state = { day, index: 0, revealed: false, extra: false };
        const saved = readStorage(storageKey);
        if (!saved || !Number.isInteger(saved.day) || !Number.isInteger(saved.index)
            || saved.index < 0 || saved.index > deckSize || (saved.index > dailyCount && saved.extra !== true)) return;

        if ((saved.day === day || saved.day === day - 1) && viewedCount(saved) === dailyCount) {
            completeDay(saved.day);
        }
        if (saved.day === day) {
            state.index = saved.index;
            state.revealed = saved.revealed === true;
            state.extra = saved.extra === true && saved.index >= dailyCount;
        }
    }

    function viewedCount(progressState) {
        return Math.min(dailyCount, progressState.index + Number(progressState.revealed === true));
    }

    function readStreak() {
        const saved = readStorage(streakKey);
        if (saved && Number.isInteger(saved.day) && Number.isSafeInteger(saved.count) && saved.count > 0) {
            streak = saved;
        }
    }

    function completeDay(day) {
        readStreak();
        if (streak.day !== null && day <= streak.day) return;
        streak = { day, count: streak.day === day - 1 ? streak.count + 1 : 1 };
        writeStorage(streakKey, streak);
    }

    function streakText() {
        if (streak.day !== state.day && streak.day !== state.day - 1) return "";
        return `${streak.count} ${dayForms[pluralRules.select(streak.count)]} подряд`;
    }

    function currentCard() {
        const pair = Math.floor(state.index / 2);
        return state.index % 2 === 0
            ? dailyEnglish[(state.day * (dailyCount / 2) + pair) % dailyEnglish.length]
            : dailyMathCard(state.day, pair);
    }

    function render() {
        const dailyComplete = state.index === dailyCount && !state.extra;
        const deckComplete = state.index === deckSize;
        const complete = dailyComplete || deckComplete;
        const reviewed = viewedCount(state);
        const series = streakText();
        progress.value = reviewed;
        counter.textContent = `${reviewed} / ${dailyCount}`;
        streakLabel.textContent = series;
        streakLabel.hidden = !series || complete;
        card.hidden = complete;
        done.hidden = !complete;

        if (complete) {
            doneTitle.textContent = dailyComplete ? "Карточки дня просмотрены!" : "Все карточки просмотрены!";
            doneText.textContent = series
                ? `Твоя серия — ${series}. Загляни завтра, чтобы продолжить.`
                : "Загляни завтра за новой подборкой.";
            more.hidden = deckComplete;
            return;
        }

        const english = state.index % 2 === 0;
        const [front, back, context] = currentCard();
        card.dataset.category = english ? "english" : "math";
        topic.textContent = english ? "Английский" : "Математика";
        prompt.lang = !state.revealed && english ? "en" : "ru";
        prompt.textContent = state.revealed ? back : front;
        detail.lang = english ? "en" : "ru";
        detail.hidden = !state.revealed;
        detail.textContent = state.revealed ? context : "";
        if (state.revealed) {
            const last = state.index + 1 === (state.extra ? deckSize : dailyCount);
            action.textContent = last ? "Завершить подборку ✓" : "Следующая карточка →";
        } else {
            action.textContent = english ? "Открыть перевод" : "Показать решение";
        }
    }

    function refreshDay() {
        const day = localDay();
        if (state.day === day) return false;
        readStreak();
        startDay(day);
        render();
        return true;
    }

    card.addEventListener("click", () => {
        if (refreshDay()) return;
        if (state.revealed) {
            state.index++;
            state.revealed = false;
        } else {
            state.revealed = true;
            if (state.index === dailyCount - 1) completeDay(state.day);
        }
        writeStorage(storageKey, state);
        render();
        if (card.hidden) {
            announcement.textContent = "";
            doneTitle.focus();
        } else {
            announcement.lang = prompt.lang;
            announcement.textContent = state.index === dailyCount - 1 && state.revealed && streakText()
                ? `${prompt.textContent}. Твоя серия — ${streakText()}.`
                : prompt.textContent;
        }
    });

    more.addEventListener("click", () => {
        if (!refreshDay()) {
            state.extra = true;
            writeStorage(storageKey, state);
            render();
        }
        card.focus();
    });

    window.addEventListener("pageshow", refreshDay);
    document.addEventListener("visibilitychange", () => {
        if (!document.hidden) refreshDay();
    });

    window.addEventListener("storage", event => {
        if (event.key !== streakKey) return;
        readStreak();
        render();
    });

    readStreak();
    startDay(localDay());
    render();
    byId("tap-fallback").hidden = true;
    widget.hidden = false;
})();
