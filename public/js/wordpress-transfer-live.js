(()=>{
 const root=document.querySelector('[data-transfer-live]');if(!root)return;
 const notice=root.querySelector('[data-transfer-connection]');
 let timer, busy=false, stopped=false;
 const active=new Set(['created','preflight','awaiting_approval','importing']);
 const schedule=(delay=5000)=>{clearTimeout(timer);if(!stopped&&!document.hidden)timer=setTimeout(poll,delay);};
 async function poll(){
  if(busy||stopped||document.hidden)return;busy=true;
  try{
   const res=await fetch(root.dataset.url,{credentials:'same-origin',cache:'no-store',headers:{'Accept':'text/html','X-Requested-With':'XMLHttpRequest'},redirect:'manual'});
   if(res.type==='opaqueredirect'||[401,403,419].includes(res.status)){notice.textContent='Session ended or access changed. Sign in again to continue live monitoring.';stopped=true;return;}
   if(res.status===429){notice.textContent='Live updates temporarily limited. Your transfer continues independently.';schedule(Math.max(5000,Math.min(120000,(Number(res.headers.get('Retry-After'))||60)*1000)));return;}
   if(!res.ok)throw new Error('Request failed');
   const doc=new DOMParser().parseFromString(await res.text(),'text/html');
   const next=doc.querySelector('[data-transfer-content]'),current=root.querySelector('[data-transfer-content]');
   if(!next||!current)throw new Error('Invalid progress response');
   if(next.dataset.state!==current.dataset.state||next.dataset.expired!==current.dataset.expired){
    current.replaceWith(next);
    // Completed release controls are created dynamically. Existing delegated selection handler still works.
   }else{
    for(const selector of ['[data-transfer-metrics]','[data-transfer-recent]']){
     const incoming=next.querySelector(selector),existing=current.querySelector(selector);
     if(incoming&&existing)existing.replaceWith(incoming);
    }
   }
   const history=document.querySelector('[data-transfer-history="'+root.dataset.transferId+'"]');
   if(history){const progress=next.querySelector('progress[aria-label="Import progress"]');history.textContent=next.dataset.state+' · '+(progress?.value??0)+'/'+(progress?.getAttribute('data-total')??next.querySelector('[data-transfer-total]')?.textContent??progress?.max??0)+' imported or accounted for';}
   notice.textContent='Live · Updated '+new Date().toLocaleTimeString();
   if(!active.has(next.dataset.state)){notice.textContent='Transfer '+next.dataset.state.replaceAll('_',' ')+'. Live monitoring finished.';stopped=true;return;}
   schedule();
  }catch(e){notice.textContent='Live connection interrupted. Retrying automatically; saved migration progress is unchanged.';schedule(15000);}
  finally{busy=false;}
 }
 document.addEventListener('visibilitychange',()=>{if(document.hidden)clearTimeout(timer);else if(!stopped)poll();});
 const initial=root.querySelector('[data-transfer-content]');if(!active.has(initial?.dataset.state)){notice.textContent='Transfer '+(initial?.dataset.state??'finished')+'.';return;}
 schedule(1000);
})();
