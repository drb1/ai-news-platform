(()=>{const panels=[...document.querySelectorAll('.site-menu,.site-search')];panels.forEach(p=>p.addEventListener('toggle',()=>{if(p.open)panels.filter(o=>o!==p).forEach(o=>o.open=false)}));document.addEventListener('click',e=>panels.forEach(p=>{if(p.open&&!p.contains(e.target))p.open=false}));document.addEventListener('keydown',e=>{if(e.key==='Escape')panels.forEach(p=>{if(p.open){p.open=false;p.querySelector('summary').focus()}})});})();
(()=>{document.querySelectorAll('.latest-carousel').forEach(carousel=>{const track=carousel.querySelector('.latest-scroll');if(!track)return;carousel.querySelectorAll('[data-scroll]').forEach(button=>button.addEventListener('click',()=>track.scrollBy({left:Number(button.dataset.scroll)*Math.max(track.clientWidth*.75,140),behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'instant':'smooth'})));});})();
(()=>{
 document.querySelectorAll('.breaking-bar').forEach(bar=>{
  const track=bar.querySelector('.ticker-track'),button=bar.querySelector('.ticker-pause');
  const stories=[...(track?.querySelectorAll('.ticker-story')||[])];
  if(!track||!stories.length||!button)return;
  const reduced=matchMedia('(prefers-reduced-motion: reduce)');
  let current=0,paused=reduced.matches,hovered=false,first=true,resizeTimer;
  button.hidden=false;
  function sync(){
   bar.classList.toggle('ticker-temporarily-paused',document.hidden||hovered||track.contains(document.activeElement));
  }
  function start(){
   bar.classList.remove('ticker-running');
   stories.forEach((story,i)=>story.hidden=i!==current);
   button.textContent=paused?'▶':'Ⅱ';button.setAttribute('aria-pressed',String(paused));button.setAttribute('aria-label',paused?button.dataset.resumeLabel:button.dataset.pauseLabel);
   bar.classList.toggle('ticker-still',paused);
   if(paused){sync();return;}
   const story=stories[current];
   // Compute natural width independently of the old animation and track clipping.
   bar.classList.add('ticker-running');
   const width=track.clientWidth, textWidth=Math.max(story.scrollWidth,Math.ceil(story.getBoundingClientRect().width));
   const offset=first?0:width;
   story.style.setProperty('--ticker-start',offset+'px');story.style.setProperty('--ticker-end',-textWidth+'px');story.style.setProperty('--ticker-duration',Math.max(5000,(offset+textWidth)/65*1000)+'ms');
   bar.classList.remove('ticker-running');void story.offsetWidth;bar.classList.add('ticker-running');
   first=false;sync();
  }
  track.addEventListener('animationend',event=>{if(event.animationName!=='lnn-ticker-scroll'||event.target!==stories[current]||paused)return;current=(current+1)%stories.length;start();});
  button.addEventListener('click',()=>{paused=!paused;first=true;start();});
  bar.addEventListener('pointerenter',event=>{if(event.pointerType==='mouse'){hovered=true;sync();}});
  bar.addEventListener('pointerleave',()=>{hovered=false;sync();});
  track.addEventListener('focusin',sync);track.addEventListener('focusout',()=>queueMicrotask(sync));document.addEventListener('visibilitychange',sync);
  reduced.addEventListener?.('change',event=>{paused=event.matches;first=true;start();});
  window.addEventListener('resize',()=>{clearTimeout(resizeTimer);resizeTimer=setTimeout(()=>{first=true;start();},150);});
  if(document.fonts?.ready)document.fonts.ready.then(()=>{first=true;start();});
  start();
 });
})();


(()=>{const toggle=document.querySelector('.mobile-menu-toggle'),drawer=document.getElementById('lead-drawer');if(!toggle||!drawer||typeof drawer.showModal!=='function')return;
const close=drawer.querySelector('.drawer-close');let previousOverflow='';
toggle.hidden=false;
toggle.addEventListener('click',()=>{if(drawer.open)return;previousOverflow=document.body.style.overflow;drawer.showModal();document.body.style.overflow='hidden';toggle.setAttribute('aria-expanded','true');close.focus()});
close.addEventListener('click',()=>drawer.close());
drawer.addEventListener('click',e=>{if(e.target===drawer){const r=drawer.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)drawer.close()}});
drawer.addEventListener('close',()=>{document.body.style.overflow=previousOverflow;toggle.setAttribute('aria-expanded','false');toggle.focus()});
})();