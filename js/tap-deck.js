"use strict";

const dailyEnglish = [
    ["My bad.", "Моя ошибка.", "My bad. I sent the wrong file."],
    ["Good catch!", "Здорово, что ты это заметил!", "Good catch! That link is broken."],
    ["No rush.", "Можно не торопиться.", "No rush. Send it when you're ready."],
    ["Sounds good.", "Отлично, договорились.", "Friday at six? Sounds good."],
    ["Give it a shot.", "Попробуй!", "That app looks useful. Give it a shot."],
    ["I’m on it.", "Уже занимаюсь этим.", "Can you check the link? I’m on it."],
    ["Hang on a sec.", "Подожди секунду.", "Hang on a sec. I’m loading the page."],
    ["It’s up to you.", "Решать тебе.", "We can start with either topic. It’s up to you."],
    ["Fair enough.", "Ладно, согласен.", "Fair enough. Let’s start after lunch."],
    ["What’s the catch?", "В чём подвох?", "Unlimited storage for free? What’s the catch?"],
    ["Keep me posted.", "Держи меня в курсе.", "Keep me posted if the time changes."],
    ["Let’s call it a day.", "На сегодня хватит.", "The demo works. Let’s call it a day."],
    ["I’m lost.", "Я запутался.", "I’m lost. Can you show me that step again?"],
    ["A heads-up.", "Предупреждение заранее.", "Just a heads-up: the server will restart at six."],
    ["It rings a bell.", "Звучит знакомо.", "That name rings a bell, but I can’t remember why."],
    ["I’ll look into it.", "Я разберусь с этим.", "The link keeps failing. I’ll look into it."],
    ["Figure it out.", "Найди решение.", "We don’t have instructions, but we can figure it out."],
    ["Back it up.", "Сделай резервную копию.", "Back it up before you install the update."],
    ["That checks out.", "Всё сходится.", "The total is 250. That checks out."],
    ["So far, so good.", "Пока всё идёт хорошо.", "The first two tests passed. So far, so good."],
    ["I’m running late.", "Я опаздываю.", "I’m running late. I’ll be there in ten minutes."],
    ["That’s a relief.", "Какое облегчение.", "You saved a copy? That’s a relief."],
    ["Let’s wrap up.", "Давай заканчивать.", "We covered everything. Let’s wrap up."],
    ["I’m all set.", "У меня всё готово.", "I’ve installed the app. I’m all set."],
    ["It slipped my mind.", "У меня вылетело из головы.", "Sorry I didn’t send it. It slipped my mind."],
    ["Don’t give up.", "Не сдавайся.", "Don’t give up. You’re almost there."],
    ["Spot on.", "Точно в цель.", "Your answer was spot on."],
    ["That makes sense.", "Теперь понятно.", "Ah, the button needs a second tap. That makes sense."],
    ["Let’s try it out.", "Давай испытаем это.", "The new feature is ready. Let’s try it out."],
    ["I can’t make it.", "Я не смогу прийти.", "I can’t make it today. How about tomorrow?"]
];

function dailyMathCard(day, index) {
    const seed = day + index;
    const small = seed % 8 + 2;
    const tens = day % 8 + 2;
    const amount = (seed % 12 + 3 + Math.floor(index / 12) * 12) * 20;

    switch (seed % 6) {
        case 0:
            return [`25 × ${small * 4}`, String(100 * small), `Сгруппируй 25 × 4: это 100. Осталось умножить 100 на ${small}.`];
        case 1:
            return [`15% от ${amount}`, String(amount * 15 / 100), `10% — это ${amount / 10}, а 5% — ${amount / 20}. Сложи их.`];
        case 2:
            return [`${tens * 10 - 1} + ${small * 7}`, String(tens * 10 - 1 + small * 7), `Округли первое число до ${tens * 10}, сложи и вычти 1.`];
        case 3:
            return [`0,25 × ${small * 12}`, String(small * 3), "0,25 — это четверть. Раздели число на 4."];
        case 4:
            return [`${small * 4} + ${tens} × 5`, String(small * 4 + tens * 5), `Сначала умножь ${tens} на 5, затем прибавь ${small * 4}.`];
        default: {
            const prefix = tens + Math.floor(index / 6);
            const number = prefix * 10 + 5;
            return [`${number}²`, String(number ** 2), `Умножь ${prefix} на ${prefix + 1} и припиши 25: ${prefix * (prefix + 1)} → ${number ** 2}.`];
        }
    }
}
