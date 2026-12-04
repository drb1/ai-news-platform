(()=>{
 const root=document.querySelector('[data-server-overview]');if(!root)return;
 const notice=root.querySelector('[data-server-connection]');let timer,busy=false,stop=false;
 const fmt=n=>Number.isFinite(n)?(n/1073741824).toFixed(2)+' GiB':'Unavailable';
 const set=(key,val)=>{const el=root.querySelector('[data-server-value="'+key+'"]');if(el)el.textContent=val;};
 const schedule=(delay=15000)=>{clearTimeout(timer);if(!stop&&!document.hidden)timer=setTimeout(poll,delay);};
 async function poll(){
  if(busy||stop||document.hidden)return;busy=true;
  try{
   const r=await fetch(root.dataset.url,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'},redirect:'manual'});
   if(r.type==='opaqueredirect'||[401,403,419].includes(r.status)){notice.textContent='Session ended. Sign in again to resume monitoring.';stop=true;return;}
   if(r.status===429){notice.textContent='Monitoring temporarily rate limited.';schedule(60000);return;}
   if(!r.ok)throw new Error('Unavailable');
   const d=await r.json(),disk=d.disk,m=d.memory,db=d.database,q=d.queue;
   const used=Number.isFinite(disk.total)&&Number.isFinite(disk.free)?disk.total-disk.free:null;
   set('disk-used',fmt(used));set('disk-total','of '+fmt(disk.total));set('disk-free',fmt(disk.free));set('disk-reserve','Reserve '+fmt(disk.reserve));
   set('memory-current',fmt(m.container_current));set('memory-limit',m.container_limit===null?'No reported hard limit':'Limit '+fmt(m.container_limit));set('memory-available',fmt(m.visible_available));set('memory-total','of '+fmt(m.visible_total)+' (host-visible)');
   set('load',d.load?d.load.map(n=>Number(n).toFixed(2)).join(' / '):'Unavailable');
   set('database-health',db.healthy?'Connected':'Unavailable');set('database-size',db.driver+' · '+fmt(db.bytes));set('queue',[q.pending,q.reserved,q.failed].map(n=>n??'—').join(' / '));set('transfers',d.active_transfers??'—');
   const bar=root.querySelector('[data-server-disk]');bar.max=Math.max(1,disk.total??1);if(used===null)bar.removeAttribute('value');else bar.value=used;
   root.querySelector('[data-server-warning]').hidden=disk.free===null||disk.free>=disk.reserve;
   notice.textContent='Live · Measured '+new Date(d.measured_at).toLocaleTimeString()+' · Refreshes every 15 seconds.';schedule();
  }catch(e){notice.textContent='Live monitoring interrupted. Retrying; previous values may be stale.';schedule(30000);}
  finally{busy=false;}
 }
 document.addEventListener('visibilitychange',()=>{if(document.hidden)clearTimeout(timer);else poll();});schedule();
})();
