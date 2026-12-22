(() => {
    const { url, page, csrf } = document.currentScript.dataset;
    const recent = new Map();
    function report(kind, line = 0) {
        const now = performance.now();
        if (now - (recent.get(kind) ?? -Infinity) < 1500) return;
        recent.set(kind, now);
        // Only send fixed categories. Never send DOM text, input values or exception messages.
        fetch(url, {
            method: 'POST', credentials: 'same-origin', keepalive: true,
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ page, kind, line })
        }).catch(() => {});
    }
    window.addEventListener('error', event => {
        if (event instanceof ErrorEvent) report('JavaScript error', event.lineno);
    });
    window.addEventListener('unhandledrejection', () => report('Unhandled promise rejection'));
    document.addEventListener('invalid', event => {
        report(event.target.validity?.valueMissing ? 'Required field missing' : 'Form validation failed');
    }, true);

    function classify(text) {
        if (/pixels|dimensions|file size|image size|kilobytes|\b[mk]b\b/i.test(text)) return 'File size or dimensions';
        if (/required|mandatory|cannot be blank/i.test(text)) return 'Required field missing';
        if (/duplicate|already|unique/i.test(text)) {
            if (/e-?mail/i.test(text)) return 'Duplicate email';
            if (/phone|mobile/i.test(text)) return 'Duplicate mobile';
            return 'Duplicate value';
        }
        if (/aa?dhaa?r/i.test(text)) return 'Invalid Aadhaar';
        if (/licen[cs]e/i.test(text)) return 'Invalid driving licence';
        if (/image|upload|file/i.test(text)) return 'Invalid file';
        return 'Client operation failed';
    }
    // Forms also render inline errors and SweetAlert dialogs without submitting.
    const selector = '.error-message, .invalid-feedback, label.error, .swal2-popup, .toast-error';
    function check(node) {
        if (node.matches('.swal2-popup') && !node.querySelector('.swal2-error')) return;
        if (!node.isConnected || !node.getClientRects().length || !node.textContent.trim()) return;
        // A failed AJAX response may also be displayed as a popup.
        const now = performance.now();
        if (performance.getEntriesByType('resource').some(entry =>
            now - entry.responseEnd < 1500 && entry.serverTiming?.some(metric => metric.name === 'scb-failure')
        )) return;
        report(classify(node.textContent));
    }
    document.addEventListener('DOMContentLoaded', () => {
        new MutationObserver(records => {
            const errors = new Set();
            for (const record of records) {
                const parent = record.target.closest(selector);
                if (parent) errors.add(parent);
                for (const node of record.addedNodes) {
                    if (node.nodeType !== 1) continue;
                    if (node.matches(selector)) errors.add(node);
                    node.querySelectorAll(selector).forEach(error => errors.add(error));
                }
            }
            errors.forEach(check);
        }).observe(document.body, { childList: true, subtree: true });
    });
})();
