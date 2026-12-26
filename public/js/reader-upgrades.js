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
  const failed=()=>{observer?.unobserve(el);pending.delete(el);if(!video)el.hidden=true;};
  const loaded=()=>{
   if(!ready(media)){if(!video)failed();return;}
   if(el.dataset.impressionUrl&&observer&&!registered){registered=true;pending.add(el);observer.observe(el);}
  };
  media.addEventListener('error',failed);
  media.addEventListener(video?'loadeddata':'load',loaded);
  if(video)media.addEventListener('playing',loaded);
  if(video?ready(media):media.complete&&(media.currentSrc||media.getAttribute('src')))loaded();
  const link=el.querySelector('a');
  if(el.dataset.clickUrl&&link){
   const click=event=>{if((!video&&!ready(media))||el.hidden||!el.getClientRects().length||event.defaultPrevented||(event.type==='auxclick'&&event.button!==1))return;send(el.dataset.clickUrl);};
   link.addEventListener('click',click);
   link.addEventListener('auxclick',click);
  }
 });
 document.addEventListener('visibilitychange',()=>{if(!document.hidden&&observer)for(const el of pending){observer.unobserve(el);observer.observe(el);}});

 // Mobile browsers may reject even muted inline playback (e.g. Low Power Mode).
 const reduced=matchMedia('(prefers-reduced-motion: reduce)');
 const states=new Map();
 const playback='IntersectionObserver'in window?new IntersectionObserver(entries=>{
  for(const entry of entries){
   const state=states.get(entry.target);
   if(!state)continue;
   if(entry.isIntersecting&&!state.visible&&!state.failed){state.blocked=false;state.retried=false;}
   state.visible=entry.isIntersecting;
   sync(entry.target,state);
  }
 },{threshold:0}):null;
 function fallback(video,state,failed=false){
  state.blocked=true;
  state.failed=failed;
  state.label.hidden=video.readyState>=2&&!failed;
  state.button.hidden=failed;
  video.toggleAttribute('data-ad-video-failed',failed);
 }
 function stop(video,state){
  video.autoplay=false;
  clearTimeout(state.timer);state.timer=null;
  state.attempt++;
  state.pending=false;
  if(!video.paused)video.pause();
 }
 function play(video,state){
  if(state.pending||state.failed)return;
  video.defaultMuted=true;video.muted=true;video.playsInline=true;
  video.autoplay=!reduced.matches&&!navigator.connection?.saveData;
  video.preload='auto';
  if(!video.getAttribute('src')&&video.dataset.adSrc)video.src=video.dataset.adSrc;
  state.pending=true;
  const attempt=++state.attempt;
  clearTimeout(state.timer);
  state.timer=setTimeout(()=>{
   if(attempt!==state.attempt||!state.visible||document.hidden)return;
   stop(video,state);fallback(video,state);
  },20000);
  const rejected=()=>{
   if(attempt!==state.attempt)return;
   clearTimeout(state.timer);state.timer=null;state.pending=false;
   if(state.visible&&!document.hidden)fallback(video,state,video.error?.code===4);
  };
  try{Promise.resolve(video.play()).catch(rejected);}catch{rejected();}
 }
 function sync(video,state){
  if(!state.visible||document.hidden){stop(video,state);return;}
  if(state.failed)return;
  if((reduced.matches||navigator.connection?.saveData)&&!state.manual){
   stop(video,state);fallback(video,state);return;
  }
  if(!state.blocked&&video.paused)play(video,state);
 }
 document.querySelectorAll('video[data-ad-video]').forEach(video=>{
  const banner=video.closest('.ad-banner'),button=banner?.querySelector('[data-ad-video-play]'),label=banner?.querySelector('[data-ad-video-fallback]');
  if(!button||!label)return;
  const state={visible:false,blocked:false,failed:false,manual:false,retried:false,pending:false,attempt:0,timer:null,button,label};
  states.set(video,state);
  video.defaultMuted=true;video.muted=true;video.playsInline=true;
  // No source is attached until visibility and reader preferences are checked.
  video.autoplay=false;
  video.addEventListener('playing',()=>{
   if(!state.visible||document.hidden){stop(video,state);return;}
   clearTimeout(state.timer);state.timer=null;state.pending=false;state.blocked=false;
   button.hidden=true;label.hidden=true;
  });
  video.addEventListener('loadeddata',()=>{if(!state.failed)label.hidden=true;});
  video.addEventListener('canplay',()=>{
   if(state.blocked&&!state.failed&&!state.retried&&state.visible&&!document.hidden&&!reduced.matches&&!navigator.connection?.saveData){
    state.retried=true;state.blocked=false;sync(video,state);
   }
  });
  video.addEventListener('error',()=>{stop(video,state);fallback(video,state,true);});
  button.addEventListener('click',()=>{
   if(state.failed)return;
   state.manual=true;state.blocked=false;
   stop(video,state);play(video,state);
  });
  if(video.error)fallback(video,state,true);
  playback?.observe(video);
 });
 const syncAll=()=>states.forEach((state,video)=>sync(video,state));
 function checkGeometry(){
  states.forEach((state,video)=>{
   const r=video.getBoundingClientRect();
   const visible=r.width>0&&r.height>0&&r.bottom>0&&r.right>0&&r.top<innerHeight&&r.left<innerWidth;
   if(visible&&!state.visible&&!state.failed){state.blocked=false;state.retried=false;}
   state.visible=visible;
   sync(video,state);
  });
 }
 if(!playback){
  let scheduled=false;
  const schedule=()=>{if(!scheduled){scheduled=true;requestAnimationFrame(()=>{scheduled=false;checkGeometry();});}};
  window.addEventListener('scroll',schedule,{passive:true,capture:true});
  window.addEventListener('resize',schedule,{passive:true});
  window.addEventListener('load',schedule,{once:true});
  checkGeometry();
 }
 document.addEventListener('visibilitychange',()=>{
  if(!document.hidden)states.forEach(state=>{if(!state.failed){state.blocked=false;state.retried=false;}});
  syncAll();
 });
 window.addEventListener('pageshow',()=>playback?syncAll():checkGeometry());
 reduced.addEventListener?.('change',()=>{states.forEach(state=>{state.manual=false;if(!reduced.matches&&!navigator.connection?.saveData)state.blocked=false;});syncAll();});
 navigator.connection?.addEventListener?.('change',()=>{states.forEach(state=>{state.manual=false;if(!reduced.matches&&!navigator.connection?.saveData)state.blocked=false;});syncAll();});
})();
