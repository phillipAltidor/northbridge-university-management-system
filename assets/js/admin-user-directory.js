/* Role changes reset only directory filters; all filtering remains server-side. */
(() => {
    const form = document.querySelector('[data-user-directory-filters]');
    const role = form?.querySelector('[data-directory-role]');
    if (!role) return;
    role.addEventListener('change', () => {
        form.querySelectorAll('[data-role-filter]').forEach(field => {
            field.hidden = true;
            field.querySelectorAll('input,select').forEach(control => {
                control.value = '';
                control.disabled = true;
            });
        });
        form.requestSubmit();
    });
})();
