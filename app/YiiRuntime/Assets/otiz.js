import {formChoice,replaceChoiceOptions} from '/pilot/assets/navigation.js';
import {DatePickerController,enhancePopovers} from '/pilot/assets/shlz-behaviors.js';
// OTIZ progressive enhancement. Financial writes remain ordinary server forms.
function mountOtiz(signal) {
  const v2Root=document.querySelector('[data-otiz-v2-calculation]');
  if(v2Root){
    v2Root.querySelectorAll('.shlz-table tr').forEach(row=>row.classList.add('shlz-table__row'));
    v2Root.querySelectorAll('.shlz-table thead').forEach(head=>head.classList.add('shlz-table__head'));
    v2Root.querySelectorAll('.shlz-table th,.shlz-table td').forEach(cell=>cell.classList.add('shlz-table__cell'));
    enhancePopovers(v2Root);
    v2Root.querySelectorAll('[data-otiz-page-size]').forEach(select=>select.addEventListener('change',()=>select.form?.requestSubmit()));
  }
  document.querySelectorAll('dialog[data-otiz-drawer][open]:not([data-otiz-open-on-error])').forEach(dialog=>dialog.close());
  document.querySelectorAll('.fm2-otiz-snapshot-register .shlz-visually-hidden').forEach(link=>{link.hidden=true;});
  const snapshotRegister=document.querySelector('.fm2-otiz-snapshot-register');if(snapshotRegister&&!document.querySelector('.fm2-otiz-trace:not(dialog *)')){const guide=document.createElement('details');guide.className='fm2-otiz-trace';guide.innerHTML='<summary>Как читать расчёт</summary><p>Точная трассировка каждого объекта доступна в его детализации.</p>';snapshotRegister.after(guide);}
  document.querySelectorAll('[data-otiz-ledger-row] td:nth-child(2)').forEach(cell=>{cell.prepend('Дата выплаты ');});
  document.querySelectorAll('form[action$="/closures"] button:not([type]),form[action$="/reverse"] button:not([type])').forEach(button => { button.type='submit'; });
  document.querySelectorAll('[data-drawer-open]').forEach(button => {
    button.dataset.shlzDrawerTrigger=button.dataset.drawerOpen;
    delete button.dataset.drawerOpen;
  });
  document.querySelectorAll('[data-otiz-question]').forEach(question=>{question.hidden=false;});
  document.querySelectorAll('.shlz-drawer__close').forEach(button=>button.setAttribute('aria-label','Скрыть панель'));
  document.querySelectorAll('.fm2-otiz-drawer-section dt').forEach(label=>{if(label.textContent.trim()==='Дата факта прогресса')label.textContent='Дата подтверждающего факта / факта прогресса';});
  const basisSource=document.querySelector('[data-object-basis-summary]');
  const groupings=[...document.querySelectorAll('[data-grouping]')];
  const selectGroup=name=>{document.querySelectorAll('[data-group-tab]').forEach(item=>{const active=item.dataset.groupTab===name;if(item instanceof HTMLInputElement)item.checked=active;else item.setAttribute('aria-selected',String(active));});groupings.forEach(panel=>{panel.hidden=panel.dataset.grouping!==name;});const input=document.querySelector('.fm2-otiz-v2-query [name="group"]');if(input)input.value=name;};
  document.querySelectorAll('[data-group-tab]').forEach(tab=>tab.addEventListener('change',()=>{if(tab.checked)selectGroup(tab.dataset.groupTab);}));
  const setGroup=(button,expanded)=>{button.setAttribute('aria-expanded',String(expanded));const detail=document.getElementById(button.getAttribute('aria-controls'));if(detail)detail.hidden=!expanded;};
  const toggleGroup=button=>setGroup(button,button.getAttribute('aria-expanded')!=='true');
  document.querySelectorAll('[data-otiz-group-toggle],[data-otiz-employee-toggle]').forEach(button=>button.addEventListener('click',()=>toggleGroup(button)));
  document.querySelectorAll('[data-otiz-parent-row]').forEach(row=>row.addEventListener('click',event=>{if(event.target.closest('a,button,input,select,textarea,label'))return;const button=row.querySelector('[data-otiz-group-toggle],[data-otiz-employee-toggle]');if(button)toggleGroup(button);}));
  document.querySelectorAll('[data-otiz-expand-all]').forEach(button=>button.addEventListener('click',()=>button.closest('[data-grouping]')?.querySelectorAll('[data-otiz-group-toggle],[data-otiz-employee-toggle]').forEach(toggle=>setGroup(toggle,true))));
  document.querySelectorAll('[data-otiz-collapse-all]').forEach(button=>button.addEventListener('click',()=>button.closest('[data-grouping]')?.querySelectorAll('[data-otiz-group-toggle],[data-otiz-employee-toggle]').forEach(toggle=>setGroup(toggle,false))));
  document.querySelectorAll('[data-otiz-crosslink]').forEach(link=>link.addEventListener('click',event=>{event.preventDefault();selectGroup(link.dataset.targetGroup);const target=document.getElementById(link.dataset.targetId);const button=target?.querySelector('[aria-controls]');if(button&&button.getAttribute('aria-expanded')!=='true')toggleGroup(button);target?.scrollIntoView({block:'center'});button?.focus();history.replaceState(null,'','#'+link.dataset.targetId);}));
  document.querySelectorAll('.fm2-otiz-v2-axis a[rel="next"]').forEach(link=>{const label=document.createElement('span');label.className='shlz-visually-hidden';label.textContent='Следующая';link.append(label);});
  document.querySelectorAll('.fm2-otiz-v2-preview').forEach(preview=>{const table=preview.querySelector('table');if(table&&!table.parentElement.matches('.shlz-table-wrap')){const wrap=document.createElement('div');wrap.className='shlz-table-wrap';wrap.tabIndex=0;table.before(wrap);wrap.append(table);}if(table){table.style.minWidth='620px';table.querySelectorAll('td:nth-child(3),td:nth-child(4)').forEach(cell=>cell.style.whiteSpace='nowrap');}});
  document.querySelectorAll('.fm2-otiz-v2-editor fieldset label').forEach(label=>label.style.whiteSpace='nowrap');
  const basis=document.querySelector('[data-object-basis-summary]');if(basis){const proof=document.createElement('details');proof.className='fm2-otiz-surface fm2-otiz-v2-proof';proof.dataset.objectBasisSummary='';const heading=basis.querySelector('h2');const summary=document.createElement('summary');summary.innerHTML=`<strong>${heading?.textContent||'Основание расчёта'}</strong><small>Сохранённые факты и суммы по объектам</small>`;proof.append(summary);heading?.remove();const body=document.createElement('div');body.className='fm2-otiz-v2-proof__body';while(basis.firstChild)body.append(basis.firstChild);proof.append(body);basis.replaceWith(proof);}
  document.querySelectorAll('[data-otiz-object-proof]').forEach(trigger=>trigger.addEventListener('click',()=>{const proof=document.querySelector('.fm2-otiz-v2-proof'),article=[...proof?.querySelectorAll('article')||[]].find(item=>item.querySelector('h3')?.textContent.trim()===trigger.dataset.otizObjectProof);if(proof){proof.open=true;article?.scrollIntoView({block:'center'});article?.querySelector('h3')?.setAttribute('tabindex','-1');article?.querySelector('h3')?.focus();}}));
  const acceptButton=document.querySelector('[data-v2-lifecycle-open="accept"]'),overviewActions=document.querySelector('.fm2-otiz-v2-detail-overview .fm2-otiz-v2-export-actions');if(acceptButton&&overviewActions){acceptButton.classList.add('shlz-button--primary');overviewActions.prepend(acceptButton);}
  const refreshForm=document.querySelector('.fm2-otiz-v2-lifecycle form[action$="/refresh"]');if(refreshForm&&overviewActions)overviewActions.prepend(refreshForm);
  const contextNode=document.querySelector('[data-v2-editor-contexts]'),editorContext=contextNode?JSON.parse(contextNode.textContent):{decisions:{},deductions:{}},editorOpeners=new Map(),editorScroll=new Map(),editorDialogs=new Map([...document.querySelectorAll('[data-editor-dialog]')].map(dialog=>[dialog.dataset.editorDialog,dialog]));
  for (const dialog of editorDialogs.values()) {
    dialog.querySelector('.shlz-modal__close')?.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
    dialog.addEventListener('close', () => {
      if (dialog.open) return;
      const opener = editorOpeners.get(dialog);
      const chooser = opener?.closest('[data-v2-decisions-dialog]');
      if (chooser && !chooser.open) chooser.showModal();
      scrollTo(0, editorScroll.get(dialog) ?? scrollY);
      opener?.focus({preventScroll: true});
    });
  }
  const openEditor=(kind,key,opener)=>{const source=kind==='decision'?editorContext.decisions[key]:editorContext.deductions[key],dialog=editorDialogs.get(kind),form=dialog?.querySelector('form');if(!source||!dialog||!form)return;editorOpeners.set(dialog,opener);editorScroll.set(dialog,scrollY);form.reset();form.elements.operationId.value=source.operationId;form.elements.objectId.value=source.objectId;dialog.querySelector('.shlz-modal__body').scrollTop=0;dialog.querySelector('[data-editor-subject]').textContent=kind==='decision'?`${source.regnumber} · ${source.name}`:source.regnumber;const error=dialog.querySelector('[data-editor-error]');error.textContent=source.error||'';error.hidden=!source.error;if(kind==='decision'){form.elements.employeeId.value=source.employeeId;form.elements.reason.value=source.reason||'';const choice=form.querySelector(`[name="decision"][value="${CSS.escape(source.decision||'pay')}"]`);if(choice)choice.checked=true;}else{const scopes=[['','Общее по объекту'],...(source.people||[]).map(person=>[person.employeeId,`Личное · ${person.name}`])];replaceChoiceOptions(formChoice(form,'employeeId'),scopes,source.employeeId||'');for(const name of['amount','reason','document'])form.elements[name].value=source[name]||'';}if(dialog.open&&!dialog.matches(':modal'))dialog.removeAttribute('open');if(!dialog.open)dialog.showModal();};
  let activeDeductionKey=null;if(editorContext.recovery){openEditor(editorContext.recovery.kind,editorContext.recovery.key,null);if(editorContext.recovery.kind==='deduction'){const recovered=editorContext.deductions[editorContext.recovery.key];activeDeductionKey=`${editorContext.recovery.key}|${recovered?.employeeId||''}`;}}
  const activePreview=document.querySelector('.fm2-otiz-v2-preview');
  if(activePreview){
    const kind=activePreview.dataset.previewKind;
    const key=kind==='decision'?`decision:${activePreview.dataset.previewObjectId}:${activePreview.dataset.previewEmployeeId}`:kind==='deduction'?`deduction:${activePreview.dataset.previewObjectId}`:null;
    const editorKind=kind==='deduction'?'deduction':'decision',contextKey=editorKind==='deduction'?activePreview.dataset.previewObjectId:`${activePreview.dataset.previewObjectId}|${activePreview.dataset.previewEmployeeId}`,dialog=editorDialogs.get(editorKind);
    if((editorKind==='decision'?editorContext.decisions[contextKey]:editorContext.deductions[contextKey])){if(!dialog.open)openEditor(editorKind,contextKey,null);dialog.querySelector('.shlz-modal__body')?.append(activePreview);if(editorKind==='deduction')activeDeductionKey=`${contextKey}|${activePreview.dataset.previewEmployeeId||''}`;}
  }
  document.querySelectorAll('[data-v2-deduction-open]').forEach(trigger=>trigger.addEventListener('click',()=>{const employee=trigger.dataset.employeeId||'',nextKey=`${trigger.dataset.objectId}|${employee}`,dialog=editorDialogs.get('deduction'),form=dialog?.querySelector('[data-recovery-deduction]');if(!form)return;if(activeDeductionKey!==nextKey){openEditor('deduction',trigger.dataset.objectId,trigger);formChoice(form,'employeeId').setValue(employee);for(const name of['amount','reason','document'])form.elements[name].value='';dialog.querySelector('.fm2-otiz-v2-preview')?.remove();activeDeductionKey=nextKey;}else{editorOpeners.set(dialog,trigger);editorScroll.set(dialog,scrollY);if(!dialog.open)dialog.showModal();}form.elements.amount?.focus();}));
  document.querySelectorAll('[data-recovery-deduction] [name="employeeId"]').forEach(recipientChoice=>recipientChoice.addEventListener('change',()=>{const form=recipientChoice.form;activeDeductionKey=`${form?.elements.objectId?.value||''}|${recipientChoice.value}`;recipientChoice.closest('dialog')?.querySelector('.fm2-otiz-v2-preview')?.remove();}));
  const decisionsDialog=document.querySelector('[data-v2-decisions-dialog]'),decisionsTrigger=document.querySelector('[data-v2-decisions-open]');let decisionsScroll=0;
  const closeDecisions=()=>{if(decisionsDialog?.open)decisionsDialog.close();};
  decisionsTrigger?.addEventListener('click',event=>{event.preventDefault();decisionsScroll=scrollY;decisionsDialog?.showModal();decisionsDialog?.querySelector('[data-v2-decision-open]')?.focus();});
  decisionsDialog?.querySelector('[data-v2-decisions-close]')?.addEventListener('click',closeDecisions);
  decisionsDialog?.addEventListener('click',event=>{if(event.target===decisionsDialog)closeDecisions();});
  decisionsDialog?.addEventListener('close', () => {
    if (decisionsDialog.open || editorDialogs.get('decision')?.open) return;
    scrollTo(0, decisionsScroll);
    decisionsTrigger?.focus({preventScroll: true});
  });
  document.querySelectorAll('[data-v2-decision-open]').forEach(trigger=>trigger.addEventListener('click',()=>{const key=`${trigger.dataset.objectId}|${trigger.dataset.employeeId}`;if(editorContext.decisions[key]){if(decisionsDialog?.open)decisionsDialog.close();openEditor('decision',key,trigger);editorDialogs.get('decision')?.querySelector('[name="decision"]')?.focus();}}));
  const savedDeductions=[...document.querySelectorAll('.fm2-otiz-v2-saved-deduction,[data-otiz-saved-deduction]')];if(overviewActions){const holdsButton=document.createElement('button');holdsButton.type='button';holdsButton.className='shlz-button shlz-button--secondary';holdsButton.dataset.v2HoldsOpen='';holdsButton.textContent='Удержания';const holdsDialog=document.createElement('dialog');holdsDialog.className='shlz-modal fm2-otiz-v2-holds-dialog';holdsDialog.setAttribute('aria-labelledby','otiz-holds-title');holdsDialog.innerHTML='<div class="shlz-modal__surface"><header class="shlz-modal__header"><h2 class="shlz-modal__title" id="otiz-holds-title">Дисциплинарные удержания</h2><button class="shlz-modal__close" type="button" aria-label="Закрыть"><img src="/pilot/assets/shlz-icons/close.svg" width="20" height="20" alt=""></button></header><div class="shlz-modal__body"></div></div>';const body=holdsDialog.querySelector('.shlz-modal__body');if(savedDeductions.length)savedDeductions.forEach(item=>body.append(item));else body.innerHTML='<p>Сохранённых удержаний нет.</p>';v2Root.append(holdsDialog);overviewActions.append(holdsButton);holdsButton.addEventListener('click',()=>holdsDialog.showModal());holdsDialog.querySelector('.shlz-modal__close').addEventListener('click',()=>holdsDialog.close());holdsDialog.addEventListener('click',event=>{if(event.target===holdsDialog)holdsDialog.close();});}
  const historySection=document.querySelector('[data-calculation-history]');if(historySection){const disclosure=document.createElement('details');disclosure.className='fm2-otiz-surface fm2-otiz-v2-history';disclosure.dataset.calculationHistory='';const title=historySection.querySelector('h2')?.textContent||'История расчёта';const count=historySection.querySelectorAll('li').length;const summary=document.createElement('summary');summary.innerHTML=`<strong>${title}</strong><small>${count} записей</small>`;disclosure.append(summary);historySection.querySelector('h2')?.remove();while(historySection.firstChild)disclosure.append(historySection.firstChild);historySection.replaceWith(disclosure);}
  document.querySelectorAll('[data-v2-lifecycle-open]').forEach(trigger=>trigger.addEventListener('click',()=>{const dialog=document.querySelector(`[data-v2-lifecycle-dialog="${trigger.dataset.v2LifecycleOpen}"]`);dialog?.showModal();(dialog?.querySelector('[name="reason"]')||dialog?.querySelector('.shlz-modal__footer [data-v2-lifecycle-cancel]'))?.focus();}));
  document.querySelectorAll('[data-v2-lifecycle-cancel]').forEach(button=>button.addEventListener('click',()=>button.closest('dialog')?.close()));
  document.querySelectorAll('details > summary > button').forEach(button=>button.addEventListener('click',()=>{button.closest('details').open=true;button.setAttribute('aria-expanded','true');}));
  const v2PaymentDialog=document.querySelector('[data-v2-payment-dialog]'),nativePaymentDate=v2PaymentDialog?.querySelector('input[name="paymentDate"]');if(nativePaymentDate){const host=document.createElement('div');host.className='fm2-date-picker';nativePaymentDate.closest('label')?.replaceWith(host);const picker=new DatePickerController(host,{mode:'single',label:'Дата',calendarLabel:'Календарь даты фактической выплаты',name:'paymentDate',value:'',required:true,locale:'ru-RU'});picker.field.trigger.dataset.shlzPopoverPlacement='bottom-end';v2PaymentDialog.addEventListener('close',()=>picker.popover.close());}document.querySelector('[data-v2-payment-open]')?.addEventListener('click',()=>{v2PaymentDialog?.showModal();v2PaymentDialog?.querySelector('input:not([type="hidden"])')?.focus();});document.querySelectorAll('[data-v2-payment-cancel]').forEach(button=>button.addEventListener('click',()=>v2PaymentDialog?.close()));
  const reversalDialog=document.querySelector('[data-v2-reversal-dialog]');document.querySelector('[data-v2-reversal-open]')?.addEventListener('click',()=>{reversalDialog?.showModal();reversalDialog?.querySelector('[name="reason"]')?.focus();});document.querySelectorAll('[data-v2-reversal-cancel]').forEach(button=>button.addEventListener('click',()=>reversalDialog?.close()));

  const openers=new Map();
  const close=dialog=>{if(dialog?.open)dialog.close();};
  document.querySelector('.fm2-workspace').addEventListener('click',event=>{
    const trigger=event.target.closest('[data-shlz-drawer-trigger]');
    if(trigger){const dialog=document.getElementById(trigger.dataset.shlzDrawerTrigger);if(dialog?.matches('dialog[data-shlz-drawer]')){openers.set(dialog,trigger);dialog.showModal();dialog.querySelector('.shlz-drawer__body')?.focus();}return;}
    const closer=event.target.closest('[data-shlz-drawer-close]');if(closer)close(closer.closest('dialog[data-shlz-drawer]'));
  });
  document.querySelectorAll('dialog[data-shlz-drawer][data-shlz-drawer-backdrop-close]').forEach(dialog=>{
    dialog.addEventListener('click',event=>{if(event.target===dialog)close(dialog);});
    dialog.addEventListener('close', () => {
      if (dialog.open) return;
      openers.get(dialog)?.focus();
      openers.delete(dialog);
    });
  });

  const dateHost=document.querySelector('#otiz-report-date');
  if(dateHost)new DatePickerController(dateHost,{mode:'single',label:'Дата расчёта',calendarLabel:'Календарь даты расчёта',name:'reportDate',value:dateHost.dataset.value,visibleMonth:dateHost.dataset.value?.slice(0,7),locale:'ru-RU'});
  const publicationKey='fm2.otiz.publication';
  try{if(new URL(location.href).searchParams.get('created')==='1')sessionStorage.removeItem(publicationKey);}catch{}
  const publication=document.querySelector('form[action="/pilot/otiz/calculate"]');
  if(publication){try{const saved=JSON.parse(sessionStorage.getItem(publicationKey)||'null');if(saved){publication.elements.operationId.value=saved.operationId;publication.elements.reportDate.value=saved.reportDate;}publication.addEventListener('submit',()=>{const prior=JSON.parse(sessionStorage.getItem(publicationKey)||'null');if(prior&&prior.reportDate!==publication.elements.reportDate.value)publication.elements.operationId.value=crypto.randomUUID();sessionStorage.setItem(publicationKey,JSON.stringify({operationId:publication.elements.operationId.value,reportDate:publication.elements.reportDate.value}));});}catch{}}

  const paymentForm=document.querySelector('[data-payment-form]'),paymentDialog=document.querySelector('[data-otiz-payment-dialog]');
  if(paymentForm&&paymentDialog){let paymentOpener=null;const closePayment=()=>{if(paymentDialog.open)paymentDialog.close();paymentOpener?.focus();};paymentForm.querySelector('[data-payment-open]')?.addEventListener('click',event=>{paymentOpener=event.currentTarget;paymentDialog.showModal();paymentDialog.querySelector('[data-payment-cancel]')?.focus();});paymentDialog.querySelectorAll('[data-payment-cancel]').forEach(button=>button.addEventListener('click',closePayment));paymentDialog.addEventListener('cancel',event=>{event.preventDefault();closePayment();});paymentDialog.addEventListener('click',event=>{if(event.target===paymentDialog)closePayment();});paymentDialog.querySelector('[data-payment-confirm]')?.addEventListener('click',()=>{if(paymentForm.dataset.inFlight!=='1')paymentForm.requestSubmit();});}

  // Calculation generation stays a native POST; only local feedback is enhanced.
  const calculationForms=document.querySelectorAll('form[action="/pilot/otiz/calculations"],form[action^="/pilot/otiz/calculations/"][action$="/refresh"],form[action^="/pilot/otiz/calculations/"][action$="/replace"]');
  calculationForms.forEach(form=>{
    if(form.method.toLowerCase()!=='post')return;
    const status=document.createElement('p');
    status.className='fm2-otiz-calculation-progress';
    status.setAttribute('role','status');
    status.setAttribute('aria-live','polite');
    status.setAttribute('aria-atomic','true');
    status.hidden=true;
    const indicator=document.createElement('span');
    indicator.className='fm2-otiz-calculation-progress__indicator';
    indicator.setAttribute('aria-hidden','true');
    const message=document.createElement('span');
    status.append(indicator,message);
    form.append(status);
    let inFlight=false,disabledByLoader=[];
    const originalBusy=form.getAttribute('aria-busy');
    form.addEventListener('submit',event=>{
      if(inFlight){event.preventDefault();return;}
      if(event.defaultPrevented||!form.checkValidity())return;
      inFlight=true;
      // Keep date, CSRF, operation ID and other successful inputs in the POST.
      disabledByLoader=[...form.elements].filter(control=>(control instanceof HTMLButtonElement||control instanceof HTMLInputElement)&&control.type==='submit'&&!control.disabled);
      disabledByLoader.forEach(control=>{control.disabled=true;});
      form.setAttribute('aria-busy','true');
      status.hidden=false;
      message.textContent='Формируем расчёт…';
    });
    addEventListener('pageshow',()=>{
      inFlight=false;
      disabledByLoader.forEach(control=>{control.disabled=false;});
      disabledByLoader=[];
      if(originalBusy===null)form.removeAttribute('aria-busy');else form.setAttribute('aria-busy',originalBusy);
      status.hidden=true;
      message.textContent='';
    }, {signal});
  });

  const pendingKey='fm2.otiz.financial.pending';
  const confirmedRecovery=document.querySelector('[data-otiz-open-on-error]');
  let pending=null;try{pending=JSON.parse(sessionStorage.getItem(pendingKey)||'null');}catch{}
  const confirmed=new URL(location.href).searchParams;const confirmedType=confirmed.has('closed')?'closure':(confirmed.has('paid')?'payment':(confirmed.get('error')==='closure'?'closure':(confirmed.get('error')==='payment'?'payment':document.querySelector('[data-otiz-confirmed-outcome]')?.dataset.otizConfirmedOutcome)));
  if(pending&&((confirmedRecovery&&pending.type==='closure')||confirmedType===pending.type)){try{sessionStorage.removeItem(pendingKey);}catch{}pending=null;}
  if(pending&&pending.path===location.pathname){let form=null;if(pending.type==='closure')form=[...document.querySelectorAll('form[action$="/closures"]')].find(candidate=>candidate.elements.objectId?.value===pending.objectId);if(pending.type==='payment')form=document.querySelector('form[action$="/payments/complete"]');if(form){for(const name of['operationId','discipline','basis','artifact'])if(typeof pending[name]==='string'&&form.elements[name])form.elements[name].value=pending[name];const notice=document.createElement('p');notice.dataset.otizUnknownOutcome='';notice.dataset.operationId=pending.operationId;notice.setAttribute('role','alert');notice.textContent='Результат отправки неизвестен. Проверьте историю перед повтором действия.';form.prepend(notice);const drawer=form.closest('dialog[data-shlz-drawer]');if(drawer&&!drawer.open)drawer.showModal();}}
  if (confirmedRecovery?.matches('dialog[data-otiz-drawer]')) {
    const trigger = document.querySelector(`[data-shlz-drawer-trigger="${CSS.escape(confirmedRecovery.id)}"]`);
    if (trigger) openers.set(confirmedRecovery, trigger);
    if (!confirmedRecovery.matches(':modal')) {
      confirmedRecovery.removeAttribute('open');
      confirmedRecovery.showModal();
    }
    const target = confirmedRecovery.querySelector('[data-otiz-form-error][role="alert"], [aria-invalid="true"]')
      ?? confirmedRecovery.querySelector('.shlz-drawer__body');
    target?.focus();
  }
  document.querySelectorAll('[data-financial-form]').forEach(form=>form.addEventListener('submit',event=>{if(form.dataset.inFlight==='1'){event.preventDefault();return;}form.dataset.inFlight='1';form.querySelectorAll('button[type="submit"],input[type="submit"]').forEach(control=>control.disabled=true);try{if(form.matches('form[action$="/closures"]'))sessionStorage.setItem(pendingKey,JSON.stringify({type:'closure',path:location.pathname,objectId:form.elements.objectId.value,operationId:form.elements.operationId.value,discipline:form.elements.discipline.value,basis:form.elements.basis.value,artifact:form.elements.artifact.value}));if(form.matches('form[action$="/payments/complete"]'))sessionStorage.setItem(pendingKey,JSON.stringify({type:'payment',path:location.pathname,operationId:form.elements.operationId.value}));}catch{}}));
  addEventListener('pageshow',()=>document.querySelectorAll('[data-financial-form]').forEach(form=>{delete form.dataset.inFlight;form.querySelectorAll('button[type="submit"],input[type="submit"]').forEach(control=>control.disabled=false);}), {signal});
}
if (globalThis.fm2Screens) fm2Screens.register('otiz.js', mountOtiz);
else mountOtiz();
