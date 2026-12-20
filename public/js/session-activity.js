(()=>{
 const meta=name=>document.querySelector('meta[name="'+name+'"]')?.content;
 const url=meta('session-activity-url'),token=meta('session-activity-token');
 if(!url||!token)return;
 const events=['pointerdown','keydown','input','scroll','wheel','touchstart','pointermove'];
 let expired=false,notice=null;
 function show(message,kind){
  if(!notice){
   notice=document.createElement('div');notice.setAttribute('role','alert');notice.dataset.sessionNotice='';
   notice.style.cssText='position:fixed;bottom:12px;left:12px;right:12px;z-index:9999;color:white;padding:12px;border-radius:8px;font:14px system-ui';
   document.body.append(notice);
  }
  notice.dataset.state=kind;notice.style.background=kind==='warning'?'#624818':'#7c2434';
  const copy=document.createElement('span');copy.textContent=message;notice.replaceChildren(copy);
  if(kind==='expired'&&meta('session-sign-in-url')){
   const link=document.createElement('a');link.href=meta('session-sign-in-url');link.target='_blank';link.rel='noopener noreferrer';link.textContent='Sign in again';link.style.cssText='color:white;text-decoration:underline;margin-inline-start:12px';notice.append(link);
  }
 }
 function hide(){notice?.remove();notice=null;}
 function end(){
  expired=true;
  show('Your session has expired. Keep this page open to preserve unsaved work. Sign in again before continuing.','expired');
 }
 const call=method=>fetch(url,{method,credentials:'same-origin',headers:{'X-CSRF-TOKEN':token,'Accept':'application/json'},cache:'no-store'});
 const rejected=r=>[401,403,419].includes(r.status)||r.redirected;
 // Direct editors and platform administrators retain their existing independent session policy.
 if(meta('session-idle-remaining')===undefined){
  let last=Date.now(),pending=false;
  const activity=e=>{if(!e.isTrusted||document.hidden||pending||expired||Date.now()-last<60000)return;last=Date.now();pending=true;
   call('POST').then(r=>{if(rejected(r))end()}).catch(()=>{}).finally(()=>{pending=false})};
  for(const name of events)document.addEventListener(name,activity,{passive:true,capture:true});
  return;
 }
 // Server-relative time avoids relying on the browser wall clock. Status requests never renew the deadline.
 const now=()=>performance.now(),interval=15000,warning=60000;
 let deadline=now()+Math.max(0,Number(meta('session-idle-remaining'))||0)*1000;
 let lastSent=-Infinity,pending=false,queued=false,checkTimer,activityTimer;
 function schedule(){
  clearTimeout(checkTimer);
  if(expired||document.hidden)return;
  const left=deadline-now();
  if(left<=0){checkTimer=setTimeout(()=>sync('GET'),0);return;}
  if(left<=warning){
   if(notice?.dataset.state!=='warning')show('Your session will expire in less than a minute. Scroll, click or type to stay signed in.','warning');
   checkTimer=setTimeout(()=>sync('GET'),Math.max(1,left));
  }else{
   hide();checkTimer=setTimeout(()=>sync('GET'),left-warning);
  }
 }
 function flush(){
  clearTimeout(activityTimer);
  if(!queued||expired||document.hidden||pending)return;
  const wait=interval-(now()-lastSent);
  if(wait>0){activityTimer=setTimeout(flush,wait);return;}
  queued=false;lastSent=now();sync('POST');
 }
 async function sync(method){
  if(expired||document.hidden||pending)return;
  pending=true;clearTimeout(checkTimer);
  try{
   const r=await call(method);
   if(rejected(r)){end();return;}
   const remaining=Number(r.headers.get('X-Session-Remaining'));
   if(!r.ok||!r.headers.has('X-Session-Remaining')||!Number.isFinite(remaining)||remaining<=0)throw new Error('Session status unavailable');
   deadline=now()+remaining*1000;schedule();
  }catch{
   // A network or server failure is not proof of logout.
   if(!expired&&!document.hidden){
    if(deadline<=now())show('Unable to verify your session. Reconnect or sign in again before submitting changes.','unavailable');
    checkTimer=setTimeout(()=>sync('GET'),5000);
   }
  }finally{
   pending=false;
   if(queued)flush();
  }
 }
 function activity(e){
  if(!e.isTrusted||document.hidden||expired)return;
  queued=true;
  // A warning always gets a prompt server check; it disappears only after confirmation.
  if(notice?.dataset.state==='warning')lastSent=-Infinity;
  flush();
 }
 for(const name of events)document.addEventListener(name,activity,{passive:true,capture:true});
 document.addEventListener('visibilitychange',()=>{
  if(document.hidden){clearTimeout(checkTimer);clearTimeout(activityTimer);queued=false;}
  else if(!expired)sync('GET');
 });
 window.addEventListener('pageshow',e=>{if(e.persisted&&!expired)sync('GET');});
 schedule();
})();
