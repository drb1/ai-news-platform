(()=>{const panels=[...document.querySelectorAll('.site-menu,.site-search')];panels.forEach(p=>p.addEventListener('toggle',()=>{if(p.open)panels.filter(o=>o!==p).forEach(o=>o.open=false)}));document.addEventListener('click',e=>panels.forEach(p=>{if(p.open&&!p.contains(e.target))p.open=false}));document.addEventListener('keydown',e=>{if(e.key==='Escape')panels.forEach(p=>{if(p.open){p.open=false;p.querySelector('summary').focus()}})});})();
(()=>{document.querySelectorAll('.latest-carousel').forEach(carousel=>{const track=carousel.querySelector('.latest-scroll');if(!track)return;carousel.querySelectorAll('[data-scroll]').forEach(button=>button.addEventListener('click',()=>track.scrollBy({left:Number(button.dataset.scroll)*Math.max(track.clientWidth*.75,140),behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'})));});})();
(()=>{
 const bar=document.querySelector('.breaking-bar'),track=bar?.querySelector('.ticker-track');
 const stories=[...(track?.querySelectorAll('.ticker-story')||[])],button=bar?.querySelector('.ticker-pause');
 if(!track||!stories.length||!button||typeof stories[0].animate!=='function')return;
 const reduced=matchMedia('(prefers-reduced-motion: reduce)');
 let current=0,paused=reduced.matches,motion=null,hovered=false,resizeTimer;
 button.hidden=false;
 function updateButton(){
  button.textContent=paused?'▶':'Ⅱ';
  button.setAttribute('aria-pressed',String(paused));
  button.setAttribute('aria-label',paused?button.dataset.resumeLabel:button.dataset.pauseLabel);
  bar.classList.toggle('ticker-running',!paused);
  bar.classList.toggle('ticker-still',paused);
 }
 function stop(){if(motion){motion.onfinish=null;motion.cancel();motion=null;}}
 function blocked(){return paused||document.hidden||hovered||(track.contains(document.activeElement));}
 function sync(){
  if(!motion)return;
  if(blocked()){motion.pause();bar.classList.add('ticker-temporarily-paused');}
  else{motion.play();bar.classList.remove('ticker-temporarily-paused');}
 }
 function start(){
  stop();
  stories.forEach((story,i)=>{story.hidden=i!==current;});
  updateButton();
  if(paused){bar.classList.remove('ticker-temporarily-paused');return;}
  const story=stories[current],width=track.clientWidth,textWidth=Math.ceil(story.getBoundingClientRect().width);
  if(!width||!textWidth)return;
  const distance=width+textWidth;
  const duration=Math.max(5000,distance/70*1000);
  // Each title travels its entire width out of view before changing to the next title.
  motion=story.animate([{transform:'translateX('+width+'px)'},{transform:'translateX(-'+textWidth+'px)'}],{duration,easing:'linear',fill:'both'});
  motion.onfinish=()=>{
   if(paused)return;
   current=(current+1)%stories.length;
   start();
  };
  sync();
 }
 button.addEventListener('click',()=>{paused=!paused;start();});
 bar.addEventListener('pointerenter',e=>{if(e.pointerType==='mouse'){hovered=true;sync();}});
 bar.addEventListener('pointerleave',()=>{hovered=false;sync();});
 track.addEventListener('focusin',()=>{sync();});
 track.addEventListener('focusout',()=>{queueMicrotask(sync);});
 document.addEventListener('visibilitychange',sync);
 reduced.addEventListener?.('change',e=>{if(e.matches){paused=true;start();}});
 window.addEventListener('resize',()=>{clearTimeout(resizeTimer);resizeTimer=setTimeout(start,150);});
 if(document.fonts?.ready)document.fonts.ready.then(start);
 start();
})();


(()=>{const toggle=document.querySelector('.mobile-menu-toggle'),drawer=document.getElementById('lead-drawer');if(!toggle||!drawer||typeof drawer.showModal!=='function')return;
const close=drawer.querySelector('.drawer-close');let previousOverflow='';
toggle.hidden=false;
toggle.addEventListener('click',()=>{if(drawer.open)return;previousOverflow=document.body.style.overflow;drawer.showModal();document.body.style.overflow='hidden';toggle.setAttribute('aria-expanded','true');close.focus()});
close.addEventListener('click',()=>drawer.close());
drawer.addEventListener('click',e=>{if(e.target===drawer){const r=drawer.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)drawer.close()}});
drawer.addEventListener('close',()=>{document.body.style.overflow=previousOverflow;toggle.setAttribute('aria-expanded','false');toggle.focus()});
})();