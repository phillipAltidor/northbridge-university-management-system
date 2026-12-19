/* Normal program requirement controls; academic authority stays on the server. */
(() => {
    'use strict';
    const form = document.querySelector('[data-program-create]');
    if (!form) return;
    const groups = form.querySelector('[data-program-groups]');
    if (!groups) return;
    let groupIndex = groups.children.length;
    let courseIndex = [...form.querySelectorAll('[data-program-course]')].length;
    const enhanced = new WeakSet();
    const departmentPickers = new Set();
    let closeCurrent = () => {};
    const normalize = text => text.toLocaleLowerCase().replace(/\s+/gu, '');
    const enhanceCourse = row => {
        const original = row.querySelector('select');
        if (!original || enhanced.has(original)) return;
        enhanced.add(original);
        const label = original.closest('label');
        const picker = document.createElement('div'); picker.className = 'program-course-picker';
        label.after(picker); picker.append(original); label.htmlFor = original.id + '-picker';
        const trigger = document.createElement('button'); trigger.type = 'button'; trigger.id = original.id + '-picker'; trigger.className = 'program-course-trigger';
        const title = document.createElement('span'), arrow = document.createElement('span'); arrow.textContent = '⌄'; arrow.setAttribute('aria-hidden','true'); trigger.append(title,arrow);
        const panel = document.createElement('div'); panel.id = original.id + '-panel'; panel.className = 'program-course-panel'; panel.hidden = true; panel.setAttribute('role','dialog'); panel.setAttribute('aria-label','Search courses');
        const filters = document.createElement('div'); filters.className = 'program-course-filters';
        const search = document.createElement('input'); search.type = 'search'; search.maxLength = 100; search.autocomplete = 'off'; search.placeholder = 'Search course code, title or ID'; search.setAttribute('aria-label',search.placeholder);
        const department = document.createElement('select'); department.setAttribute('aria-label','Course department'); department.append(document.getElementById('program-course-departments').content.cloneNode(true));
        department.value = form.querySelector('#program-department')?.value || form.dataset.programDepartment || '';
        const results = document.createElement('ul'); results.id = original.id + '-results'; results.className = 'program-course-results'; results.setAttribute('role','listbox'); results.setAttribute('aria-label','Matching courses');
        const feedback = document.createElement('p'); feedback.className = 'program-course-feedback'; feedback.setAttribute('role','status'); feedback.hidden = true;
        trigger.setAttribute('aria-haspopup','dialog'); trigger.setAttribute('aria-expanded','false'); trigger.setAttribute('aria-controls',panel.id);
        search.setAttribute('role','combobox'); search.setAttribute('aria-autocomplete','list'); search.setAttribute('aria-controls',results.id); search.setAttribute('aria-expanded','false');
        original.hidden = true; picker.append(trigger,panel); panel.append(filters,results,feedback); filters.append(search,department);
        let matches = [], active = -1;
        const refreshTitle = () => { title.textContent = original.selectedOptions[0]?.textContent || 'Select Course'; trigger.setAttribute('aria-label','Course: ' + title.textContent); trigger.disabled = original.matches(':disabled'); if (original.value) trigger.removeAttribute('aria-invalid'); };
        const close = (restore = false) => { panel.hidden = true; trigger.setAttribute('aria-expanded','false'); search.setAttribute('aria-expanded','false'); search.removeAttribute('aria-activedescendant'); if (restore) trigger.focus(); };
        const render = () => {
            const query = normalize(search.value); active = -1; search.removeAttribute('aria-activedescendant');
            matches = [...original.options].filter(option => option.value && !option.disabled && (!department.value || option.dataset.department === department.value) && normalize(option.textContent + ' ' + option.value).includes(query));
            results.replaceChildren(...matches.map((option,index) => { const item = document.createElement('li'); item.id = results.id + '-' + index; item.setAttribute('role','option'); item.setAttribute('aria-selected',String(option.value === original.value)); item.textContent = option.textContent; item.addEventListener('click',() => choose(index)); return item; }));
            feedback.textContent = matches.length ? `${matches.length} ${matches.length === 1 ? 'course' : 'courses'}` : 'No courses match this search and department.'; feedback.hidden = false;
        };
        const choose = index => { if (!matches[index]) return; original.value = matches[index].value; original.dispatchEvent(new Event('change',{bubbles:true})); refreshTitle(); close(true); };
        const open = () => { closeCurrent(); closeCurrent = () => close(); panel.hidden = false; trigger.setAttribute('aria-expanded','true'); search.setAttribute('aria-expanded','true'); search.value = ''; render(); search.focus(); };
        trigger.addEventListener('click',() => panel.hidden ? open() : close(true));
        trigger.addEventListener('keydown',event => { if (['ArrowDown','ArrowUp'].includes(event.key)) { event.preventDefault(); open(); } });
        search.addEventListener('input',render); department.addEventListener('change',render);
        search.addEventListener('keydown',event => {
            if (event.key === 'Escape') { event.preventDefault(); close(true); }
            else if (['ArrowDown','ArrowUp'].includes(event.key)) { event.preventDefault(); if (!matches.length) return; active = active < 0 ? (event.key === 'ArrowDown' ? 0 : matches.length - 1) : (active + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length; [...results.children].forEach((item,index) => item.setAttribute('aria-selected',String(index === active))); const item = results.children[active]; search.setAttribute('aria-activedescendant',item.id); item.scrollIntoView({block:'nearest'}); }
            else if (event.key === 'Enter') { event.preventDefault(); if (active >= 0) choose(active); else if (matches.length === 1) choose(0); }
        });
        panel.addEventListener('keydown',event => { if (event.key === 'Escape') { event.preventDefault(); close(true); } });
        picker.addEventListener('focusout',event => { if (!picker.contains(event.relatedTarget)) close(); });
        document.addEventListener('pointerdown',event => { if (!picker.contains(event.target)) close(); });
        original.addEventListener('change',refreshTitle);
        original.addEventListener('invalid',event => { event.preventDefault(); trigger.setAttribute('aria-invalid','true'); open(); });
        departmentPickers.add({row,department,close}); refreshTitle();
    };
    const update = () => {
        const allGroups = [...groups.querySelectorAll('[data-program-group]')];
        form.querySelector('[data-add-group]').disabled = allGroups.length >= 50;
        allGroups.forEach(group => {
            const count = group.querySelector('[data-course-count]');
            const required = group.querySelector('[data-requirement-type]').value !== 'all-courses';
            count.hidden = !required;
            count.querySelector('input').required = required;
            count.querySelector('input').disabled = !required;
            const rows = group.querySelectorAll('[data-program-course]');
            group.querySelector('[data-add-course]').disabled = rows.length >= 100;
            rows.forEach(row => { row.querySelector('[data-remove-course]').disabled = rows.length === 1; enhanceCourse(row); });
            group.querySelector('[data-remove-group]').disabled = allGroups.length === 1;
        });
    };
    const clone = (id, index) => {
        const holder = document.createElement('template');
        holder.innerHTML = document.getElementById(id).innerHTML.replaceAll('__GROUP__', String(index)).replaceAll('__COURSE__', String(courseIndex++));
        return holder.content;
    };
    form.addEventListener('click', event => {
        const button = event.target.closest('button[type="button"]');
        if (!button || button.disabled || button.matches(':disabled')) return;
        const group = button.closest('[data-program-group]');
        if (button.hasAttribute('data-add-group') && groups.children.length < 50) groups.append(clone('program-group-template', groupIndex++));
        else if (button.hasAttribute('data-add-course') && group.querySelectorAll('[data-program-course]').length < 100) group.querySelector('[data-program-courses]').append(clone('program-course-template', group.dataset.groupIndex));
        else if (button.hasAttribute('data-remove-course') && group.querySelectorAll('[data-program-course]').length > 1) button.closest('[data-program-course]').remove();
        else if (button.hasAttribute('data-remove-group') && groups.children.length > 1) group.remove();
        update();
    });
    form.querySelector('#program-department')?.addEventListener('change', event => { for (const picker of departmentPickers) { if (!picker.row.isConnected) { departmentPickers.delete(picker); continue; } picker.department.value = event.target.value; picker.close(); } });
    form.addEventListener('change', update);
    update();
})();
