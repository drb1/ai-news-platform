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

 // Play muted advertising creatives only in view; a small overlay permits pausing.
 const reduced=matchMedia('(prefers-reduced-motion: reduce)');
 const states=new Map();
 const playback='IntersectionObserver'in window?new IntersectionObserver(entries=>{
  for(const entry of entries){
   const video=entry.target,state=states.get(video);
   // An unrestricted portrait creative may be taller than the viewport; any visible portion must be able to play.
   state.visible=entry.isIntersecting;
   sync(video,state);
  }
 },{threshold:0}):null;
 function sync(video,state){
  if(!state.visible||document.hidden){
   if(!video.paused){state.resume=true;video.pause();}
   return;
  }
  // Request metadata when visible so a paused video can show its first frame.
  if(video.preload==='none'&&!navigator.connection?.saveData)video.preload='metadata';
  if(reduced.matches||navigator.connection?.saveData||(!state.first&&!state.resume))return;
  state.first=false;state.resume=false;
  video.muted=true;
  video.play().catch(()=>{});
 }
 document.querySelectorAll('video[data-ad-video]').forEach(video=>{
  const state={visible:false,first:true,resume:false};states.set(video,state);
  const button=video.closest('.ad-banner')?.querySelector('[data-ad-video-toggle]');
  const updateButton=()=>{
   if(!button)return;
   const paused=video.paused;
   button.dataset.paused=String(paused);
   button.textContent=paused?'▶':'Ⅱ';
   button.setAttribute('aria-label',paused?button.dataset.playLabel:button.dataset.pauseLabel);
  };
  if(button){
   button.hidden=false;
   updateButton();
   button.addEventListener('click',()=>{
    state.first=false;state.resume=false;
    if(video.paused){video.muted=true;video.play().catch(updateButton);}
    else video.pause();
   });
  }
  video.addEventListener('play',()=>{state.first=false;updateButton();});
  video.addEventListener('pause',updateButton);
  video.addEventListener('error',()=>playback?.unobserve(video),{once:true});
  playback?.observe(video);
 });
 document.addEventListener('visibilitychange',()=>states.forEach((state,video)=>sync(video,state)));
 reduced.addEventListener?.('change',()=>states.forEach((state,video)=>{
  if(reduced.matches&&!video.paused){state.resume=false;video.pause();}
  else sync(video,state);
 }));
})();
