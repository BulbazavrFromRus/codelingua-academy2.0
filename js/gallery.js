(function () {
    const gallery = document.getElementById("lessonGallery");
    if (!Array.isArray(window.lessonPhotos) || !window.lessonPhotos.length) return;

    const figures = window.lessonPhotos.map(photo => {
        const figure = document.createElement("figure");
        const link = document.createElement("a");
        const image = document.createElement("img");
        const caption = photo.caption || "";
        const url = "photo.php?id=" + encodeURIComponent(photo.id);

        link.href = url;
        link.target = "_blank";
        link.rel = "noopener";
        link.className = "gallery-photo";
        link.setAttribute("aria-label", caption
            ? "Открыть фотографию в новой вкладке: " + caption
            : "Открыть фотографию занятия в новой вкладке");
        image.src = url;
        image.alt = caption || "Фото занятия";
        image.loading = "lazy";
        image.decoding = "async";
        const arrow = document.createElement("span");
        arrow.className = "gallery-expand";
        arrow.setAttribute("aria-hidden", "true");
        arrow.textContent = "↗";
        link.append(image, arrow);
        figure.append(link);
        if (caption) {
            const description = document.createElement("figcaption");
            description.textContent = caption;
            figure.append(description);
        }
        return figure;
    });

    gallery.replaceChildren(...figures);
})();
