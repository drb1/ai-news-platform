(()=>{
 const root=document.documentElement,status=document.getElementById('admin-navigation-status');
 if(!status)return;
 let timer;
 const stop=()=>{clearTimeout(timer);delete root.dataset.adminNavigating;status.textContent='';};
 const start=()=>{
  status.textContent='Loading page…';
  root.dataset.adminNavigating='true';
  clearTimeout(timer);timer=setTimeout(stop,20000);
 };
 const destination=(href,target)=>{
  if(target&&target.toLowerCase()!=='_self')return false;
  try{
   const url=new URL(href,location.href);
   if(url.origin!==location.origin||!/^\/newsroom(?:\/|$)/.test(url.pathname))return false;
   if(url.pathname===location.pathname&&url.search===location.search&&url.hash)return false;
   if(/(?:\/(?:download|export|image|audio|preview|csv)(?:\/|$)|\.(?:csv|pdf|zip|json|sql|gz|xlsx|webp|png|jpe?g|gif|mp3|mp4)$)/i.test(url.pathname))return false;
   return true;
  }catch{return false;}
 };
 window.addEventListener('click',event=>{
  if(event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
  const anchor=event.target?.closest?.('a[href]');
  if(!anchor||anchor.hasAttribute('download')||anchor.hasAttribute('data-no-admin-loading'))return;
  const href=anchor.getAttribute('href');if(!href||href.startsWith('#'))return;
  if(destination(anchor.href,anchor.target||document.querySelector('base[target]')?.target))start();
 });
 window.addEventListener('submit',event=>{
  if(event.defaultPrevented)return;
  const form=event.target,submitter=event.submitter;
  if(!form?.matches?.('form')||form.hasAttribute('data-no-admin-loading'))return;
  if((submitter?.getAttribute('formmethod')||form.method||'get').toLowerCase()!=='get')return;
  if(destination(submitter?.getAttribute('formaction')||form.action,submitter?.getAttribute('formtarget')||form.target||document.querySelector('base[target]')?.target))start();
 });
 window.addEventListener('pagehide',stop);
 window.addEventListener('pageshow',stop);
 window.addEventListener('keydown',e=>{if(e.key==='Escape')stop();});
})();
