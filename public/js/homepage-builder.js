(()=>{
 const mode=document.querySelector('[data-builder-mode]'),panel=document.querySelector('[data-builder-panel]'),list=document.querySelector('[data-builder-list]'),template=document.querySelector('[data-block-template]');
 if(!mode||!panel||!list||!template)return;
 const rows=()=>[...list.querySelectorAll(':scope > [data-block-row]')];
 const max=Number(list.dataset.maxBlocks);
 const status=panel.querySelector('[data-builder-status]'),count=panel.querySelector('[data-block-count]'),add=panel.querySelector('[data-block-add]');
 const legacy=document.querySelector('[data-legacy-homepage]');
 let moving=null;
 const say=message=>status.textContent=message;
 function refresh(){
  const enabled=mode.value==='blocks';
  panel.hidden=!enabled;
  // Legacy fields remain submitted so switching modes never discards the old layout.
  if(legacy)legacy.hidden=enabled;
  const items=rows();
  items.forEach((row,i)=>{
   const type=row.querySelector('[data-block-type]'),kind=type.value;
   row.querySelector('[data-block-number]').textContent=String(i+1);
   row.querySelector('[data-block-label]').textContent=type.selectedOptions[0].textContent;
   row.querySelectorAll('[name]').forEach(field=>{
    field.name=field.name.replace(/^homepage_blocks\[\d+\]/,'homepage_blocks['+i+']');
    const category=field.closest('[data-block-category]'),ad=field.closest('[data-block-ad]');
    field.disabled=!enabled||(category&&kind!=='category')||(ad&&kind!=='ad');
   });
   row.querySelectorAll('[data-block-category]').forEach(x=>x.hidden=kind!=='category');
   row.querySelectorAll('[data-block-ad]').forEach(x=>x.hidden=kind!=='ad');
   const category=row.querySelector('select[name$="[category_id]"]');
   if(category)category.required=enabled&&kind==='category';
   row.querySelector('[data-block-up]').disabled=i===0;
   row.querySelector('[data-block-down]').disabled=i===items.length-1;
  });
  add.disabled=items.length>=max;
  count.textContent=items.length+' / '+max+' blocks';
 }
 function createId(){
  const bytes=new Uint8Array(12);crypto.getRandomValues(bytes);
  return Array.from(bytes,x=>x.toString(16).padStart(2,'0')).join('');
 }
 function announce(row){say('Block moved to position '+(rows().indexOf(row)+1)+'. Save the draft to keep changes.');}
 add.addEventListener('click',()=>{
  if(rows().length>=max)return;
  const kind=panel.querySelector('[data-block-new-type]').value;
  if(!['category','ad'].includes(kind)&&rows().some(row=>row.querySelector('[data-block-type]').value===kind)){say('This component already exists. Move the existing block instead.');return;}
  const row=template.content.firstElementChild.cloneNode(true);
  row.querySelector('[data-block-id]').value=createId();row.querySelector('[data-block-type]').value=kind;
  list.append(row);refresh();row.querySelector('[data-block-type]').focus();say('Section added. Configure it and save the draft.');
 });
 list.addEventListener('change',e=>{if(e.target.matches('[data-block-type]'))refresh();});
 list.addEventListener('click',e=>{
  const btn=e.target.closest('[data-block-up],[data-block-down],[data-block-remove]');
  if(!btn)return;
  const row=btn.closest('[data-block-row]'),items=rows(),i=items.indexOf(row);
  if(btn.hasAttribute('data-block-remove')){
   if(!confirm('Remove this block from the draft? Existing campaigns are not deleted.'))return;
   row.remove();refresh();say('Block removed from draft. Save and publish to apply.');add.focus();return;
  }
  const target=items[i+(btn.hasAttribute('data-block-up')?-1:1)];if(!target)return;
  if(btn.hasAttribute('data-block-up'))list.insertBefore(row,target);else target.after(row);
  refresh();announce(row);(btn.disabled?row.querySelector('[data-block-drag]'):btn).focus();
 });
 list.addEventListener('dragstart',e=>{
  const handle=e.target.closest('[data-block-drag]');if(!handle){e.preventDefault();return;}
  moving=handle.closest('[data-block-row]');e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain','homepage-block');moving.classList.add('is-dragging');
 });
 list.addEventListener('dragover',e=>{
  const row=e.target.closest('[data-block-row]');if(!moving||!row||row===moving)return;
  e.preventDefault();e.dataTransfer.dropEffect='move';rows().forEach(x=>x.classList.toggle('sort-target',x===row));
 });
 list.addEventListener('drop',e=>{
  const row=e.target.closest('[data-block-row]');if(!moving||!row||row===moving)return;
  e.preventDefault();if(e.clientY<row.getBoundingClientRect().top+row.offsetHeight/2)list.insertBefore(moving,row);else row.after(moving);
  refresh();announce(moving);
 });
 list.addEventListener('dragend',()=>{rows().forEach(x=>x.classList.remove('is-dragging','sort-target'));moving=null;});
 mode.addEventListener('change',refresh);refresh();
})();
