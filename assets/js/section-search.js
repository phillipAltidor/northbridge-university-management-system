/* Presentation-only search over existing exact section and Faculty select options. */
(() => {
    'use strict';
    const forms = document.querySelectorAll('[data-section-selection]');
    if (!forms.length) return;
    let closeCurrent = () => {};
    const normalize = value => value.toLocaleLowerCase().replace(/\s+/gu, '');
    const searchControls = form => {
        if (form.hasAttribute('data-create-section-picker')) return 'select[name="course_ID"], select[name="template_CRN"]';
        if (form.hasAttribute('data-faculty-selection')) return 'select[name="faculty_ID"]';
        if (form.hasAttribute('data-course-selection')) return 'select[name="crn"]';
        return 'select';
    };
    const placeholders = {
        faculty_ID: 'Search faculty by name or ID',
        crn: 'Search course code, title or CRN',
        course_ID: 'Search course code or title',
        offering: 'Search course code or title',
    };
    const terms = value => value.toLocaleLowerCase().match(/[\p{L}\p{N}]+/gu) || [];
    forms.forEach(form => form.querySelectorAll(searchControls(form)).forEach(original => {
        const group = original.closest('.portal-field');
        if (!group) return; // Keep native controls if shared layout enhancement is unavailable.
        const label = group.querySelector('label'), name = label?.textContent.trim() || 'Options';
        group.classList.add('section-search-picker');
        const trigger = document.createElement('button'); trigger.type = 'button'; trigger.className = 'section-search-trigger'; trigger.id = original.id + '-picker';
        const title = document.createElement('span'), arrow = document.createElement('span'); arrow.textContent = '⌄'; arrow.setAttribute('aria-hidden','true'); trigger.append(title, arrow);
        const panel = document.createElement('div'); panel.className = 'section-search-panel'; panel.id = original.id + '-panel'; panel.hidden = true; panel.setAttribute('role','dialog'); panel.setAttribute('aria-label','Search ' + name);
        const search = document.createElement('input'); search.type = 'search'; search.maxLength = 100; search.autocomplete = 'off'; search.placeholder = placeholders[original.name] || 'Search day, time or date'; search.setAttribute('aria-label',search.placeholder);
        const list = document.createElement('ul'); list.className = 'section-search-results'; list.id = original.id + '-matches'; list.setAttribute('role','listbox'); list.setAttribute('aria-label',name + ' matches');
        const feedback = document.createElement('p'); feedback.className = 'section-search-feedback'; feedback.setAttribute('role','status'); feedback.hidden = true;
        search.setAttribute('role','combobox'); search.setAttribute('aria-autocomplete','list'); search.setAttribute('aria-controls',list.id); search.setAttribute('aria-expanded','false');
        trigger.setAttribute('aria-expanded','false'); trigger.setAttribute('aria-haspopup','dialog'); trigger.setAttribute('aria-controls',panel.id);
        original.hidden = true; original.after(trigger, panel); panel.append(search, list, feedback); if (label) label.htmlFor = trigger.id;
        let matches = [], active = -1;
        const refreshTitle = () => { title.textContent = original.selectedOptions[0]?.textContent || 'Select ' + name; trigger.disabled = original.matches(':disabled'); };
        const close = (restore = false) => { panel.hidden = true; trigger.setAttribute('aria-expanded','false'); search.setAttribute('aria-expanded','false'); search.removeAttribute('aria-activedescendant'); if (restore) trigger.focus(); };
        const choose = index => { const option = matches[index]; if (!option || option.disabled) return; original.value = option.value; original.dispatchEvent(new Event('change',{bubbles:true})); refreshTitle(); close(true); };
        const render = () => {
            const query = normalize(search.value);
            matches = [...original.options].filter(option => !option.disabled && !option.hidden);
            if (form.hasAttribute('data-create-section-picker') || form.hasAttribute('data-section-creation')) {
                const tokens = terms(search.value);
                matches = matches.filter(option => {
                    const label = terms(option.textContent).join('');
                    return tokens.every(token => label.includes(token));
                });
                if (original.name === 'course_ID' && tokens.length) {
                    const code = tokens.join('');
                    const isExact = option => terms(option.value).join('') === code;
                    matches.sort((first, second) => Number(isExact(second)) - Number(isExact(first)));
                }
            } else {
                matches = matches.filter(option => normalize(option.textContent + ' ' + option.value).includes(query));
            }
            active = -1;
            search.removeAttribute('aria-activedescendant');
            list.replaceChildren(...matches.map((option,index) => {
                const item = document.createElement('li'); item.id = list.id + '-' + index; item.textContent = option.textContent; item.setAttribute('role','option'); item.setAttribute('aria-selected',String(option.selected));
                item.addEventListener('pointerdown',event => event.preventDefault()); item.addEventListener('click',() => choose(index)); return item;
            }));
            feedback.textContent = matches.length ? matches.length + (matches.length === 1 ? ' option' : ' options') : 'No matching options.'; feedback.hidden = false;
        };
        const open = () => { if (trigger.disabled) return; closeCurrent(); closeCurrent = () => close(); panel.hidden = false; trigger.setAttribute('aria-expanded','true'); search.setAttribute('aria-expanded','true'); search.value = ''; render(); search.focus(); };
        trigger.addEventListener('click',() => panel.hidden ? open() : close(true));
        trigger.addEventListener('keydown',event => { if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); open(); } });
        search.addEventListener('input',render);
        search.addEventListener('keydown',event => {
            if (event.key === 'Escape') { event.preventDefault(); close(true); }
            else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault(); if (!matches.length) return;
                active = active < 0 ? (event.key === 'ArrowDown' ? 0 : matches.length - 1) : (active + (event.key === 'ArrowDown' ? 1 : -1) + matches.length) % matches.length;
                [...list.children].forEach((item,i) => item.setAttribute('aria-selected',String(i === active))); const item = list.children[active]; search.setAttribute('aria-activedescendant',item.id); item.scrollIntoView({block:'nearest'});
            } else if (event.key === 'Enter') { event.preventDefault(); if (active >= 0) choose(active); else if (matches.length === 1) choose(0); }
        });
        group.addEventListener('focusout',event => { if (!group.contains(event.relatedTarget)) close(); });
        document.addEventListener('pointerdown',event => { if (!group.contains(event.target)) close(); });
        original.addEventListener('change',refreshTitle);
        new MutationObserver(() => { refreshTitle(); if (!panel.hidden) { render(); } }).observe(original,{childList:true,subtree:true,attributes:true,attributeFilter:['disabled']});
        refreshTitle();
    }));
})();
