const documentaryPlayer = document.querySelector('[data-documentary-player]');

if (documentaryPlayer) {
    const video = documentaryPlayer.querySelector('[data-documentary-video]');
    const choices = [...documentaryPlayer.querySelectorAll('[data-documentary-choice]')];
    const title = documentaryPlayer.querySelector('[data-documentary-title]');
    const batch = documentaryPlayer.querySelector('[data-documentary-batch]');
    const duration = documentaryPlayer.querySelector('[data-documentary-duration]');
    const description = documentaryPlayer.querySelector('[data-documentary-description]');
    const position = documentaryPlayer.querySelector('[data-documentary-position]');
    const status = documentaryPlayer.querySelector('[data-documentary-status]');
    const error = documentaryPlayer.querySelector('[data-documentary-error]');
    const fallback = documentaryPlayer.querySelector('[data-documentary-fallback]');
    let currentChoice = choices.find((choice) => choice.getAttribute('aria-current') === 'true');
    let selectionVersion = 0;

    const reportPlayback = (choice, version) => {
        try {
            const playback = video.play();
            playback?.catch(() => {
                if (version === selectionVersion && !video.error) {
                    status.textContent = 'Ready to watch. Press play on the video player.';
                }
            });
        } catch {
            if (choice === currentChoice) {
                status.textContent = 'Ready to watch. Press play on the video player.';
            }
        }
    };

    choices.forEach((choice, index) => {
        choice.addEventListener('click', (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }
            event.preventDefault();
            const version = ++selectionVersion;
            if (choice !== currentChoice) {
                video.pause();
                currentChoice = choice;
                choices.forEach((item) => {
                    if (item === choice) {
                        item.setAttribute('aria-current', 'true');
                    } else {
                        item.removeAttribute('aria-current');
                    }
                    item.querySelector('[data-documentary-choice-state]').textContent = item === choice ? 'Selected' : 'Watch film';
                });
                video.poster = choice.dataset.filmPoster;
                video.src = choice.href;
                video.setAttribute('aria-label', `${choice.dataset.filmBatch} — ${choice.dataset.filmTitle}`);
                title.textContent = choice.dataset.filmTitle;
                batch.textContent = choice.dataset.filmBatch;
                description.textContent = choice.dataset.filmDescription;
                duration.textContent = choice.dataset.filmDuration;
                position.textContent = `${String(index + 1).padStart(2, '0')} / ${String(choices.length).padStart(2, '0')}`;
                fallback.href = choice.href;
                error.hidden = true;
                video.load();
            }
            status.textContent = `Loading ${choice.dataset.filmBatch} — ${choice.dataset.filmTitle}…`;
            reportPlayback(choice, version);
            video.focus({ preventScroll: true });
            if (window.matchMedia('(max-width: 760px)').matches) {
                video.scrollIntoView({ block: 'center', behavior: 'instant' });
            }
        });
    });

    video.addEventListener('playing', () => {
        error.hidden = true;
        status.textContent = `Now playing: ${currentChoice.dataset.filmBatch} — ${currentChoice.dataset.filmTitle}.`;
    });
    video.addEventListener('waiting', () => { status.textContent = 'Buffering. Playback will resume when the video is ready.'; });
    video.addEventListener('error', () => {
        if (video.error) {
            error.hidden = false;
            status.textContent = 'Video unavailable.';
        }
    });
    video.addEventListener('ended', () => { status.textContent = 'Film finished. Choose another story from the collection.'; });
    window.addEventListener('pagehide', () => { video.pause(); });
}
