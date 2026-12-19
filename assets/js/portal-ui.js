/* Presentation enhancements only: no network, eligibility, form values or submission changes. */
(() => {
  const main = document.getElementById('portal-main');
  if (!main) return;
  const sidebar = document.getElementById('portal-navigation');
  const toggle = document.querySelector('.portal-nav-toggle');
  const mobile = window.matchMedia('(max-width: 900px)');
  let expanded = false;
  const updateNavigation = () => {
    if (!sidebar || !toggle) return;
    toggle.hidden = !mobile.matches;
    sidebar.hidden = mobile.matches && !expanded;
    toggle.setAttribute('aria-expanded', String(!mobile.matches || expanded));
    if (sidebar.hidden && sidebar.contains(document.activeElement)) toggle.focus();
  };
  toggle?.addEventListener('click', () => { expanded = !expanded; updateNavigation(); });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && mobile.matches && expanded && !document.querySelector('dialog[open]')) {
      expanded = false; updateNavigation(); toggle.focus();
    }
  });
  mobile.addEventListener('change', updateNavigation);
  updateNavigation();

  // Group existing explicit labels with their controls; preserve names, values and form ownership.
  main.querySelectorAll('form, form fieldset').forEach(form => {
    if (form.closest('table') || form.closest('dialog')) return;
    const isFieldset = form.tagName === 'FIELDSET';
    // Course rules already have a dedicated dynamic layout. Retain their exact DOM.
    if (isFieldset && form.closest('.course-management-page,#rule-editor')) return;
    const get = !isFieldset && (form.getAttribute('method') || 'get').toLowerCase() === 'get';
    let grouped = false;
    [...form.children].filter(child => child.tagName === 'LABEL' && child.htmlFor).forEach(label => {
      const control = document.getElementById(label.htmlFor);
      if (!control || control.parentElement !== form || control.type === 'hidden' || label.nextElementSibling !== control) return;
      const field = document.createElement('div'); field.className = 'portal-field';
      if (['checkbox', 'radio'].includes(control.type)) field.classList.add('portal-choice');
      label.before(field); field.append(label, control); grouped = true;
    });
    const implicit = [...form.children].some(child => child.tagName === 'LABEL' && child.querySelector('input,select,textarea'));
    if (get) form.classList.add('portal-filters');
    else if (grouped || implicit) form.classList.add('portal-edit-form');
  });
  const regions = [];
  main.querySelectorAll('table').forEach((table, index) => {
    if (table.parentElement.closest('table')) return;
    let region = table.closest('.table-scroll,.table-wrap,.program-table-scroll,.registration-table-scroll,.records-table-scroll,.portal-table-scroll');
    if (!region || !main.contains(region)) {
      region = document.createElement('div'); table.before(region); region.append(table);
    }
    region.classList.add('portal-table-scroll');
    const label = table.caption?.textContent.trim() || table.getAttribute('aria-label') || `${main.querySelector('h1')?.textContent.trim() || 'Results'} table ${index + 1}`;
    region.setAttribute('role', 'region'); region.setAttribute('aria-label', label);
    regions.push(region);
    const header = table.tHead?.rows[0] || table.rows[0];
    if (!header || (!table.tHead && ![...header.cells].every(cell => cell.tagName === 'TH'))) return;
    [...header.cells].forEach((cell, column) => {
      if (cell.tagName === 'TH' && !cell.hasAttribute('scope')) cell.scope = cell.colSpan > 1 ? 'colgroup' : 'col';
      const text = cell.textContent.trim().toLowerCase();
      const alignment = /^(credits|earned credits|attempted credits|total seats|available seats|capacity|registered|students)$/.test(text) ? 'portal-number'
        : /^(section|available\s*\/\s*total seats)$/.test(text) ? 'portal-center' : null;
      if (alignment && cell.colSpan === 1) {
        cell.classList.add(alignment);
        [...table.tBodies].flatMap(body => [...body.rows]).forEach(row => {
          if (row.cells.length === header.cells.length && row.cells[column]?.colSpan === 1) row.cells[column].classList.add(alignment);
        });
      }
    });
  });
  const updateRegions = () => regions.forEach(region => {
    if (region.scrollWidth > region.clientWidth + 1) region.tabIndex = 0;
    else region.removeAttribute('tabindex');
  });
  if (window.ResizeObserver) { const observer = new ResizeObserver(updateRegions); regions.forEach(region => observer.observe(region)); }
  window.addEventListener('resize', updateRegions); updateRegions();
  main.querySelectorAll('p[role="status"]').forEach(message => {
    if (/successfully|Password updated|Address updated|Your changes have been|request was submitted/i.test(message.textContent)) message.classList.add('portal-success');
  });
  main.querySelectorAll('p').forEach(message => {
    if (/^No (matching users|requests submitted|courses found|sections found|students found|advisees|records found)[.!]?$/i.test(message.textContent.trim())) message.classList.add('portal-empty-state');
  });
  const paging = [...main.children].filter(child => child.tagName === 'A' && /^(Previous|Next)$/.test(child.textContent.trim()));
  if (paging.length) {
    const nav = document.createElement('nav'); nav.className = 'portal-pagination'; nav.setAttribute('aria-label', 'Report pages');
    paging[0].before(nav); paging.forEach(link => nav.append(link));
  }
})();
