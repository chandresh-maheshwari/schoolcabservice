(() => {
    if (window.panelJwt) return;
    const { refresh, login } = document.currentScript.dataset;
    const send = window.fetch.bind(window);
    const read = () => localStorage.getItem('token');
    let pending;

    function remaining(token) {
        try {
            const payload = token.split('.')[1].replace(/-/g, '+').replace(/_/g, '/');
            return JSON.parse(atob(payload)).exp * 1000 - Date.now() || 0;
        } catch {
            return 0;
        }
    }

    async function rotate(previous) {
        if (read() !== previous) return read();
        const result = await send(refresh, {
            method: 'POST', credentials: 'same-origin', redirect: 'error',
            headers: { Accept: 'application/json', Authorization: 'Bearer ' + previous },
        });
        if (read() !== previous) return read();
        if (result.status === 401) {
            localStorage.removeItem('token');
            location.replace(login);
            throw new Error('Please sign in again.');
        }
        if (!result.ok) throw new Error('Token refresh unavailable.');
        const data = await result.json();
        if (!data.token) throw new Error('Missing refreshed token.');
        if (read() === previous) localStorage.setItem('token', data.token);
        return read();
    }

    function renew(previous) {
        if (!pending) {
            const task = navigator.locks
                ? navigator.locks.request('panel-jwt-refresh', () => rotate(previous))
                : rotate(previous);
            pending = task.finally(() => { pending = null; });
        }
        return pending;
    }

    function needsRefresh() {
        const token = read();
        return Boolean(pending || (token && remaining(token) < 30000));
    }

    function ready() {
        const token = read();
        if (pending) return pending;
        return needsRefresh() ? renew(token) : Promise.resolve(token);
    }

    // Do not extend a Laravel session indefinitely just because a tab is open.
    window.panelJwt = { ready, renew, needsRefresh };
    function onResume() {
        if (!document.hidden) ready().catch(() => { /* Retry on the next API call. */ });
    }
    document.addEventListener('visibilitychange', onResume);
    onResume();
})();
