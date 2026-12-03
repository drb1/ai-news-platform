(()=>{
 const panels=[...document.querySelectorAll('.ai-tool-result[data-ai-status-url]')];
 if(!panels.some(p=>p.querySelector('[data-ai-pending]')))return;
 const started=Date.now();let timer,failures=0;
 const active=()=>panels.filter(p=>p.querySelector('[data-ai-pending]'));
 function notice(text){active().forEach(p=>{const el=p.querySelector('[data-ai-pending]');el.textContent=text;});}
 function schedule(ms=8000){clearTimeout(timer);if(active().length)timer=setTimeout(poll,ms);}
 async function poll(){
  if(Date.now()-started>31*60000){notice('Status checking stopped. Refresh the editor to check the latest result.');return}
  if(document.hidden){schedule(15000);return}
  const pending=active();if(!pending.length)return;
  const url=new URL(pending[0].dataset.aiStatusUrl,location.origin);url.searchParams.set('source',pending[0].dataset.aiSource);
  pending.forEach(p=>url.searchParams.append('ids[]',p.querySelector('[data-ai-pending]').dataset.aiPending));
  try{
   const r=await fetch(url,{headers:{Accept:'application/json'},cache:'no-store',credentials:'same-origin',signal:AbortSignal.timeout(12000)});
   if(r.status===409){notice('Article changed elsewhere. Save your work or refresh to check the current revision.');return}
   if(r.status===401||r.status===403||r.status===419||r.redirected){notice('Session expired or access changed. Sign in again before continuing.');return}
   if(!r.ok)throw Error('status unavailable');
   const data=await r.json();failures=0;
   for(const job of data.jobs||[]){
    const p=pending.find(x=>x.querySelector('[data-ai-pending]')?.dataset.aiPending===String(job.id));if(!p)continue;
    if(job.html!==null){
     p.innerHTML=job.html;const details=p.querySelector('details');if(details)details.open=true;
     if(job.status==='generated'){const title=p.closest('.ai-tool')?.querySelector('.tool-title');if(title&&!title.querySelector('.status')){const badge=document.createElement('span');badge.className='status '+(job.approved?'published':'draft');badge.textContent=job.approved?'Approved':'Generated';title.append(badge);}}
    }else{p.querySelector('[data-ai-pending]').textContent=job.status==='started'?'Generating…':'Queued — waiting for AI worker.';}
   }
   schedule();
  }catch{failures++;notice('Unable to check AI status. Retrying…');schedule(Math.min(30000,8000*failures));}
 }
 schedule(2000);
 document.addEventListener('visibilitychange',()=>{if(!document.hidden&&active().length)schedule(1000)});
})();