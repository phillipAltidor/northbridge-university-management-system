(() => {
  'use strict';
  const form = document.querySelector('[data-student-program-selection]');
  if (!form) return;
  const field = form.querySelector('[data-concentration-field]');
  const select = form.elements.concentration;
  const update = () => {
    const primary = Number(form.dataset.primaryMajor);
    const needs = form.dataset.kind === 'major' && (form.dataset.operation === 'add' ? !primary : form.dataset.operation === 'replace' && Number(form.elements.old_id?.value) === primary);
    const values = needs ? JSON.parse(form.elements.new_id?.selectedOptions[0]?.dataset.concentrations || '[]') : [];
    const previous = select.value;
    select.replaceChildren(new Option('Select a concentration', ''));
    values.forEach(value => select.add(new Option(value, value)));
    if (values.includes(previous)) select.value = previous;
    field.hidden = !values.length; select.disabled = !values.length; select.required = !!values.length;
  };
  form.elements.new_id?.addEventListener('change', update);
  form.elements.old_id?.addEventListener('change', update);
  update();
})();
