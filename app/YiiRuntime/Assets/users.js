import {enhanceFormControls} from '/pilot/assets/navigation.js';
function mountUsers() {
  const inviteForm=document.querySelector('[data-invite-form]');
  inviteForm?.addEventListener('submit',event=>{if(inviteForm.dataset.pending==='true'){event.preventDefault();return;}inviteForm.dataset.pending='true';const submit=inviteForm.querySelector('button[type="submit"]');if(submit)submit.disabled=true;});
  const invitation=document.querySelector('[data-invitation-url]'),copy=document.querySelector('[data-invitation-copy]'),status=document.querySelector('[data-invitation-copy-status]');
  const manual=()=>{invitation?.focus();invitation?.setSelectionRange(0,invitation.value.length);if(status)status.textContent='Скопируйте выделенную ссылку вручную.';};
  copy?.addEventListener('click',async()=>{if(!invitation||!navigator.clipboard?.writeText){manual();return;}try{await navigator.clipboard.writeText(invitation.value);if(status)status.textContent='Ссылка скопирована.';}catch{manual();}});
  const dialog=document.querySelector('[data-user-editor-dialog]'),host=dialog?.querySelector('[data-user-editor-host]');let opener=null,pending=null;
  const close=()=>{if(dialog?.open)dialog.close();opener?.focus();};
  document.querySelectorAll('[data-user-editor-open]').forEach(link=>link.addEventListener('click',async event=>{event.preventDefault();opener=link;pending?.abort();pending=new AbortController();try{const response=await fetch(link.href,{credentials:'same-origin',signal:pending.signal});if(!response.ok)throw new Error(String(response.status));const copy=new DOMParser().parseFromString(await response.text(),'text/html'),source=copy.querySelector('[data-user-editor]');if(!source)throw new Error('editor');const editor=document.importNode(source,true),prefix=`user-editor-${editor.dataset.userId}-`,ids=new Map;for(const element of editor.querySelectorAll('[id]')){const prior=element.id,next=prefix+prior;ids.set(prior,next);element.id=next;}for(const element of editor.querySelectorAll('[aria-controls],[aria-labelledby],[aria-describedby],[for]'))for(const name of['aria-controls','aria-labelledby','aria-describedby','for']){const value=element.getAttribute(name);if(value)element.setAttribute(name,value.split(/\s+/).map(id=>ids.get(id)||id).join(' '));}
    editor.querySelector('[data-user-editor-back]')?.remove();
    host.replaceChildren(editor);
    host.scrollTop=0;
    enhanceFormControls(editor);
    dialog.showModal();
  }catch(error){if(error.name!=='AbortError')location.assign(link.href);}}));
  dialog?.querySelectorAll('[data-user-editor-close], [data-user-editor-done]').forEach(button=>button.addEventListener('click',close));
  dialog?.addEventListener('cancel',event=>{event.preventDefault();close();});dialog?.addEventListener('click',event=>{if(event.target===dialog)close();});
}
if (globalThis.fm2Screens) fm2Screens.register('users.js', mountUsers);
else mountUsers();
