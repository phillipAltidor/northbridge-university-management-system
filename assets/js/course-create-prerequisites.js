/* Ordinary new-course form only; existing versioned prerequisite graphs are unchanged. */
(() => {
    'use strict';
    const root = document.querySelector('[data-simple-prerequisites]');
    if (!root) return;
    const form = root.closest('form'), degree = form.querySelector('#degree');
    const credits = form.querySelector('#course_credits');
    const department = form.querySelector('#course_department');
    const courseCode = form.querySelector('#course_code');
    const courseLevel = form.querySelector('#course_level');
    const options = JSON.parse(document.getElementById('course-prerequisite-options').textContent);
    const initial = JSON.parse(form.querySelector('#payload').value).rule;
    const passing = ['A','A-','B+','B','B-','C+','C','C-','D+','D','D-'];
    let rows = initial.type === 'and' ? initial.rules : initial.type === 'course' ? [initial] : [];
    rows = rows.map(rule => ({...rule}));
    const departmentFilters = new WeakMap();
    const searchQueries = new WeakMap();
    const searchWords = value => value.toLowerCase().normalize('NFD').replace(/\p{M}/gu,'').match(/[\p{L}\p{N}]+/gu) ?? [];
    let mode = initial.type === 'no-course-prerequisites' ? 'none' : rows.length ? 'courses' : '';
    const field = (label, control) => {
        const wrap = document.createElement('p'), text = document.createElement('label');
        text.htmlFor = control.id; text.textContent = label; wrap.className = 'course-field'; wrap.append(text,control); return wrap;
    };
    const option = (value, label) => { const item = document.createElement('option'); item.value = value; item.textContent = label; return item; };
    const sync = () => {
        const rule = mode === 'none' ? {type:'no-course-prerequisites',sourceExplicitlyStatesNone:true}
            : mode === 'courses' && rows.length ? rows.length === 1 ? {...rows[0]} : {type:'and',rules:rows.map(row => ({...row}))}
            : {type:'review-required'};
        root.dispatchEvent(new CustomEvent('course-prerequisites-change',{detail:rule}));
    };
    const currentOptions = () => options.filter(item => item.course_Type === (degree.value === 'Undergraduate' ? 'Undergraduate' : 'Graduate'));
    const render = () => {
        root.replaceChildren();
        const policy = document.createElement('select'); policy.id = 'create-prerequisite-mode'; policy.required = true;
        policy.append(option('','Select prerequisite requirements'),option('none','No prerequisites'),option('courses','Completed courses with minimum grades'));
        policy.value = mode; root.append(field('Prerequisite Requirements',policy));
        policy.addEventListener('change',() => { mode = policy.value; rows = mode === 'courses' ? [{type:'course',courseCode:'',catalogVersion:'',minimumGrade:''}] : []; render(); sync(); });
        if (mode !== 'courses') return;
        const available = currentOptions();
        const versionsByCode = new Map();
        const searchableText = new Map();
        for (const item of available) {
            versionsByCode.set(item.code,(versionsByCode.get(item.code) ?? 0) + 1);
            searchableText.set(item,searchWords(item.code + ' ' + item.course_Name).join(' '));
        }
        const departments = [...new Map(available.map(item => [String(item.dept_ID),item.dept_Name]))]
            .sort((a,b) => a[1].localeCompare(b[1]));
        const container = document.createElement('div'); container.className = 'course-prerequisite-rows'; root.append(container);
        rows.forEach((row,index) => {
            const wrap = document.createElement('div'); wrap.className = 'course-prerequisite-row';
            const filter = document.createElement('select'); filter.id = 'create-prerequisite-department-' + index;
            filter.append(option('','All Departments'), ...departments.map(([id,name]) => option(id,name)));
            const isSelected = item => row.courseCode === item.code && row.catalogVersion === item.catalog;
            const selected = available.find(isSelected);
            const preferred = selected ? String(selected.dept_ID) : department.value;
            filter.value = departmentFilters.get(row) ?? (departments.some(([id]) => id === preferred) ? preferred : '');
            const search = document.createElement('input'); search.type = 'search'; search.id = 'create-prerequisite-search-' + index;
            search.value = searchQueries.get(row) ?? '';
            const matchStatus = document.createElement('small');
            matchStatus.id = 'create-prerequisite-matches-' + index;
            matchStatus.setAttribute('role','status');
            const course = document.createElement('select'); course.id = 'create-prerequisite-course-' + index; course.required = true;
            course.setAttribute('aria-describedby',matchStatus.id);
            const inDepartment = item => !filter.value || String(item.dept_ID) === filter.value;
            const renderCourses = () => {
                const words = searchWords(search.value);
                const compactQuery = words.join('');
                const departmentCourses = available.filter(inDepartment);
                const matches = departmentCourses.filter(item => item.code.toLowerCase().includes(compactQuery)
                    || words.every(word => searchableText.get(item).includes(word)));
                const kept = departmentCourses.find(isSelected);
                const choices = kept && !matches.includes(kept) ? [kept,...matches] : matches;
                const placeholder = choices.length ? 'Select completed course'
                    : departmentCourses.length ? 'No matching courses' : 'No reviewed courses available';
                course.replaceChildren(option('',placeholder), ...choices.map(item => {
                    const edition = versionsByCode.get(item.code) > 1 ? ' · Catalog ' + item.catalog : '';
                    const choice = option(item.course_ID,item.code + ' · ' + item.course_Name + edition);
                    choice.selected = isSelected(item);
                    return choice;
                }));
                const status = !words.length ? ''
                    : !matches.length ? 'No matching courses' : matches.length === 1 ? '1 matching course' : matches.length + ' matching courses';
                if (matchStatus.textContent !== status) matchStatus.textContent = status;
            };
            renderCourses();
            search.addEventListener('input',() => {
                searchQueries.set(row,search.value);
                renderCourses();
            });
            search.addEventListener('keydown',event => {
                if (event.key !== 'Enter' || event.isComposing) return;
                event.preventDefault();
                course.focus();
            });
            filter.addEventListener('change',() => {
                departmentFilters.set(row,filter.value);
                if (!available.some(item => isSelected(item) && inDepartment(item))) course.value = '';
                course.dispatchEvent(new Event('change'));
            });
            course.addEventListener('change',() => {
                const item = available.find(item => String(item.course_ID) === course.value);
                row.courseCode = item?.code || '';
                row.catalogVersion = item?.catalog || '';
                renderCourses();
                sync();
            });
            const grade = document.createElement('select'); grade.id = 'create-prerequisite-grade-' + index; grade.required = true;
            grade.append(option('','Select minimum grade'));
            passing.filter(value => degree.value === 'Undergraduate' || ['A','A-','B+','B','B-','C+','C'].includes(value)).forEach(value => grade.append(option(value,value)));
            grade.value = row.minimumGrade || '';
            grade.addEventListener('change',() => { row.minimumGrade = grade.value; sync(); });
            const checkDuplicate = () => {
                const duplicates = rows.some((other,j) => j !== index && row.courseCode && row.courseCode === other.courseCode && row.catalogVersion === other.catalogVersion);
                course.setCustomValidity(duplicates ? 'Choose a different prerequisite course.' : '');
            };
            course.addEventListener('change',() => container.querySelectorAll('select[id^="create-prerequisite-course-"]').forEach(select => select.dispatchEvent(new Event('prerequisite-check'))));
            course.addEventListener('prerequisite-check',checkDuplicate); checkDuplicate();
            const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'course-prerequisite-remove'; remove.textContent = 'Remove'; remove.setAttribute('aria-label','Remove prerequisite ' + (index + 1));
            remove.addEventListener('click',() => { rows.splice(index,1); if (!rows.length) mode = ''; render(); sync(); document.getElementById('create-prerequisite-mode').focus(); });
            const filters = document.createElement('div'); filters.className = 'course-prerequisite-filters';
            const searchField = field('Search by Course Code or Title',search);
            searchField.append(matchStatus);
            filters.append(field('Prerequisite Department',filter),searchField);
            wrap.append(filters,field('Prerequisite Course ' + (index + 1),course),field('Minimum Grade',grade),remove); container.append(wrap);
        });
        const add = document.createElement('button'); add.type = 'button'; add.textContent = 'Add Prerequisite'; add.disabled = rows.length >= 3; add.className = 'course-prerequisite-add';
        add.addEventListener('click',() => { if (rows.length >= 3) return; rows.push({type:'course',courseCode:'',catalogVersion:'',minimumGrade:''}); render(); sync(); document.getElementById('create-prerequisite-department-' + (rows.length - 1)).focus(); });
        root.append(add);
    };
    const filterCredits = () => {
        const level = degree.value === 'Undergraduate' ? 'Undergraduate' : 'Graduate';
        const value = credits.value;
        credits.replaceChildren(...creditOptions.filter(item => !item.dataset.level || item.dataset.level === level).map(item => item.cloneNode(true)));
        const matching = [...credits.options].find(item => item.value === value);
        credits.selectedIndex = matching ? matching.index : 0;
        credits.dispatchEvent(new Event('input',{bubbles:true}));
    };
    const creditOptions = [...credits.options].map(item => item.cloneNode(true));
    const levelOptions = [...courseLevel.options].map(item => item.cloneNode(true));
    const filterCourseLevels = () => {
        const career = degree.value === 'Undergraduate' ? 'Undergraduate' : 'Graduate';
        const previous = courseLevel.value;
        courseLevel.replaceChildren(...levelOptions
            .filter(item => !item.dataset.career || item.dataset.career === career)
            .map(item => item.cloneNode(true)));
        courseLevel.value = [...courseLevel.options].some(item => item.value === previous) ? previous : '';
    };
    const updateCode = () => {
        const codes = JSON.parse(department.selectedOptions[0]?.dataset.courseCodes || '{}');
        const code = codes[courseLevel.value] || '';
        const exhausted = department.value && courseLevel.value && !code;
        courseCode.value = code;
        courseCode.placeholder = exhausted ? 'No codes available at this level' : 'Select a department and course level';
        courseLevel.setCustomValidity(exhausted ? 'No course codes are available at this level for this department.' : '');
        courseCode.dispatchEvent(new Event('input',{bubbles:true}));
    };
    department.addEventListener('change',updateCode);
    courseLevel.addEventListener('change',updateCode);
    degree.addEventListener('change',() => {
        mode = ''; rows = [];
        filterCredits(); filterCourseLevels(); updateCode(); render(); sync();
    });
    filterCourseLevels(); updateCode(); filterCredits(); render(); sync();
    form.querySelectorAll('[data-course-action]').forEach(button => { button.disabled = false; });
})();
