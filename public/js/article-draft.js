(()=>{
 const form=document.getElementById('news-article-form');if(!form||!window.indexedDB)return;
 const key=form.dataset.draftKey,rev=form.dataset.draftRevision,status=document.getElementById('draft-save-status'),panel=document.getElementById('draft-recovery');
 const open=new Promise((resolve,reject)=>{const r=indexedDB.open('newsroom-recovery-v1',1);r.onupgradeneeded=()=>r.result.createObjectStore('drafts');r.onsuccess=()=>resolve(r.result);r.onerror=()=>reject(r.error)});
 async function io(mode,op){const db=await open;return new Promise((resolve,reject)=>{const tx=db.transaction('drafts',mode),req=op(tx.objectStore('drafts'));tx.oncomplete=()=>resolve(req.result);tx.onerror=()=>reject(tx.error);tx.onabort=()=>reject(tx.error)})}
 let dirty=false,blocked=false,prior=null,timer,writing=false,changeVersion=0;
 const allowed=name=>name!=='_token'&&name!=='_method'&&name!=='revision';
 async function save(){if(!dirty||blocked||writing||document.getElementById('editor-image-dialog')?.open)return;writing=true;const version=changeVersion;try{form.dispatchEvent(new Event('draft:sync'));const values=[...new FormData(form)].filter(([k,v])=>allowed(k)&&(!(v instanceof File)||v.size>0));await io('readwrite',s=>s.put({rev,values,time:Date.now()},key));status.textContent='Draft saved on this device · '+new Date().toLocaleTimeString();if(version===changeVersion)dirty=false}catch{status.textContent='Local draft recovery unavailable; save manually.'}finally{writing=false}}
 const mark=()=>{changeVersion++;dirty=true;clearTimeout(timer);timer=setTimeout(save,1500)};
 form.addEventListener('input',mark);form.addEventListener('change',mark);form.addEventListener('click',e=>{if(e.target.closest('[data-inline-action],[data-image-done]'))mark()});
 open.then(async()=>{if(form.dataset.clearedDraft)await io('readwrite',s=>s.delete(form.dataset.clearedDraft));prior=await io('readonly',s=>s.get(key));if(prior){if(Date.now()-prior.time>30*86400000){await io('readwrite',s=>s.delete(key));return}blocked=true;panel.hidden=false;document.getElementById('draft-recovery-status').textContent='Unsaved local draft from '+new Date(prior.time).toLocaleString()+(prior.rev!==rev?' · Saved server revision has changed. Restore only if you want to merge your draft manually.':'');}}).catch(()=>{status.textContent='Local draft recovery unavailable.'});
 document.getElementById('discard-draft').addEventListener('click',async()=>{await io('readwrite',s=>s.delete(key));blocked=false;panel.hidden=true;prior=null;});
 document.getElementById('restore-draft').addEventListener('click',()=>{if(!prior)return;if(prior.rev!==rev&&!confirm('The article changed since this recovery draft. Restore local fields over the current editor?'))return;
  const values=new Map(prior.values);
  for(const el of form.elements){if(!el.name||!allowed(el.name))continue;const v=values.get(el.name);if(el.type==='file'){if(v instanceof File){try{const dt=new DataTransfer();dt.items.add(v);el.files=dt.files}catch{status.textContent='Some files must be selected again.'}}else el.value='';}else if(el.type==='checkbox')el.checked=values.has(el.name);else if(v!==undefined&&typeof v==='string')el.value=v;}
  form.dispatchEvent(new Event('draft:restore'));blocked=false;panel.hidden=true;mark();
 });
 setInterval(save,10000);
 document.addEventListener('visibilitychange',()=>{if(document.hidden)save()});
})();