// Submit once: a form whose submit button carries [data-loading-text] swaps to that
// text and ignores a second submit. aria-disabled (not disabled) keeps focus on the button.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;

    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }
    if (event.defaultPrevented) return;

    const buttons = form.querySelectorAll('button[data-loading-text]');
    if (buttons.length === 0) return;

    form.dataset.submitting = 'true';
    buttons.forEach((button) => {
        button.setAttribute('aria-disabled', 'true');
        button.setAttribute('aria-busy', 'true');
        button.querySelector('[data-btn-label]')?.classList.add('hidden');
        button.querySelector('[data-btn-loading]')?.classList.remove('hidden');
    });
});

// Back/forward cache restores the page mid-submit; reset it.
window.addEventListener('pageshow', (event) => {
    if (!event.persisted) return;
    document.querySelectorAll('form[data-submitting]').forEach((form) => {
        delete form.dataset.submitting;
        form.querySelectorAll('button[data-loading-text]').forEach((button) => {
            button.removeAttribute('aria-disabled');
            button.removeAttribute('aria-busy');
            button.querySelector('[data-btn-label]')?.classList.remove('hidden');
            button.querySelector('[data-btn-loading]')?.classList.add('hidden');
        });
    });
});

// After a failed submit the server re-renders the form with aria-invalid fields:
// move focus to the first one so keyboard and screen-reader users land on the problem.
// Error redirects can carry a #fragment (a section or a list row). A browser that scrolls to a
// fragment whose target is not focusable clears focus after DOMContentLoaded, so the focus is
// applied again once the page has loaded, and only while nothing else holds it.
function focusFirstInvalid() {
    if (document.activeElement && document.activeElement !== document.body) return;
    document.querySelector('[aria-invalid="true"]')?.focus();
}

document.addEventListener('DOMContentLoaded', focusFirstInvalid);
window.addEventListener('load', () => setTimeout(focusFirstInvalid, 0));
