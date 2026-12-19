/* Presentation editor: retain the exact versioned definition and untouched complex rules. */
(() => {
 'use strict';
 const root=document.querySelector('[data-program-update-requirements]'); if(!root)return;
 const form=root.closest('form'), definition=form.querySelector('[name="requirements"]'), references=form.querySelector('[name="course_refs"]');
 let model,refs,data;
 try{model=JSON.parse(definition.value);refs=JSON.parse(references.value);data=JSON.parse(document.getElementById('program-update-course-options').textContent);if(!model||!Array.isArray(model.groups)||!refs||Array.isArray(refs))throw Error();}
 catch{root.textContent='The requirements cannot be loaded. Reload or select another program.';form.querySelector('[value="update_publish"]').disabled=true;return;}
 const grades=['A','A-','B+','B','B-','C+','C','C-','D+','D','D-','F'];
 const types={'all-courses':'Complete All Courses','choose-distinct-courses':'Choose a Number of Courses','choose-credits':'Choose Credits from Courses'};
 const sync=()=>{definition.value=JSON.stringify(model);references.value=JSON.stringify(refs);};
 const node=(tag,text,cls)=>{const n=document.createElement(tag);if(text)n.textContent=text;if(cls)n.className=cls;return n;};
 const button=(text,fn)=>{const b=node('button',text,'secondary');b.type='button';b.addEventListener('click',fn);return b;};
 const field=(parent,label,control)=>{const l=node('label',label);l.append(control);parent.append(l);return control;};
 const select=(choices,current,change)=>{const s=node('select');Object.entries(choices).forEach(([value,label])=>s.add(new Option(label,value)));s.value=String(current??'');s.addEventListener('change',()=>{change(s.value);sync();});return s;};
 const number=(parent,label,object,key)=>{const input=node('input');input.type='number';input.min='0';input.step=key==='minimumCount'?'1':'any';input.value=object[key]??'';input.addEventListener('input',()=>{if(input.value==='')delete object[key];else if(input.checkValidity())object[key]=Number(input.value);sync();});field(parent,label,input);};
 const ruleTitle=g=>g.label||g.name||({'all-courses':'Required courses','all-course-versions':'Required courses','choose-one-path':'Choose one course sequence','allocation-group':'Elective distribution','choose-distinct-courses':'Course choices','choose-credits':'Elective credits','choose-by-selector':'Eligible electives','choose-from-union':'Elective choices','choose-distinct-units':'Course and laboratory choices','selected-concentration':'Concentration requirements','choose-distinct-domain-courses':'Subject-area requirements','reviewed-evidence':'Completion review'}[g.type]||'Additional requirement');
 const readableRule=(g,depth=0)=>{
  const view=node('div',null,'program-rule-summary');
  if(depth>12){view.append(node('p','Additional nested requirements are preserved in the approved definition.'));return view;}
  const count=g.minimumCount,credits=g.minimumCredits;
  const instruction={
   'all-courses':'Complete all courses listed below.',
   'all-course-versions':'Complete all listed courses in their specified catalog versions.',
   'choose-one-path':'Complete one entire sequence below. You do not need to complete both alternatives.',
   'allocation-group':'Meet each group below using distinct courses. A course cannot count toward more than one group.',
   'choose-distinct-courses':count!==undefined?'Choose at least '+count+' different course'+(count===1?'':'s')+' from the list.':'Choose from the courses below.',
   'choose-credits':'Complete the required credits from the eligible courses below.',
   'choose-distinct-units':'Choose '+(count??'the required number of')+' course or lecture/laboratory units.',
   'choose-distinct-domain-courses':'Complete courses from at least '+g.minimumDomains+' different subject areas.',
   'selected-concentration':'Complete the requirements for one selected concentration.',
   'reviewed-evidence':g.description||'Recorded academic review is required to complete this requirement.'
  }[g.type]||'This additional requirement is preserved as part of the approved curriculum.';
  view.append(node('p',instruction));
  if(credits!==undefined)view.append(node('p','Minimum credits: '+credits+'.'));
  if(g.type==='allocation-group'&&count!==undefined)view.append(node('p','Minimum total: '+count+' distinct courses.'));
  if(g.minimumGrade)view.append(node('p','Minimum grade: '+g.minimumGrade+'.'));
  const courseList=(items,label)=>{
   if(!Array.isArray(items)||!items.length)return;
   const details=node('details');details.append(node('summary',label+' ('+items.length+')'));const list=node('ul');
   items.forEach(item=>{const code=typeof item==='string'?item:item.courseCode;if(!code)return;const id=refs[code],c=data.courses.find(c=>String(c.id)===String(id));list.append(node('li',code+(c?' — '+c.title+' · '+c.credits+' credits':'')+(typeof item==='object'&&item.catalogVersion?' · Catalog '+item.catalogVersion:'')));});details.append(list);view.append(details);
  };
  courseList(g.courses,'View required courses');courseList(g.eligibleCourses,'View eligible courses');
  if(g.paths&&typeof g.paths==='object')Object.entries(g.paths).forEach(([name,path])=>{const d=node('details');d.append(node('summary',name));d.append(readableRule(path,depth+1));view.append(d);});
  (g.groups||[]).forEach((child,i)=>{const d=node('details');d.append(node('summary',(i+1)+'. '+ruleTitle(child)));d.append(readableRule(child,depth+1));view.append(d);});
  (g.constraints||[]).forEach(c=>{if(c.type==='minimum-lab-bearing-electives')view.append(node('p','At least '+c.minimum+' of the '+(c.scope==='additional-electives'?'additional electives':'electives')+' must include laboratory work.'+(c.attributeEvidenceRequired?' Laboratory eligibility must be supported by reviewed course information.':'')));else view.append(node('p','An additional approved selection condition applies. Academic review is needed before changing it.'));});
  if(g.allowAdditionalEligibleCoursesToMeetCredits===true)view.append(node('p','Additional eligible courses may be used to reach the required credit total.'));
  if(g.domains&&typeof g.domains==='object')Object.entries(g.domains).forEach(([name,courses])=>courseList(courses,name));
  (g.options||[]).forEach((o,i)=>{if(typeof o==='string')courseList([o],'Option '+(i+1));else if(o&&Array.isArray(o.courses))courseList(o.courses,'Option '+(i+1)+' — complete these together');});
  if(g.type==='selected-concentration')Object.entries(model.concentrations||{}).forEach(([name,c])=>{const d=node('details');d.append(node('summary',name));d.append(readableRule({type:'allocation-group',...c},depth+1));view.append(d);});
  const selectors=g.type==='choose-by-selector'?[g]:(g.selectors||[]);selectors.forEach(s=>{const subjects=Array.isArray(s.subject)?s.subject:[s.subject].filter(Boolean);view.append(node('p','Eligible subjects: '+subjects.join(', ')+(s.minimumLevel?' · Level '+s.minimumLevel+' and above':'')+(Array.isArray(s.levels)?' · Levels '+s.levels.join(', '):'')+(s.classification?' · '+s.classification:'')+'.'));courseList(s.excludeCourses,'Excluded courses');});
  return view;
 };
 const groupList=node('div');
 const render=()=>{
 root.replaceChildren();
 if(model.policies){const p=node('div',null,'program-requirement-fields');
 if('minimumGrade'in model.policies)field(p,'Program Minimum Grade',select({'':'Use Existing Policy',...Object.fromEntries(grades.map(g=>[g,g]))},model.policies.minimumGrade,v=>{model.policies.minimumGrade=v;}));
 for(const key of ['majorCredits','minorCredits','minimumCredits'])if(key in model.policies)number(p,'Total Program Credits',model.policies,key);
 root.append(p);}
 groupList.replaceChildren();root.append(groupList);
 model.groups.forEach((group,index)=>{
 const box=node('fieldset',null,'program-requirement-group');box.append(node('legend',ruleTitle(group)+' · Requirement '+(index+1)));
 const courseKey=group.type==='all-courses'?'courses':'eligibleCourses';
 const editable=types[group.type]&&Array.isArray(group[courseKey])&&group[courseKey].every(c=>typeof c==='string');
 if(!editable){
 box.append(readableRule(group));groupList.append(box);return;
 }
 const fields=node('div',null,'program-requirement-fields');
 field(fields,'Requirement Type',select(types,group.type,v=>{const oldKey=group.type==='all-courses'?'courses':'eligibleCourses',newKey=v==='all-courses'?'courses':'eligibleCourses';if(oldKey!==newKey){group[newKey]=group[oldKey];delete group[oldKey];}group.type=v;render();}));
 field(fields,'Minimum Course Grade',select({'':'Use Program Minimum',...Object.fromEntries(grades.map(g=>[g,g]))},group.minimumGrade,v=>{if(v)group.minimumGrade=v;else delete group.minimumGrade;}));
 number(fields,'Required Credits',group,'minimumCredits');if(group.type!=='all-courses')number(fields,'Required Course Count',group,'minimumCount');box.append(fields);
 group[courseKey].forEach((code,ci)=>{
 const row=node('div',null,'program-course-row');const label=node('label','Course');
 const selectedID=refs[code];const original=data.courses.find(c=>String(c.id)===String(selectedID));
 const trigger=button(original?original.code+' · '+original.title:code||'Select Course',()=>{panel.hidden=!panel.hidden;if(!panel.hidden)search.focus();});trigger.className='program-course-trigger';trigger.setAttribute('aria-expanded','false');
 const panel=node('div',null,'program-update-search');panel.hidden=true;const search=node('input');search.type='search';search.placeholder='Search course code, title or ID';search.setAttribute('aria-label',search.placeholder);
 const dept=select({'':'All Departments',...Object.fromEntries(data.departments.map(d=>[d.dept_ID,d.dept_Name]))},form.querySelector('[name="department"]').value,()=>{});
 dept.setAttribute('aria-label','Course department');const choices=node('select');choices.size=5;choices.setAttribute('aria-label','Matching courses');
 const feedback=node('p');feedback.setAttribute('role','status');
 const refresh=()=>{const q=search.value.toLowerCase().replace(/\s/g,'');const matches=data.courses.filter(c=>(!dept.value||String(c.department)===dept.value)&&(c.code+' '+c.title+' '+c.id).toLowerCase().replace(/\s/g,'').includes(q));choices.replaceChildren(new Option('Select Course',''),...matches.map(c=>new Option(c.code+' · '+c.title+' · '+c.credits+' credits',c.id)));feedback.textContent=matches.length+' courses';};
 const choose=()=>{const c=data.courses.find(c=>String(c.id)===choices.value);if(!c)return;if(refs[c.code]&&String(refs[c.code])!==String(c.id)){feedback.textContent='This course code already has a different physical identity in this program.';return;}group[courseKey][ci]=c.code;refs[c.code]=c.id;sync();render();};
 search.addEventListener('input',refresh);dept.addEventListener('change',refresh);choices.addEventListener('change',choose);search.addEventListener('keydown',e=>{if(e.key==='Escape'){panel.hidden=true;trigger.focus();}if(e.key==='Enter'){e.preventDefault();if(choices.options.length===2){choices.selectedIndex=1;choose();}}});
 trigger.addEventListener('click',()=>trigger.setAttribute('aria-expanded',String(!panel.hidden)));panel.append(search,dept,choices,feedback);refresh();label.append(trigger,panel);row.append(label,button('Remove Course',()=>{group[courseKey].splice(ci,1);sync();render();}));box.append(row);
 });
 const actions=node('div',null,'program-requirement-actions');actions.append(button('Add Course',()=>{if(group[courseKey].length<100){group[courseKey].push('');sync();render();}}),button('Remove Requirement',()=>{model.groups.splice(index,1);sync();render();}));box.append(actions);groupList.append(box);
 });
 root.append(button('Add Requirement',()=>{if(model.groups.length<50){model.groups.push({type:'all-courses',courses:['']});sync();render();}}));
 };
 form.addEventListener('submit',event=>{if(model.groups.some(g=>['courses','eligibleCourses'].some(k=>Array.isArray(g[k])&&g[k].includes('')))){event.preventDefault();alert('Select a course for each requirement before publishing.');}else sync();});
 render();
})();
