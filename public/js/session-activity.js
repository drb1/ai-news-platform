(()=>{
 const url=document.querySelector('meta[name="session-activity-url"]')?.content,token=document.querySelector('meta[name="session-activity-token"]')?.content;if(!url||!token)return;
 let last=Date.now(),pending=false,expired=false;
 const activity=e=>{if(!e.isTrusted||document.hidden||pending||expired||Date.now()-last<60000)return;last=Date.now();pending=true;
 fetch(url,{method:'POST',credentials:'same-origin',headers:{'X-CSRF-TOKEN':token,'Accept':'application/json'},cache:'no-store'}).then(r=>{if(r.status===401||r.status===419||r.redirected){expired=true;const notice=document.createElement('div');notice.setAttribute('role','alert');notice.textContent='Your session has expired. Keep this page open to preserve unsaved work and sign in again in another tab before continuing.';notice.style.cssText='position:fixed;bottom:12px;left:12px;right:12px;z-index:9999;background:#7c2434;color:white;padding:12px;border-radius:8px;font:14px system-ui';document.body.append(notice)}}).catch(()=>{}).finally(()=>{pending=false})};
 for(const name of ['pointerdown','keydown','input','scroll','pointermove'])document.addEventListener(name,activity,{passive:true,capture:true});
})();