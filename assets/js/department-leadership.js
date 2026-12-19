/* Searchable dropdown presentation; original named controls retain their exact storage contracts. */
(() => {
    'use strict';
    const chair = document.getElementById('chair_ID');
    const manager = document.querySelector('[data-manager-search]');
    const oldChairSearch = document.querySelector('[data-chair-search]');
    oldChairSearch?.remove();
    document.getElementById('department-manager-results')?.remove();
    document.querySelector('[data-manager-feedback]')?.remove();
    let closeCurrent = () => {};
    function picker(original, kind) {
        if (!original) return;
        const group = original.closest('.form-group');
        if (!group) return;
        group.classList.add('department-leadership-picker');
        const isSelect = original.tagName === 'SELECT';
        const emptyLabel = isSelect ? original.options[0].textContent : 'Not assigned';
        const wasRequired = original.required;
        const choices = isSelect ? [...original.options].filter(o => o.value).map(o => ({value:o.value,name:o.textContent})) : [];
        const trigger = document.createElement('button'); trigger.type = 'button'; trigger.id = original.id + '-picker'; trigger.className = 'department-leadership-trigger';
        const title = document.createElement('span'), arrow = document.createElement('span'); arrow.textContent = '⌄'; arrow.setAttribute('aria-hidden','true'); trigger.append(title,arrow);
        const label = group.querySelector('label'); if (label) label.htmlFor = trigger.id;
        const panel = document.createElement('div'); panel.className = 'department-leadership-panel'; panel.id = original.id + '-panel'; panel.hidden = true;
        const search = document.createElement('input'); search.type = 'search'; search.maxLength = 100; search.autocomplete = 'off'; search.placeholder = isSelect ? 'Search Faculty by name or ID' : 'Search users by name or ID'; search.setAttribute('aria-label',search.placeholder);
        const list = document.createElement('ul'); list.className = 'department-person-results'; list.id = original.id + '-matches'; list.setAttribute('role','listbox'); list.setAttribute('aria-label','Matching ' + (isSelect ? 'Faculty' : 'users'));
        const feedback = document.createElement('small'); feedback.className = 'department-search-feedback'; feedback.setAttribute('aria-live','polite'); feedback.hidden = true;
        search.setAttribute('role','combobox'); search.setAttribute('aria-autocomplete','list'); search.setAttribute('aria-controls',list.id); search.setAttribute('aria-expanded','false');
        trigger.setAttribute('aria-expanded','false'); trigger.setAttribute('aria-controls',panel.id); trigger.setAttribute('aria-haspopup','dialog'); panel.setAttribute('role','dialog'); panel.setAttribute('aria-label','Search department ' + kind);
        original.hidden = true; if (wasRequired) original.required = false; original.after(trigger,panel); panel.append(search,list,feedback);
        let active = -1, rows = [], controller, timer, revision = 0;
        const refreshTitle = () => { title.textContent = isSelect ? (original.selectedOptions[0]?.textContent || emptyLabel) : (original.value || 'Not assigned'); };
        const message = text => { feedback.textContent = text; feedback.hidden = !text; };
        const close = (restore = false) => { panel.hidden = true; trigger.setAttribute('aria-expanded','false'); search.setAttribute('aria-expanded','false'); search.removeAttribute('aria-activedescendant'); clearTimeout(timer); controller?.abort(); revision++; if (restore) trigger.focus(); };
        const choose = index => {
            if (!rows[index]) return;
            original.value = rows[index].value; original.dispatchEvent(new Event('change',{bubbles:true})); refreshTitle(); close(true);
        };
        const render = matches => {
            rows = [{value:'',name:emptyLabel},...matches]; active = -1; search.removeAttribute('aria-activedescendant');
            list.replaceChildren(...rows.map((person,index) => {
                const item = document.createElement('li'); item.id = list.id + '-' + index; item.setAttribute('role','option'); item.setAttribute('aria-selected','false');
                const name = document.createElement('span'); name.textContent = person.name; item.append(name);
                if (person.detail) { const detail = document.createElement('small'); detail.textContent = person.detail; item.append(detail); }
                item.addEventListener('pointerdown',event => event.preventDefault()); item.addEventListener('click',() => choose(index)); return item;
            }));
        };
        const load = () => {
            clearTimeout(timer); controller?.abort(); const mine = ++revision; const query = search.value.trim(); message('');
            if (isSelect) { render(choices.filter(person => person.name.toLocaleLowerCase().includes(query.toLocaleLowerCase()))); if (rows.length === 1 && query) message('No matching Faculty.'); return; }
            render([]);
            message('Loading users…');
            timer = setTimeout(async () => {
                controller = new AbortController();
                try {
                    const url = new URL(original.dataset.searchUrl,window.location.href); url.searchParams.set('q',query);
                    const response = await fetch(url,{credentials:'same-origin',signal:controller.signal,headers:{Accept:'application/json'}});
                    if (!response.ok) throw new Error('Search unavailable');
                    const data = await response.json(); if (mine !== revision || panel.hidden) return;
                    const people = Array.isArray(data.users) ? data.users : [];
                    const matches = people.map(person => ({value:person.name,name:person.name,detail:person.id === null ? person.source : 'ID ' + person.id + ' · ' + person.role}));
                    // The existing schema also permits a supplied manager name without a User link.
                    if (/\p{L}/u.test(query) && !people.some(person => person.name === query)) matches.push({value:query,name:'Use entered name: ' + query});
                    render(matches); message(''); if (data.more) message('More matches available. Refine your search.'); else if (!people.length) message('No matching users.');
                } catch (error) { if (error.name !== 'AbortError' && mine === revision) { render(/\p{L}/u.test(query) ? [{value:query,name:'Use entered name: ' + query}] : []); message('User search is unavailable.'); } }
            },query === '' ? 0 : 180);
        };
        const open = () => { closeCurrent(); closeCurrent = () => close(); panel.hidden = false; trigger.setAttribute('aria-expanded','true'); search.setAttribute('aria-expanded','true'); search.value = ''; load(); search.focus(); };
        trigger.addEventListener('click',() => panel.hidden ? open() : close(true));
        trigger.addEventListener('keydown',event => { if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); open(); } });
        search.addEventListener('input',load);
        search.addEventListener('keydown',event => {
            if (event.key === 'Escape') { event.preventDefault(); close(true); }
            else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault(); if (!rows.length) return;
                active = active < 0 ? (event.key === 'ArrowDown' ? 0 : rows.length - 1) : (active + (event.key === 'ArrowDown' ? 1 : -1) + rows.length) % rows.length;
                [...list.children].forEach((item,i) => item.setAttribute('aria-selected',String(i === active)));
                const item = list.children[active]; search.setAttribute('aria-activedescendant',item.id); item.scrollIntoView({block:'nearest'});
            } else if (event.key === 'Enter') { event.preventDefault(); if (active >= 0) choose(active); }
        });
        group.addEventListener('focusout',event => { if (!group.contains(event.relatedTarget)) close(); });
        document.addEventListener('pointerdown',event => { if (!group.contains(event.target)) close(); });
        if (wasRequired) original.form?.addEventListener('submit',event => { if (!original.value) { event.preventDefault(); open(); message('Select a faculty member.'); } });
        original.addEventListener('change',refreshTitle); refreshTitle();
    }
    picker(chair,'chair'); picker(manager,'manager'); picker(document.querySelector('[data-faculty-picker]'),'faculty');
})();
