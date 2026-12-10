(()=>{
 const header=document.querySelector('.site-header'),ticker=document.querySelector('main .breaking-bar');
 if(header&&ticker)header.append(ticker);
 if(!header)return;
 const measure=()=>document.documentElement.style.setProperty('--reader-sticky-height',header.getBoundingClientRect().height+'px');
 measure();if('ResizeObserver'in window)new ResizeObserver(measure).observe(header);
 window.addEventListener('resize',measure,{passive:true});
})();
