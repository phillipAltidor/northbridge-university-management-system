/* Keep section details in view as the course and time slot change. */
(() => {
    'use strict';
    const chooser = document.querySelector('[data-create-section-picker]');
    const data = document.getElementById('section-meeting-options');
    const creation = document.querySelector('[data-section-creation]');
    if (!chooser || !data || !creation) return;

    const offerings = JSON.parse(data.textContent);
    const semester = chooser.elements.semester_ID;
    const department = chooser.elements.dept;
    const course = chooser.elements.course_ID;
    const meetings = chooser.elements.template_CRN;
    const courseID = creation.querySelector('#new_course_id');
    const crn = creation.querySelector('#new_crn');
    const sectionNumber = creation.querySelector('#new_section');
    const faculty = creation.elements.faculty_ID;
    const facultyType = creation.querySelector('[data-faculty-type-filter]');
    const room = creation.elements.room_ID;
    const save = creation.querySelector('[data-create-section-submit]');
    const loadStatus = document.querySelector('[data-section-loading]');
    const loadError = document.querySelector('[data-section-load-error]');
    const schedule = document.querySelector('[data-section-meetings]');
    const guidance = document.querySelector('[data-section-guidance]');
    const appointment = document.querySelector('[data-section-appointment]');
    const defaultsError = creation.querySelector('[data-section-defaults-error]');
    const authorizationFields = [...creation.querySelectorAll('input[type="hidden"]')];

    const selection = () => [semester.value, course.value, meetings.value].join('|');
    let loadedSelection = selection();
    let loadedCourse = course.value;
    let slotCourse = [semester.value, course.value].join('|');
    let request;
    let pendingInstructor = '';
    let facultyOptions = [...faculty.options].slice(1);
    let facultyPrompt = faculty.options[0].textContent;
    let restricted = creation.dataset.restricted === '1';

    const notifyChange = select => select.dispatchEvent(new Event('change'));
    const showMessage = (element, message) => {
        element.textContent = message;
        element.hidden = !message;
    };
    const prompt = label => {
        const option = new Option(label, '', true, true);
        option.disabled = true;
        return option;
    };
    const writeAuthorization = authorization => {
        for (const input of authorizationFields) input.value = authorization?.[input.name] ?? '';
    };
    const updateSave = () => {
        save.disabled = !creation.elements.nonce.value || !faculty.value || !room.value || !defaultsError.hidden;
    };
    const filterFaculty = (previous = faculty.value) => {
        const matches = facultyOptions.filter(option => !facultyType.value || option.dataset.facultyType === facultyType.value);
        const label = !matches.length && facultyOptions.length ? 'No faculty match this type' : facultyPrompt;
        faculty.replaceChildren(new Option(label, ''), ...matches);
        faculty.value = matches.some(option => option.value === previous) ? previous : '';
        faculty.disabled = restricted || !matches.length;
        notifyChange(faculty);
    };
    const showDetails = (details, previousFaculty) => {
        crn.value = details.crn;
        sectionNumber.value = details.sectionNumber;
        schedule.replaceChildren(...details.meetings.map(meeting => {
            const item = document.createElement('li');
            item.textContent = meeting;
            return item;
        }));
        schedule.hidden = !details.meetings.length;
        showMessage(guidance, details.message);
        showMessage(defaultsError, details.error);
        appointment.hidden = !details.appointmentRequired;

        restricted = Boolean(details.restricted);
        facultyOptions = details.faculty.map(member => {
            const option = new Option(member.label, member.id);
            option.dataset.facultyType = member.type;
            return option;
        });
        facultyPrompt = details.facultyPrompt;
        facultyType.disabled = restricted || !facultyOptions.length;
        filterFaculty(previousFaculty);
        room.replaceChildren(new Option(details.roomPrompt, ''), ...details.rooms.map(
            entry => new Option(entry.roomLabel, entry.room_ID)
        ));
        room.disabled = restricted || !details.rooms.length;
        writeAuthorization(details.authorization);
        updateSave();
    };
    const loadDetails = async () => {
        const selected = selection();
        if (selected === loadedSelection) return;
        loadedSelection = selected;
        request?.abort();

        const sameCourse = loadedCourse === course.value;
        pendingInstructor = sameCourse ? faculty.value || pendingInstructor : '';
        const previousType = sameCourse ? facultyType.value : '';
        loadedCourse = course.value;
        courseID.value = loadedCourse;
        writeAuthorization(null);
        showMessage(loadStatus, loadedCourse ? 'Loading section details…' : '');
        loadError.hidden = true;
        showDetails({
            crn: '', sectionNumber: '', meetings: [], faculty: [], rooms: [], message: '', error: '',
            facultyPrompt: loadedCourse ? 'Loading instructors…' : 'Select Course first',
            roomPrompt: meetings.value ? 'Checking room availability…' : 'Select Time Slot first'
        }, '');
        if (!loadedCourse) {
            facultyType.value = '';
            return;
        }
        facultyType.value = previousType;
        const controller = new AbortController();
        request = controller;
        const url = new URL(chooser.action, window.location.href);
        url.search = new URLSearchParams(new FormData(chooser));
        url.searchParams.set('section_details', '1');
        try {
            const response = await fetch(url, {signal: controller.signal, headers: {Accept: 'application/json'}});
            if (!response.ok && response.status !== 422) throw new Error('Section details unavailable');
            const details = await response.json();
            if (controller.signal.aborted) return;
            showDetails(details, pendingInstructor);
            pendingInstructor = '';
        } catch (error) {
            if (controller.signal.aborted) return;
            showMessage(defaultsError, '');
            faculty.options[0].textContent = 'Instructors unavailable';
            room.options[0].textContent = meetings.value ? 'Room availability unavailable' : 'Select Time Slot first';
            loadError.hidden = false;
        } finally {
            if (!controller.signal.aborted) showMessage(loadStatus, '');
        }
    };
    const showMeetings = () => {
        const selectedCourse = [semester.value, course.value].join('|');
        const last = selectedCourse === slotCourse ? meetings.value : '';
        slotCourse = selectedCourse;
        const patterns = offerings[semester.value]?.[course.value]?.patterns || [];
        meetings.replaceChildren(
            prompt(course.value && !patterns.length ? 'No verified time slots' : 'Select Time Slot'),
            ...patterns.map(pattern => new Option(pattern.label, pattern.value))
        );
        if (patterns.some(pattern => pattern.value === last)) meetings.value = last;
        meetings.disabled = patterns.length === 0;
        notifyChange(meetings);
    };
    const showCourses = () => {
        const last = course.value;
        const choices = Object.entries(offerings[semester.value] || {}).filter(([, item]) =>
            !department.value || item.department === department.value
        );
        course.replaceChildren(
            prompt(choices.length ? 'Select Course' : 'No courses in this department'),
            ...choices.map(([id, item]) => new Option(item.label, id))
        );
        if (choices.some(([id]) => id === last)) course.value = last;
        course.disabled = choices.length === 0;
        notifyChange(course);
    };

    course.addEventListener('change', showMeetings);
    meetings.addEventListener('change', loadDetails);
    semester.addEventListener('change', showCourses);
    department.addEventListener('change', showCourses);
    chooser.addEventListener('submit', event => event.preventDefault());
    loadError.querySelector('[data-section-retry]').addEventListener('click', () => {
        loadedSelection = '';
        loadDetails();
    });
    facultyType.addEventListener('change', () => filterFaculty());
    faculty.addEventListener('change', updateSave);
    room.addEventListener('change', updateSave);
    creation.addEventListener('submit', event => {
        if (save.disabled || selection() !== loadedSelection
            || !window.confirm('Create this course section with the selected instructor, time slot and room?')) {
            event.preventDefault();
        }
    });
    showCourses();
    updateSave();
})();
