(()=>{
 const token=document.querySelector('meta[name=csrf-token]')?.content;
 const optedOut=navigator.globalPrivacyControl===true||navigator.doNotTrack==='1'||window.doNotTrack==='1';
 const send=url=>{
  if(!url||!token||optedOut)return;
  fetch(url,{method:'POST',headers:{'X-CSRF-TOKEN':token,'Accept':'application/json'},credentials:'same-origin',keepalive:true}).catch(()=>{});
 };
 const pending=new Set();
 const observer=(!optedOut&&token&&'IntersectionObserver'in window)?new IntersectionObserver(entries=>{
  for(const entry of entries){
   if(entry.intersectionRatio<.5||document.hidden)continue;
   const el=entry.target,img=el.querySelector('img');
   if(el.hidden||!img?.complete||!img.naturalWidth||!el.getClientRects().length)continue;
   const style=getComputedStyle(el),imageStyle=getComputedStyle(img);
   if(style.visibility!=='visible'||Number(style.opacity)===0||imageStyle.display==='none'||imageStyle.visibility!=='visible'||Number(imageStyle.opacity)===0)continue;
   observer.unobserve(el);pending.delete(el);
   send(el.dataset.impressionUrl);
  }
 },{threshold:.5}):null;
 document.querySelectorAll('.ad-banner').forEach(el=>{
  const img=el.querySelector('img');if(!img)return;
  let registered=false;
  const failed=()=>{observer?.unobserve(el);pending.delete(el);el.hidden=true;el.style.display='none';};
  const loaded=()=>{
   if(!img.naturalWidth){failed();return;}
   if(el.dataset.impressionUrl&&observer&&!registered){registered=true;pending.add(el);observer.observe(el);}
  };
  img.addEventListener('error',failed);
  img.addEventListener('load',loaded);
  if(img.complete&&(img.currentSrc||img.getAttribute('src')))loaded();
  const link=el.querySelector('a');
  if(el.dataset.clickUrl&&link){
   const click=event=>{if(!img.complete||!img.naturalWidth||el.hidden||!el.getClientRects().length||event.defaultPrevented||(event.type==='auxclick'&&event.button!==1))return;send(el.dataset.clickUrl);};
   link.addEventListener('click',click);
   link.addEventListener('auxclick',click);
  }
 });
 document.addEventListener('visibilitychange',()=>{if(!document.hidden&&observer)for(const el of pending){observer.unobserve(el);observer.observe(el);}});
})();
