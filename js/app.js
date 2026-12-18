/* =========================================================================
   РЕНДЕР И ЛОГИКА САЙТА  (js/app.js)
   -------------------------------------------------------------------------
   Читает объект CONFIG (из файла config.js, подключённого раньше этого
   файла в index.html) и строит из него страницу. Обычно менять не нужно —
   для правки текста редактируйте js/config.js.
   ========================================================================= */
function el(tag, attrs = {}, html = ""){
    const node = document.createElement(tag);
    for(const k in attrs) node.setAttribute(k, attrs[k]);
    node.innerHTML = html;
    return node;
}
function esc(s){
    return String(s).replace(/[&<>"']/g, m => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[m]));
}

// ---- hero ----
document.getElementById("heroTitle").innerHTML = CONFIG.hero.titleHtml;
document.getElementById("heroLede").textContent = CONFIG.hero.lede;
document.title = `${CONFIG.brand.name} — английский язык с репетитором`;
document.getElementById("footerName").textContent = CONFIG.brand.footer;
document.getElementById("contactLede").textContent = CONFIG.contact.lede;

// ---- terminal typing animation ----
function typeSentence(){
    const body = document.getElementById("termBody");
    body.innerHTML = "";
    const line1 = el("div", {class:"term-line term-comment"}, "// анализ предложения");
    const line2 = el("div", {class:"term-line"});
    const output = el("div", {class:"term-line term-output hidden"}, "✓ Fluency.compile() — 0 errors");
    body.append(line1, line2, output);

    const tokens = CONFIG.hero.sentence;
    if (matchMedia("(prefers-reduced-motion: reduce)").matches) {
        tokens.forEach(tk => {
            line2.append(el("span", {class: `tok-${tk.t}`}, esc(tk.w)), " ");
        });
        output.classList.remove("hidden");
        return;
    }
    let i = 0;
    function typeToken(){
        if(i >= tokens.length){
            output.classList.remove("hidden");
            return;
        }
        const tk = tokens[i];
        const cls = tk.t === "plain" ? "" : `tok-${tk.t}`;
        const span = el("span", cls ? {class:cls} : {}, esc(tk.w));
        const oldCursor = line2.querySelector(".cursor");
        if(oldCursor) oldCursor.remove();
        line2.appendChild(span);
        line2.appendChild(document.createTextNode(" "));
        const cur = el("span", {class:"cursor"});
        line2.appendChild(cur);
        i++;
        setTimeout(typeToken, 260);
    }
    typeToken();
}
typeSentence();

// ---- ticker strip (генерируется из названий курсов) ----
(function buildTicker(){
    const track = document.getElementById("tickerTrack");
    if(!track) return;
    const items = CONFIG.courses.map(c => `<b>${esc(c.title)}</b>&nbsp; ${esc(c.level)}`);
    const half = items.map(t => `<span>${t}</span><span class="tick-sep">✳</span>`).join("");
    track.innerHTML = half + half; // дублируем для бесшовной анимации
})();

// ---- about ----
const aboutCard = document.getElementById("aboutCard");
aboutCard.innerHTML = `
  <h3 class="tutor-name">${esc(CONFIG.tutor.name)}</h3>
  <p class="tutor-role">${esc(CONFIG.tutor.role)}</p>
  <dl>${CONFIG.tutor.facts.map(f => `<div class="tutor-fact"><dt>${esc(f.k)}</dt><dd>${esc(f.v)}</dd></div>`).join("")}</dl>
`;

document.getElementById("aboutBody").innerHTML = CONFIG.about.paragraphs.map(p => `<p>${esc(p)}</p>`).join("");

// ---- courses ----
const courseGrid = document.getElementById("courseGrid");
CONFIG.courses.forEach((c, idx) => {
    const card = el("article", {class:`course-card${c.featured ? " featured" : ""}`, "data-subject": c.subject || "english"});
    card.innerHTML = `
    ${c.format ? `<span class="course-format">${esc(c.format)}</span>` : ""}
    <h3 class="course-title">${esc(c.title)}</h3>
    <p class="course-desc">${esc(c.desc)}</p>
    <div class="course-meta"><span>${esc(c.level)}</span><span>${esc(c.duration)}</span></div>
    <a class="course-booking" href="#contact" data-course="${idx + 1}" aria-label="Выбрать курс «${esc(c.title)}»">Выбрать курс <span aria-hidden="true">↗</span></a>
  `;
    courseGrid.appendChild(card);
});

// ---- steps ----
const stepsGrid = document.getElementById("stepsGrid");
CONFIG.steps.forEach((s, idx) => {
    const step = el("li", {class:"step"});
    step.innerHTML = `
        <span class="step-num" aria-hidden="true">${idx + 1}</span>
        <div class="process-card"><h3>${esc(s.title)}</h3><p>${esc(s.text)}</p></div>
    `;
    stepsGrid.appendChild(step);
});

// ---- reviews ----
const reviewGrid = document.getElementById("reviewGrid");
CONFIG.reviews.forEach(review => {
    const card = el("figure", {class:"review-card"});
    const initial = review.name.charAt(0);
    card.innerHTML = `
      <span class="review-quote" aria-hidden="true">“</span>
      <blockquote class="review-text">${esc(review.text)}</blockquote>
      <figcaption class="review-who">
          <span class="avatar" aria-hidden="true">${esc(initial)}</span>
          <span class="review-identity">
              <strong>${esc(review.name)}</strong>
              <span>${esc(review.role)}</span>
          </span>
      </figcaption>
    `;
    reviewGrid.appendChild(card);
});

// ---- faq ----
const faqList = document.getElementById("faqList");
CONFIG.faq.forEach((f, idx) => {
    const item = el("details", {class:"faq-item"});
    if(idx === 0) item.setAttribute("open", "");
    item.innerHTML = `<summary>${esc(f.q)}</summary><p>${esc(f.a)}</p>`;
    faqList.appendChild(item);
});

// ---- contact channels ----
// SVG-иконки по названию канала (вместо emoji — для единого стиля)
const CHANNEL_ICONS = {
    telegram: `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4 20-7z"/></svg>`,
    whatsapp: `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>`,
    email: `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>`,
};
const contactChannels = document.getElementById("contactChannels");
CONFIG.contact.channels.forEach(c => {
    const a = el("a", {class:"channel", href:c.href, target:"_blank", rel:"noopener"});
    const icon = CHANNEL_ICONS[c.label.toLowerCase()] || esc(c.icon);
    a.innerHTML = `<span class="ic">${icon}</span><span class="ch-text"><span class="ch-label">${esc(c.label)}</span><span class="ch-value">${esc(c.value)}</span></span><span class="ch-arrow" aria-hidden="true">↗</span>`;
    contactChannels.appendChild(a);
});

/* =========================================================================
   ИНТЕРАКТИВНОСТЬ
   ========================================================================= */

const filterButtons = Array.from(document.querySelectorAll(".course-filters button"));
const courseCards = Array.from(courseGrid.children);
const courseStatus = document.getElementById("courseStatus");

document.querySelectorAll("[data-filter]").forEach(control => {
    control.addEventListener("click", () => {
        const filter = control.dataset.filter;
        filterButtons.forEach(button => {
            button.setAttribute("aria-pressed", String(button.dataset.filter === filter));
        });
        let visibleCount = 0;
        courseCards.forEach(card => {
            card.hidden = filter !== "all" && card.dataset.subject !== filter;
            if (!card.hidden) visibleCount++;
        });
        courseStatus.textContent = `Курсов в списке: ${visibleCount}`;
    });
});

const courseSelect = document.getElementById("f-course");
const levelGroup = document.getElementById("levelGroup");
const levelSelect = document.getElementById("f-level");
const bookingCourse = document.getElementById("bookingCourse");

CONFIG.courses.forEach(course => {
    const option = new Option(course.title, course.title);
    option.dataset.subject = course.subject;
    courseSelect.add(option);
});

function updateLevel() {
    const isMath = courseSelect.selectedOptions[0]?.dataset.subject === "math";
    levelGroup.hidden = isMath;
    levelSelect.disabled = isMath;
    bookingCourse.textContent = courseSelect.value ? `Вы выбрали «${courseSelect.value}».` : "";
    bookingCourse.hidden = !courseSelect.value;
}

courseSelect.addEventListener("change", updateLevel);
window.addEventListener("pageshow", updateLevel);
document.querySelectorAll("[data-course], [data-exam-course]").forEach(link => {
    link.addEventListener("click", event => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const courseTitle = link.dataset.examCourse ?? CONFIG.courses[Number(link.dataset.course) - 1]?.title;
        if (courseTitle) courseSelect.value = courseTitle;
        updateLevel();
    });
});

// форма — отправляется в фоне (AJAX) на Formspree, без перехода на другую страницу
const form = document.getElementById("bookingForm");
const formStatus = document.getElementById("formStatus");
const submitBtn = form.querySelector('button[type="submit"]');

form.addEventListener("submit", async (e) => {
    e.preventDefault();
    if (form.hidden || submitBtn.disabled) return;

    const name = form.elements.namedItem("name").value.trim();
    const contact = form.elements.namedItem("contact").value.trim();
    if(!name || !contact){
        formStatus.textContent = "Заполните имя и контакт, пожалуйста.";
        formStatus.className = "form-status err";
        return;
    }

    const originalBtnText = submitBtn.textContent;
    submitBtn.disabled = true;
    submitBtn.textContent = "Отправляю…";
    formStatus.textContent = "";
    formStatus.className = "form-status";

    // Таймаут распространяется и на чтение ответа.
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 15000);
    try{
        const response = await fetch(form.action, {
            method: "POST",
            body: new FormData(form),
            headers: { "Accept": "application/json" },
            signal: controller.signal
        });

        if(response.ok){
            formStatus.textContent = "Спасибо! Заявка отправлена — я свяжусь с вами в течение дня.";
            formStatus.className = "form-status ok";
            form.reset();
            updateLevel();
        } else {
            // Пытаемся вытащить конкретную причину из ответа Formspree
            let reason = "";
            try{
                const data = await response.json();
                if(Array.isArray(data.errors) && data.errors.length){
                    reason = data.errors.map(e => e.message).join("; ");
                } else if(data.error){
                    reason = data.error;
                }
            } catch(_){ /* ответ не в формате JSON — оставляем общее сообщение */ }

            if(response.status === 429){
                formStatus.textContent = "Слишком много попыток подряд — подождите пару минут и отправьте снова, либо напишите в Telegram/WhatsApp.";
            } else if(reason){
                formStatus.textContent = `Не получилось отправить (${reason}). Напишите напрямую в Telegram/WhatsApp.`;
            } else {
                formStatus.textContent = `Не получилось отправить (ошибка ${response.status}). Попробуйте ещё раз или напишите в Telegram/WhatsApp.`;
            }
            formStatus.className = "form-status err";
        }
    } catch(err){
        formStatus.textContent = err.name === "AbortError"
            ? "Сервер долго не отвечает. Попробуйте ещё раз или напишите напрямую в Telegram/WhatsApp."
            : "Нет соединения. Проверьте интернет и попробуйте ещё раз, либо напишите в Telegram/WhatsApp.";
        formStatus.className = "form-status err";
    } finally {
        clearTimeout(timer);
        submitBtn.disabled = false;
        submitBtn.textContent = originalBtnText;
    }
});