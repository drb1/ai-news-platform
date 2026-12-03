(()=>{
 document.querySelectorAll('[data-design-sort]').forEach(list=>{
  let moving=null;
  const rows=()=>[...list.querySelectorAll(':scope > [data-sort-row]')];
  function reindex(){
   rows().forEach((row,i)=>{
    row.querySelector('[data-sort-number]').textContent=String(i+1);
    row.querySelectorAll('[name]').forEach(field=>{field.name=field.name.replace(/^sections\[\d+\]/,'sections['+i+']');});
    row.querySelector('[data-sort-up]').disabled=i===0;
    row.querySelector('[data-sort-down]').disabled=i===rows().length-1;
   });
  }
  function announce(row){const number=rows().indexOf(row)+1;list.querySelector('[data-sort-status]').textContent='Moved to position '+number+'. Save the draft to keep this order.';}
  list.addEventListener('click',e=>{
   const button=e.target.closest('[data-sort-up],[data-sort-down]');if(!button)return;
   const row=button.closest('[data-sort-row]'),items=rows(),i=items.indexOf(row),target=items[i+(button.hasAttribute('data-sort-up')?-1:1)];
   if(!target)return;
   if(button.hasAttribute('data-sort-up'))list.insertBefore(row,target);else target.after(row);
   reindex();announce(row);if(button.disabled)row.querySelector('[data-sort-handle]').focus();else button.focus();
  });
  list.addEventListener('dragstart',e=>{
   const handle=e.target.closest('[data-sort-handle]');if(!handle){e.preventDefault();return;}
   moving=handle.closest('[data-sort-row]');e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain','design-section');moving.classList.add('is-dragging');
  });
  list.addEventListener('dragover',e=>{if(!moving)return;const row=e.target.closest('[data-sort-row]');if(!row||row===moving)return;e.preventDefault();e.dataTransfer.dropEffect='move';rows().forEach(x=>x.classList.toggle('sort-target',x===row));});
  list.addEventListener('drop',e=>{if(!moving)return;const row=e.target.closest('[data-sort-row]');if(!row||row===moving)return;e.preventDefault();if(e.clientY<row.getBoundingClientRect().top+row.offsetHeight/2)list.insertBefore(moving,row);else row.after(moving);reindex();announce(moving);});
  list.addEventListener('dragend',()=>{rows().forEach(x=>x.classList.remove('is-dragging','sort-target'));moving=null;});
  reindex();
 });
})();