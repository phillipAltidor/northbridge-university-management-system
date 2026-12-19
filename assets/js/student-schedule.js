'use strict';
const scheduleFilter = document.querySelector('.student-schedule-filter');
scheduleFilter?.querySelector('[name=term]')?.addEventListener('change', (event) => {
    const semesterID = scheduleFilter.querySelector('[name=semester_id]');
    if (semesterID) semesterID.disabled = true;
    event.target.form.requestSubmit();
});
scheduleFilter?.querySelector('[name=semester_id]')?.addEventListener('change', (event) => {
    if (event.target.value) event.target.form.requestSubmit();
});
