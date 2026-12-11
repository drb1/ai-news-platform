(()=>{
 const panels=[...document.querySelectorAll('.ai-tool-result[data-ai-status-url]')],form=document.getElementById('news-article-form');
 if(!panels.length||!form)return;
 let timer,failures=0,started=Date.now(),busy=false,stopped=false;
 const seen=new Map();
 const discover=panels.some(p=>p.dataset.aiAutomatic==='1');
 const active=()=>panels.filter(p=>p.querySelector('[data-ai-pending]'));
 const field=name=>form.elements.namedItem(name);
 const status=document.createElement('p');status.className='muted';status.setAttribute('role','status');status.setAttribute('aria-live','polite');document.querySelector('.ai-panel').prepend(status);
 const say=text=>{status.textContent=text};
 const fields=['category_id','seo_description','image_credit'];
 const initial=Object.fromEntries(fields.map(k=>[k,field(k)?.value??'']));
 const articleFields=['title','body','body_format','seo_description','structured_media','source_language'];
 form.dispatchEvent(new Event('draft:sync'));
 const saved=Object.fromEntries(articleFields.map(k=>[k,field(k)?.value??'']));
 document.querySelector('.ai-panel').addEventListener('click',e=>{
  const b=e.target.closest('[data-approve-editor]');if(!b)return;
  if(busy||stopped||form.dataset.editorBusy||form.dataset.editorReady!=='tiptap'){say('Finish current editor actions and ensure the structured editor is loaded.');return}
  if(!document.getElementById('draft-recovery').hidden){say('Restore or discard the pending recovery draft before approving.');return}
  form.dispatchEvent(new Event('draft:sync'));
  if(articleFields.some(k=>(field(k)?.value??'')!==saved[k])){say('Save your current headline, body, images or SEO changes before applying the suggestion generated for the saved article.');return}
  const p=b.closest('.ai-tool-result'),s=p.querySelector('[data-editor-suggestion]');
  if(!s)return;
  const title=s.querySelector('[data-suggestion-title]').value,body=s.querySelector('[data-suggestion-body]').value,seo=s.querySelector('[data-suggestion-seo]').value;
  if(!title.trim()||!body.trim()||title.length>250||seo.length>320){say('The suggestion exceeds field limits. Review it manually.');return}
  if(!confirm('Approve the suggested headline, body and SEO description and copy them to the editor? Nothing is published until you save the article.'))return;
  field('title').value=title;field('body').value=body;field('body_format').value=s.querySelector('[data-suggestion-format]').value;field('seo_description').value=seo;field('editor_approved_output').value=b.dataset.approveEditor;
  form.dispatchEvent(new Event('draft:restore'));form.dispatchEvent(new Event('input',{bubbles:true}));
  b.disabled=true;say('Approved and applied to the unsaved editor. Review the article and save it when ready.');field('title').focus();
 });
 function badge(p,generated,approved){const title=p.closest('.ai-tool').querySelector('.tool-title');title.querySelector('.status')?.remove();if(generated){const el=document.createElement('span');el.className='status '+(approved?'published':'draft');el.textContent=approved?'Approved':'Generated';title.append(el)}}
 function render(p,html){p.innerHTML=html;const details=p.querySelector('details');if(details)details.open=true;}
 function notice(text){active().forEach(p=>p.querySelector('[data-ai-pending]').textContent=text);}
 function schedule(ms=8000){clearTimeout(timer);if(!stopped&&(active().length||discover))timer=setTimeout(poll,active().length?ms:Math.max(ms,15000));}
 async function poll(){
  if(busy){schedule(2000);return}
  if(Date.now()-started>31*60000){notice('Status checking stopped. Save your work or reopen the editor to check the latest result.');return}
  if(document.hidden){schedule(15000);return}
  const pending=active();if(!pending.length&&!discover)return;
  const url=new URL(panels[0].dataset.aiStatusUrl,location.origin);url.searchParams.set('source',panels[0].dataset.aiSource);
  pending.forEach(p=>url.searchParams.append('ids[]',p.querySelector('[data-ai-pending]').dataset.aiPending));
  try{
   const r=await fetch(url,{headers:{Accept:'application/json'},cache:'no-store',credentials:'same-origin',signal:AbortSignal.timeout(12000)});
   if(r.status===409){notice('Saved article changed elsewhere. Preserve your edits before reopening.');stopped=true;return}
   if([401,403,419].includes(r.status)||r.redirected){notice('Session expired or access changed. Sign in again before continuing.');stopped=true;return}
   if(!r.ok)throw Error('status unavailable');
   const data=await r.json();failures=0;
   for(const job of data.jobs||[]){
    const p=panels.find(x=>x.dataset.aiKind===job.kind);if(!p)continue;
    const state=job.id+':'+job.status+':'+job.approved;
    if(seen.get(job.kind)===state)continue;
    seen.set(job.kind,state);
    if(job.html!==null){render(p,job.html);badge(p,job.status==='generated',job.approved);}
    else {const el=document.createElement('p');el.setAttribute('role','status');el.dataset.aiPending=String(job.id);el.textContent=job.status==='started'?'Generating…':'Queued — waiting for AI worker.';p.replaceChildren(el);}
   }
   schedule();
  }catch{failures++;notice('Unable to check AI status. Retrying…');schedule(Math.min(30000,8000*failures));}
 }
 document.querySelector('.ai-panel').addEventListener('submit',async e=>{
  const action=e.target,p=action.closest('.ai-tool-result');if(!p)return;
  if(e.defaultPrevented)return;e.preventDefault();
  if(busy||stopped){say(stopped?'Saved article or session changed. Preserve your edits before reopening.':'Another AI action is being processed.');return}
  const path=new URL(action.action,location.origin).pathname,apply=path.endsWith('/apply'),kind=p.dataset.aiKind;
  const changed=kind==='categorise'?['category_id']:kind==='seo'?['seo_description']:kind==='thumbnail'?['image_credit']:[];
  if(apply&&(changed.some(k=>field(k)?.value!==initial[k])||(kind==='thumbnail'&&(field('image')?.files?.length||field('media_asset_id')?.value))||(kind==='categorise'&&field('new_category_name')?.value))){say('Save or clear your conflicting unsaved fields before applying this suggestion.');return}
  const revision=field('revision').value,data=new FormData(action);data.set('source',p.dataset.aiSource);data.set('revision',revision);
  busy=true;clearTimeout(timer);const buttons=[...document.querySelectorAll('.ai-panel form button')];buttons.forEach(b=>b.disabled=true);say('Processing AI action…');
  try{
   const res=await fetch(action.action,{method:'POST',body:data,headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store'});
   if(res.redirected||[401,403,419].includes(res.status)){stopped=true;throw Error('Session expired or access denied. Preserve your edits before signing in again.')}
   const d=await res.json();
   if(!res.ok){if(res.status===409)stopped=true;throw Error(d.message||'AI action failed.')}
   if(d.source!==p.dataset.aiSource||String(d.revision)!==String(Number(revision)+(apply?1:0))){stopped=true;throw Error('Saved article changed. Your local edits were kept; reopen after saving a recovery draft.')}
   if(apply){
    for(const k of changed){if(field(k)){const v=String(d.fields[k]??'');field(k).value=v;initial[k]=v;}}
    field('revision').value=String(d.revision);form.dataset.draftRevision=String(d.revision);form.dispatchEvent(new Event('draft:revision'));
    if(kind==='thumbnail'&&d.image_url){let img=document.getElementById('current-featured-image');if(!img){img=document.createElement('img');img.id='current-featured-image';img.className='editor-image';img.alt='Current featured image';field('image').closest('label').after(img)}img.src=d.image_url;}
   }
   seen.delete(kind);render(p,d.html);badge(p,d.generated,d.approved);say(d.notice);started=Date.now();failures=0;
   for(const related of d.related||[]){const target=panels.find(x=>x.dataset.aiKind===related.kind);if(target){render(target,related.html);badge(target,related.generated,related.approved)}}
  }catch(err){say(err.message||'Unable to complete AI action.');}
  finally{busy=false;buttons.forEach(b=>b.disabled=false);schedule(1000)}
 });
 schedule(2000);
 document.addEventListener('visibilitychange',()=>{if(!document.hidden&&(active().length||discover))schedule(1000)});
})();
