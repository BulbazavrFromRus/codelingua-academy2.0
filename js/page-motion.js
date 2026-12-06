(() => {
    const header = document.getElementById("siteHeader");
    const burger = document.getElementById("burger");
    const tabs = document.getElementById("tabs");
    const progress = header.querySelector(".scroll-progress");
    const hero = document.getElementById("top");
    const reducedMotion = matchMedia("(prefers-reduced-motion: reduce)");
    const mobileNav = matchMedia("(max-width: 1240px)");
    const sectionLinks = Array.from(tabs.querySelectorAll('a[href^="#"]'), link => ({
        link,
        section: document.getElementById(link.hash.slice(1))
    }));

    function setMenu(open) {
        tabs.classList.toggle("open", open);
        burger.setAttribute("aria-expanded", String(open));
        burger.setAttribute("aria-label", open ? "Закрыть меню" : "Открыть меню");
    }

    burger.addEventListener("click", () => {
        const open = !tabs.classList.contains("open");
        setMenu(open);
        if (open) sectionLinks[0].link.focus();
    });
    mobileNav.addEventListener("change", () => setMenu(false));
    header.addEventListener("keydown", event => {
        if (event.key === "Escape" && tabs.classList.contains("open")) {
            setMenu(false);
            burger.focus();
        }
    });
    header.addEventListener("focusout", event => {
        if (event.relatedTarget && !header.contains(event.relatedTarget)) setMenu(false);
    });
    tabs.addEventListener("click", event => {
        const link = event.target.closest("a");
        if (!link || !tabs.classList.contains("open")) return;
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        setMenu(false);
        const destination = sectionLinks.find(item => item.link === link)?.section;
        if (destination) {
            destination.tabIndex = -1;
            destination.focus({preventScroll: true});
        }
    });

    let frame = 0;
    let activeLink;
    function updateScroll() {
        frame = 0;
        const maxScroll = document.documentElement.scrollHeight - window.innerHeight;
        const scroll = Math.max(0, window.scrollY);
        const ratio = maxScroll > 0 ? Math.min(scroll / maxScroll, 1) : 0;
        progress.style.transform = `scaleX(${ratio})`;

        const headerHeight = header.offsetHeight;
        const marker = headerHeight + Math.min(96, window.innerHeight * 0.15);
        let current = sectionLinks[0].link;
        for (const {link, section} of sectionLinks) {
            if (section.getBoundingClientRect().top > marker) break;
            current = link;
        }
        if (ratio === 1) current = sectionLinks.at(-1).link;
        if (current !== activeLink) {
            sectionLinks.forEach(({link}) => {
                link.classList.toggle("active", link === current);
                if (link === current) link.setAttribute("aria-current", "location");
                else link.removeAttribute("aria-current");
            });
            activeLink = current;
        }

        if (!reducedMotion.matches && scroll <= hero.offsetHeight) {
            hero.style.setProperty("--hero-shift", `${scroll * 0.18}px`);
        }
    }

    function scheduleScroll() {
        if (!frame) frame = requestAnimationFrame(updateScroll);
    }

    window.addEventListener("scroll", scheduleScroll, {passive: true});
    window.addEventListener("resize", scheduleScroll);
    reducedMotion.addEventListener("change", scheduleScroll);
    if ("ResizeObserver" in window) {
        new ResizeObserver(scheduleScroll).observe(document.body);
    }
    scheduleScroll();

    if (!("IntersectionObserver" in window) || !Element.prototype.animate) return;
    const animations = new Set();
    reducedMotion.addEventListener("change", () => {
        if (reducedMotion.matches) animations.forEach(animation => animation.cancel());
    });

    const observer = new IntersectionObserver(entries => {
        for (const {isIntersecting, target} of entries) {
            if (!isIntersecting || !target.getClientRects().length) continue;
            observer.unobserve(target);
            if (reducedMotion.matches || target.matches(":focus-within")) continue;

            const row = Array.from(target.parentElement.children)
                .filter(sibling => !sibling.hidden && sibling.offsetTop === target.offsetTop);
            const delay = Math.min(row.indexOf(target), 4) * 55;
            const animation = target.animate(
                [{opacity: 0.35, translate: "0 22px"}, {opacity: 1, translate: "0 0"}],
                {duration: 520, delay, easing: "cubic-bezier(.2,.7,.2,1)", fill: "backwards"}
            );
            animations.add(animation);
            const cancelOnFocus = () => animation.cancel();
            const cleanup = () => {
                animations.delete(animation);
                target.removeEventListener("focusin", cancelOnFocus);
            };
            target.addEventListener("focusin", cancelOnFocus, {once: true});
            animation.finished.then(cleanup, cleanup);
        }
    }, {rootMargin: "0px 0px -24px", threshold: 0});

    document.querySelectorAll(
        ".reveal, .section-head, .course-card, .step, .review-card, .lesson-gallery figure, .price-card"
    ).forEach(item => observer.observe(item));
})();
