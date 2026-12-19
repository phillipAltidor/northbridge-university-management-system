/* Profile changes use the existing server-rendered, nonce-bound creation workflow. */
(() => {
  'use strict';
  const dob = document.querySelector('[data-create-dob]');
  if (dob) {
    const error = document.getElementById('dob-error');
    const showError = message => {
      dob.setCustomValidity(message);
      if (message) dob.setAttribute('aria-invalid', 'true');
      else dob.removeAttribute('aria-invalid');
      if (error) { error.textContent = message; error.hidden = !message; }
    };
    const validateBirthDate = () => {
      showError('');
      if (!dob.value) return;
      const entered = dob.value.split('/');
      if (/^\d{2}$/.test(entered[0]) && (Number(entered[0]) < 1 || Number(entered[0]) > 12)) {
        showError('Enter a month from 01 to 12.'); return;
      }
      if (/^\d{2}$/.test(entered[1] || '')) {
        const month = Number(entered[0]), day = Number(entered[1]);
        const maximum = [0, 31, 29, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31][month];
        if (day < 1 || (maximum && day > maximum)) {
          showError('Enter a valid day for the selected month.'); return;
        }
      }
      const parts = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(dob.value);
      if (!parts) { showError('Enter Date of Birth as MM/DD/YYYY.'); return; }
      const month = Number(parts[1]), day = Number(parts[2]), year = Number(parts[3]);
      const date = new Date(0);
      date.setUTCHours(0, 0, 0, 0);
      date.setUTCFullYear(year, month - 1, day);
      if (date.getUTCFullYear() !== year || date.getUTCMonth() !== month - 1 || date.getUTCDate() !== day) {
        showError('Enter a valid Date of Birth as MM/DD/YYYY.'); return;
      }
      const [todayYear, todayMonth, todayDay] = dob.dataset.today.split('-').map(Number);
      const age = todayYear - year - (todayMonth < month || (todayMonth === month && todayDay < day) ? 1 : 0);
      if (age < 16 || age > 100) showError('New account holders must be between 16 and 100 years old.');
    };
    dob.addEventListener('input', validateBirthDate);
    dob.addEventListener('change', validateBirthDate);
    validateBirthDate();
  }
  const form = document.querySelector('[data-create-profile]');
  if (!form) return;
  const role = form.elements.user_type;
  const level = form.elements.student_level;
  const employment = form.elements.employment;
  function refresh(changed) {
    if (changed === role) {
      level.value = 'Undergraduate';
      employment.value = 'Full-Time';
    }
    const student = role.value === 'Student';
    const faculty = role.value === 'Faculty';
    const undergrad = student && level.value === 'Undergraduate';
    form.querySelectorAll('[data-profile-field]').forEach(group => {
      const key = group.dataset.profileField;
      const active = {student, employment: student || faculty, major: undergrad,
        initial: faculty && employment.value === 'Part-Time', graduate: student && !undergrad}[key];
      group.hidden = !active;
      group.querySelectorAll('input, select').forEach(control => {
        control.disabled = !active;
        if (!active || (changed === employment && key === 'graduate') || ((changed === role || changed === level) && ['major', 'graduate', 'initial'].includes(key))) control.value = '';
      });
    });
    // An old POST form must never submit the previous role while the new GET loads.
    document.querySelectorAll('[data-create-user] input, [data-create-user] select, [data-create-user] button').forEach(control => { control.disabled = true; });
  }
  form.addEventListener('change', event => {
    if (![role, level, employment, form.elements.major_id].includes(event.target)) return;
    refresh(event.target);
    form.requestSubmit();
  });
  form.addEventListener('submit', () => refresh(null));
})();
