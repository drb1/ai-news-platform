(()=>{
 const busyPhases=new Set(['Pending','Running','Retry waiting']);
 const roots=[...document.querySelectorAll('[data-optimisation-source]')];
 const format=bytes=>(Number(bytes)/1024).toLocaleString(undefined,{minimumFractionDigits:1,maximumFractionDigits:1})+' KB';
 const update=(row,state)=>{
  const indicator=row.querySelector('[data-optimisation-indicator]');
  if(!indicator||typeof state?.status!=='string')return;
  indicator.dataset.phase=state.status;
  const label=indicator.querySelector('[data-optimisation-label]');
  if(label.textContent!==state.status)label.textContent=state.status;
  indicator.querySelector('[data-optimisation-spinner]').hidden=state.status!=='Running';
  const retry=row.querySelector('[data-optimisation-retry]');if(retry&&!retry.hasAttribute('aria-busy'))retry.hidden=!state.retry;
  const attempts=row.querySelector('[data-optimisation-attempts]');if(attempts)attempts.textContent=String(state.attempts??0);
  const sizes=row.querySelector('[data-optimisation-sizes]');if(sizes){
   const lines=[];
   if(state.original_bytes>0)lines.push('Original: '+format(state.original_bytes));
   for(const v of state.variants??[]){const savings=state.original_bytes>0?' ('+(100*(1-v.bytes/state.original_bytes)).toFixed(1)+'% smaller)':'';lines.push(v.width+'px WebP: '+format(v.bytes)+savings);}
   const nodes=lines.map(line=>{const p=document.createElement('p');p.textContent=line;return p;});sizes.replaceChildren(...nodes);
  }
 };
 let timer=null,fetching=false,failures=0;
 const activeRows=root=>(root.matches('[data-optimisation-id]')?[root]:[...root.querySelectorAll('[data-optimisation-id]')]).filter(row=>busyPhases.has(row.querySelector('[data-optimisation-indicator]')?.dataset.phase));
 const hasWork=()=>roots.some(root=>activeRows(root).length);
 const schedule=(delay=10000)=>{clearTimeout(timer);if(!document.hidden&&hasWork())timer=setTimeout(poll,delay);};
 async function poll(){
  if(document.hidden||fetching)return;
  fetching=true;
  try{
   for(const root of roots){
    const rows=activeRows(root);if(!rows.length)continue;
    const url=new URL(root.dataset.optimisationSource,location.origin);
    for(const row of rows)url.searchParams.append('ids[]',row.dataset.optimisationId);
    const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'},cache:'no-store',signal:AbortSignal.timeout?AbortSignal.timeout(12000):undefined});
    if(!response.ok)throw Error('Status check failed');
    const data=await response.json();if(!data.statuses||typeof data.statuses!=='object')throw Error('Invalid status response');
    for(const row of rows)update(row,data.statuses[row.dataset.optimisationId]??{status:'Unavailable',retry:false});
   }
   failures=0;
  }catch{failures=Math.min(4,failures+1);}
  finally{fetching=false;schedule(Math.min(60000,10000*2**failures));}
 }
 document.addEventListener('visibilitychange',()=>{if(document.hidden)clearTimeout(timer);else schedule(0);});
 schedule();
 const forms=[...document.querySelectorAll('form[data-ad-busy]')];
 for(const form of forms){
  const status=document.createElement('div');status.className='ad-submit-status';status.hidden=true;status.setAttribute('role','status');
  const spinner=document.createElement('span');spinner.className='ad-loading-spinner';spinner.setAttribute('aria-hidden','true');
  const label=document.createElement('span');status.append(spinner,label);form.append(status);
  let disabled=[];
  const reset=()=>{form.removeAttribute('aria-busy');status.hidden=true;for(const button of disabled)button.disabled=false;disabled=[];};
  form.addEventListener('submit',event=>{
   if(event.defaultPrevented)return;
   if(form.hasAttribute('aria-busy')){event.preventDefault();return;}
   const file=form.querySelector('input[type=file]')?.files?.[0];
   label.textContent=file?'Uploading creative and saving campaign…':form.dataset.adBusy;
   form.setAttribute('aria-busy','true');status.hidden=false;
   disabled=[...form.querySelectorAll('button[type=submit],button:not([type])')].filter(button=>!button.disabled&&!button.name);
   // Native submission preserves validation, redirects, old input and file handling.
   for(const button of disabled)button.disabled=true;
  });
  window.addEventListener('pageshow',reset);
 }
})();
