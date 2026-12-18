// Forms with data-confirm="Question?" ask before submitting (e.g. cancelling a booking).
// Kept out of inline onsubmit attributes so the Content-Security-Policy can forbid inline scripts.
document.addEventListener('submit', (event) => {
    const form = event.target;
    const question = form.dataset?.confirm;
    if (question && !window.confirm(question)) {
        event.preventDefault();
        return;
    }

    // A second click while the first POST is on its way would send it twice. GET forms (filters,
    // downloads) are left alone: a download never leaves the page, so they would stay locked.
    if (form.method !== 'post') {
        return;
    }
    if (form.dataset.submitting) {
        event.preventDefault();
        return;
    }
    form.dataset.submitting = '1';
    form.setAttribute('aria-busy', 'true');
});

// The back button can restore a page from cache with the form still marked as sending.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting]').forEach((form) => {
        delete form.dataset.submitting;
        form.removeAttribute('aria-busy');
    });
});
