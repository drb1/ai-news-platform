(() => {
    const widgets = [...document.querySelectorAll('[data-video-showcase]')];
    const valid = id => /^[A-Za-z0-9_-]{11}$/.test(id || '');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let active = null;
    const frame = widget => widget.querySelector('[data-showcase-player]');
    function load(widget, autoplay) {
        const player = frame(widget), id = player.dataset.videoId;
        if (!valid(id)) return;
        if (active && active !== widget) {
            const other = frame(active);
            other.src = 'about:blank';
            active.dataset.loaded = '0';
        }
        active = widget;
        player.src = 'https://www.youtube-nocookie.com/embed/' + id +
            '?autoplay=' + (autoplay ? '1' : '0') + '&mute=' + (autoplay ? '1' : '0') + '&playsinline=1&controls=1&rel=0';
        widget.dataset.loaded = '1';
    }
    for (const widget of widgets) {
        widget.addEventListener('click', event => {
            const button = event.target.closest('[data-showcase-select]');
            if (!button || !widget.contains(button) || !valid(button.dataset.videoId)) return;
            const player = frame(widget);
            const main = widget.querySelector('[data-showcase-main-title]');
            const card = button.closest('.showcase-card').querySelector('[data-showcase-card-title]');
            const previous = {id: player.dataset.videoId, title: main.textContent, href: main.getAttribute('href')};
            const next = {id: button.dataset.videoId, title: card.textContent, href: card.getAttribute('href')};
            player.dataset.videoId = next.id;
            player.title = next.title;
            main.textContent = next.title;
            main.setAttribute('href', next.href);
            widget.querySelector('[data-showcase-external]').href = 'https://www.youtube.com/watch?v=' + next.id;
            button.dataset.videoId = previous.id;
            const thumb = button.querySelector('img');
            if (thumb) {
                thumb.removeAttribute('srcset');
                thumb.removeAttribute('sizes');
                thumb.classList.remove('is-logo-fallback');
                thumb.dataset.thumbnailFallbacks = JSON.stringify([thumb.dataset.thumbnailLogo, '/images/news-placeholder.svg'].filter(Boolean));
                thumb.src = 'https://i.ytimg.com/vi/' + previous.id + '/hqdefault.jpg';
            }
            button.setAttribute('aria-label', widget.dataset.playLabel + ': ' + previous.title);
            card.textContent = previous.title;
            card.setAttribute('href', previous.href);
            load(widget, true);
        });
    }
    if ('IntersectionObserver' in window) {
        const observer = new IntersectionObserver(entries => {
            for (const entry of entries) {
                const widget = entry.target;
                if (entry.isIntersecting && entry.intersectionRatio >= 0.25 && widget.dataset.loaded !== '1') {
                    if (active && active !== widget && frame(active).getBoundingClientRect().bottom > 0 && frame(active).getBoundingClientRect().top < innerHeight) continue;
                    load(widget, widget.dataset.autoplay === '1' && !reduced);
                }
            }
        }, {threshold: [0, 0.25]});
        widgets.forEach(widget => observer.observe(widget));
    } else if (widgets.length) load(widgets[0], widgets[0].dataset.autoplay === '1' && !reduced);
})();
