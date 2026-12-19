(() => {
    const feedback = document.querySelector('[data-registration-feedback]');
    if (feedback && typeof feedback.showModal === 'function') {
        feedback.removeAttribute('open');
        feedback.showModal();
        feedback.addEventListener('keydown', event => {
            if (event.key !== 'Tab') return;
            const items = [...feedback.querySelectorAll('button:not([disabled]), [href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')].filter(item => item.getClientRects().length);
            const first = items[0], last = items[items.length - 1];
            if (!first) { event.preventDefault(); feedback.tabIndex = -1; feedback.focus(); return; }
            if (!feedback.contains(document.activeElement) || (event.shiftKey && document.activeElement === first) || (!event.shiftKey && document.activeElement === last)) {
                event.preventDefault(); (event.shiftKey ? last : first).focus();
            }
        });
        feedback.addEventListener('close', () => {
            const crn = Number(feedback.dataset.crn);
            const action = crn > 0 && document.querySelector(`tr[data-registration-crn="${crn}"] [data-registration-action] button`);
            (action || document.querySelector('.registration-filters button'))?.focus();
        });
    }
    document.querySelectorAll('[data-registration-action]').forEach(form => {
        form.addEventListener('submit', () => { form.querySelector('button[type="submit"]').disabled = true; });
    });
    window.addEventListener('pageshow', () => {
        document.querySelectorAll('[data-registration-action] button').forEach(button => { button.disabled = false; });
    });
})();

// A different semester label invalidates the old physical ID; the server resolves
// that new term and asks for an exact record when its label is ambiguous.
document.querySelectorAll('.registration-filters').forEach(form => {
  const term = form.querySelector('select[name="term"]');
  const identity = form.querySelector('select[name="semester_ID"]');
  if (term && identity) term.addEventListener('change', () => { identity.disabled = true; });
});
