(()=>{
 const bar=document.querySelector('.page-scroll-progress span');if(!bar)return;
 let queued=false;
 function paint(){queued=false;const root=document.scrollingElement||document.documentElement;const max=root.scrollHeight-root.clientHeight;const progress=max>0?Math.min(1,Math.max(0,root.scrollTop/max)):0;bar.style.transform='scaleX('+progress+')'}
 function schedule(){if(!queued){queued=true;requestAnimationFrame(paint)}}
 window.addEventListener('scroll',schedule,{passive:true});window.addEventListener('resize',schedule,{passive:true});window.addEventListener('pageshow',schedule);window.addEventListener('load',schedule);
 if('ResizeObserver'in window){const observer=new ResizeObserver(schedule);observer.observe(document.body)}
 if(document.fonts?.ready)document.fonts.ready.then(schedule);
 schedule();
})();