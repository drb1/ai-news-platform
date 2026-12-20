(()=>{
 const token=document.querySelector('meta[name=csrf-token]')?.content;
 const optedOut=navigator.globalPrivacyControl===true||navigator.doNotTrack==='1'||window.doNotTrack==='1';
 const send=url=>{
  if(!url||!token||optedOut)return;
  fetch(url,{method:'POST',headers:{'X-CSRF-TOKEN':token,'Accept':'application/json'},credentials:'same-origin',keepalive:true}).catch(()=>{});
 };
 const ready=media=>media instanceof HTMLVideoElement?media.readyState>=2&&media.videoWidth>0:media.complete&&media.naturalWidth>0;
 const pending=new Set();
 const observer=(!optedOut&&token&&'IntersectionObserver'in window)?new IntersectionObserver(entries=>{
  for(const entry of entries){
   if(entry.intersectionRatio<.5||document.hidden)continue;
   const el=entry.target,media=el.querySelector('img,video');
   if(el.hidden||!media||!ready(media)||!el.getClientRects().length)continue;
   const style=getComputedStyle(el),mediaStyle=getComputedStyle(media);
   if(style.visibility!=='visible'||Number(style.opacity)===0||mediaStyle.display==='none'||mediaStyle.visibility!=='visible'||Number(mediaStyle.opacity)===0)continue;
   observer.unobserve(el);pending.delete(el);
   send(el.dataset.impressionUrl);
  }
 },{threshold:.5}):null;
 document.querySelectorAll('.ad-banner').forEach(el=>{
  const media=el.querySelector('img,video');if(!media)return;
  const video=media instanceof HTMLVideoElement;
  let registered=false;
  const failed=()=>{observer?.unobserve(el);pending.delete(el);el.hidden=true;};
  const loaded=()=>{
   if(!ready(media)){if(!video)failed();return;}
   if(el.dataset.impressionUrl&&observer&&!registered){registered=true;pending.add(el);observer.observe(el);}
  };
  media.addEventListener('error',failed);
  media.addEventListener(video?'loadeddata':'load',loaded);
  if(video?ready(media):media.complete&&(media.currentSrc||media.getAttribute('src')))loaded();
  const link=el.querySelector('a');
  if(el.dataset.clickUrl&&link){
   const click=event=>{if((!video&&!ready(media))||el.hidden||!el.getClientRects().length||event.defaultPrevented||(event.type==='auxclick'&&event.button!==1))return;send(el.dataset.clickUrl);};
   link.addEventListener('click',click);
   link.addEventListener('auxclick',click);
  }
 });
 document.addEventListener('visibilitychange',()=>{if(!document.hidden&&observer)for(const el of pending){observer.unobserve(el);observer.observe(el);}});

 // Muted, control-free advertising creatives behave like GIFs while visible.
 const reduced=matchMedia('(prefers-reduced-motion: reduce)');
 const states=new Map();
 const playback='IntersectionObserver'in window?new IntersectionObserver(entries=>{
  for(const entry of entries){
   const video=entry.target,state=states.get(video);
   if(!state)continue;
   // Very tall creatives can extend beyond the viewport.
   state.visible=entry.isIntersecting;
   sync(video,state);
  }
 },{threshold:0}):null;
 function sync(video,state){
  if(!state.visible||document.hidden){
   if(!video.paused)video.pause();
   return;
  }
  // Keep a still frame available for readers who prefer reduced motion.
  if(video.preload==='none'&&!navigator.connection?.saveData)video.preload='metadata';
  if(reduced.matches||navigator.connection?.saveData){
   if(!video.paused)video.pause();
   return;
  }
  if(video.paused){video.muted=true;video.play().catch(()=>{});}
 }
 document.querySelectorAll('video[data-ad-video]').forEach(video=>{
  const state={visible:false};states.set(video,state);
  video.addEventListener('error',()=>{playback?.unobserve(video);states.delete(video);},{once:true});
  playback?.observe(video);
 });
 const syncAll=()=>states.forEach((state,video)=>sync(video,state));
 document.addEventListener('visibilitychange',syncAll);
 reduced.addEventListener?.('change',syncAll);
 navigator.connection?.addEventListener?.('change',syncAll);
})();
