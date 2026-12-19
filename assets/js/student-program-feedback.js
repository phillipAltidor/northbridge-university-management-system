(() => {
    const feedback = document.querySelector('[data-program-feedback]');
    if (!feedback || typeof feedback.showModal !== 'function') return;
    feedback.removeAttribute('open');
    feedback.showModal();
    feedback.addEventListener('close', () => {
        const id = Number(feedback.dataset.programId);
        const rowButton = id > 0 && document.querySelector(`tr[data-catalog-program="${id}"] button[type="submit"]`);
        const target = rowButton || document.querySelector('.program-change-form button[type="submit"]') || document.querySelector('.program-picker button');
        target?.focus();
    });
})();
