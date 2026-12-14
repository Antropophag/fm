document.addEventListener('click',async event=>{
 const open=event.target.closest('[data-correction-open]');
 if(open){open.parentElement.querySelector('.fm2-correction-form').hidden=false;return}
 const button=event.target.closest('[data-house-search]');
 if(!button)return;
 const form=button.closest('form');
 const query=form.querySelector('[data-house-query]').value;
 const scope=form.querySelector('[name="scope"]').value;
 const houseField=form.querySelector('[data-house-options]');
 const previewButton=form.querySelector('button[type="submit"],button:not([type])');
 button.disabled=true;
 houseField.disabled=true;
 if(previewButton)previewButton.disabled=true;
 try{
  const r=await fetch('/pilot/admin/factory-number-reconciliation/houses?scope='+encodeURIComponent(scope)+'&q='+encodeURIComponent(query),{headers:{Accept:'application/json'}});
  const data=await r.json();
  houseField.replaceChildren(new Option('Выберите дом',''));
  for(const house of data.houses||[]){
   const label=house.readableAddress||[house.city,house.street,house.house?'д. '+house.house:null,house.corpus?'корп. '+house.corpus:null,house.building?'стр. '+house.building:null].filter(Boolean).join(', ')||'Адрес не указан';
   houseField.add(new Option(label,house.id));
  }
 }finally{
  houseField.disabled=false;
  if(previewButton)previewButton.disabled=false;
  button.disabled=false;
 }
});
