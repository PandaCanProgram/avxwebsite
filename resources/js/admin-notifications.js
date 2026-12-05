const notificationWidget = document.querySelector('[data-workspace-notifications]');

if (notificationWidget && window.fetch) {
    const bell = notificationWidget.querySelector('[data-notification-bell]');
    const badge = notificationWidget.querySelector('[data-notification-badge]');
    const items = notificationWidget.querySelector('[data-notification-items]');
    const form = notificationWidget.querySelector('[data-notifications-read-all]');
    const readButton = notificationWidget.querySelector('[data-notifications-read-button]');
    const status = notificationWidget.querySelector('[data-notification-status]');
    const close = notificationWidget.querySelector('[data-notification-close]');
    let count = Number(notificationWidget.dataset.unreadCount);
    let busy = false;
    let expired = false;
    let timer;

    const render = (data) => {
        const nextCount = Number(data.count);
        if (nextCount !== count) {
            status.textContent = `${nextCount} unread ${nextCount === 1 ? 'notification' : 'notifications'}.`;
        }
        count = nextCount;
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.hidden = count === 0;
        readButton.disabled = count === 0;
        bell.setAttribute('aria-label', `Notifications, ${count} unread`);
        if (!items.contains(document.activeElement)) {
            const previousScroll = items.scrollTop;
            items.innerHTML = data.html;
            items.scrollTop = previousScroll;
        }
    };
    const schedule = () => {
        clearTimeout(timer);
        if (!expired && !document.hidden) {
            timer = setTimeout(refresh, 12000);
        }
    };
    const request = async (url, options = {}) => {
        const response = await fetch(url, {
            credentials: 'same-origin',
            signal: typeof AbortSignal !== 'undefined' && AbortSignal.timeout ? AbortSignal.timeout(10000) : undefined,
            ...options,
            headers: { Accept: 'application/json', ...options.headers },
        });
        if (response.redirected || [401, 403, 419].includes(response.status)) {
            expired = true;
            throw new Error('Reload this page to refresh your sign-in.');
        }
        if (!response.ok) {
            throw new Error('Unable to refresh notifications. Please try again.');
        }
        return response.json();
    };
    const refresh = async () => {
        if (busy || expired || document.hidden) {
            return;
        }
        busy = true;
        try {
            render(await request(notificationWidget.dataset.notificationsUrl));
        } catch (failure) {
            if (notificationWidget.open) {
                status.textContent = expired ? failure.message : 'Connection interrupted. Retrying automatically…';
            }
        } finally {
            busy = false;
            schedule();
        }
    };
    const closePanel = () => {
        notificationWidget.open = false;
        bell.focus();
    };
    close.hidden = false;
    close.addEventListener('click', closePanel);
    notificationWidget.addEventListener('toggle', () => {
        if (notificationWidget.open) {
            refresh();
        }
    });
    notificationWidget.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && notificationWidget.open) {
            event.preventDefault();
            closePanel();
        }
    });
    document.addEventListener('click', (event) => {
        if (notificationWidget.open && !notificationWidget.contains(event.target)) {
            notificationWidget.open = false;
        }
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy || expired || count === 0) {
            return;
        }
        busy = true;
        readButton.disabled = true;
        status.textContent = 'Marking notifications as read…';
        try {
            render(await request(form.action, { method: 'POST', body: new FormData(form) }));
            status.textContent = 'All notifications marked as read.';
        } catch (failure) {
            status.textContent = expired ? failure.message : 'Could not mark notifications as read. Please try again.';
        } finally {
            busy = false;
            readButton.disabled = count === 0;
            schedule();
        }
    });
    document.addEventListener('visibilitychange', () => {
        clearTimeout(timer);
        if (!document.hidden) {
            refresh();
        }
    });
    window.addEventListener('workspace-notifications-read', refresh);
    window.addEventListener('pageshow', refresh);
    schedule();
}
