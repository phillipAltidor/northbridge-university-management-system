/* Previews do not reserve resources; the existing create transaction allocates freshly. */
(() => {
 'use strict';
 const form=document.querySelector('[data-department-auto]'); if(!form)return;
 const name=form.querySelector('[name="dept_Name"]'),email=form.querySelector('[name="Email"]'),phone=form.querySelector('[name="Phone_No"]'),office=form.querySelector('[name="office_ID"]'),label=form.querySelector('#office-auto-display'),feedback=form.querySelector('[data-defaults-feedback]');
 let timer,controller,serial=0;
 const message=text=>{feedback.textContent=text;feedback.hidden=!text;};
 const preview=()=>{
  clearTimeout(timer);controller?.abort();const current=++serial;email.value='';message('');
  timer=setTimeout(async()=>{
   controller=new AbortController();
   try{
    const url=new URL(form.dataset.defaultsUrl,window.location.href);url.searchParams.set('name',name.value.trim());
    const response=await fetch(url,{credentials:'same-origin',signal:controller.signal,headers:{Accept:'application/json'}});const data=await response.json();if(current!==serial)return;
    if(!response.ok)throw new Error(data.error||'Automatic details are unavailable.');
    email.value=data.Email;phone.value=data.Phone_No;office.value=data.office_ID;label.value=data.office_label;
   }catch(error){if(error.name!=='AbortError'&&current===serial)message(error.message||'Automatic details are unavailable.');}
  },160);
 };
 name.addEventListener('input',preview);
 if(name.value.trim()&&!email.value)preview();
})();
