(()=>{
 const top=document.querySelector('[data-article-top-ads]');
 const vertical=document.querySelector('[data-article-vertical-ads]');
 if(!top&&!vertical)return;
 const root=document.documentElement,header=document.querySelector('.site-header');
 const desktop=matchMedia('(min-width:1024px)');
 const layout=vertical?.closest('.article-sidebar-layout');
 let scheduled=false;
 const set=(el,property,value)=>{if(el&&el.style.getPropertyValue(property)!==value)el.style.setProperty(property,value);};
 // Use the declared server ratios only. In particular, loadedmetadata must
 // never change the article's column width or reflow headlines and images.
 function stack(group,target,prefix,fallback){
  if(!group||!target)return;
  const banners=[...group.querySelectorAll('.ad-banner:not([hidden])')];
  if(!banners.length)return;
  const factor=banners.reduce((total,banner)=>{
   const ratio=Number(banner.dataset.adLayoutRatio);
   return total+1/(Number.isFinite(ratio)&&ratio>0?ratio:fallback);
  },0);
  set(target,`--article-${prefix}-factor`,String(factor));
  set(target,`--article-${prefix}-gaps`,Math.max(0,banners.length-1)*4+'px');
 }
 function refresh(){
  scheduled=false;
  const headerStyle=header?getComputedStyle(header):null;
  const anchor=headerStyle&&['sticky','fixed'].includes(headerStyle.position)
   ?Math.max(0,Math.ceil(header.getBoundingClientRect().height+(parseFloat(headerStyle.top)||0))):0;
  const viewport=Math.floor(Math.min(window.innerHeight,root.clientHeight||window.innerHeight,window.visualViewport?.height||window.innerHeight));
  set(root,'--article-ad-anchor',anchor+'px');
  set(root,'--article-ad-available',Math.max(1,viewport-anchor-8)+'px');
  stack(top,top,'top',12);
  stack(vertical,layout,'vertical',.5);
  const topHeight=top?.getBoundingClientRect().height||0;
  const topSticky=topHeight>0&&getComputedStyle(top).position==='sticky';
  top?.toggleAttribute('data-sticky-ad',topSticky);
  set(root,'--article-top-sticky-height',(topSticky?Math.ceil(topHeight):0)+'px');
  vertical?.toggleAttribute('data-sticky-ad',desktop.matches&&vertical.getBoundingClientRect().height>0&&getComputedStyle(vertical).position==='sticky');
 }
 function schedule(){if(!scheduled){scheduled=true;requestAnimationFrame(refresh);}}
 if('ResizeObserver'in window){
  const observer=new ResizeObserver(schedule);
  for(const el of [header,top,vertical])if(el)observer.observe(el);
 }
 if('MutationObserver'in window){
  const observer=new MutationObserver(schedule);
  for(const el of [top,vertical])if(el)observer.observe(el,{subtree:true,attributes:true,attributeFilter:['hidden']});
 }
 window.addEventListener('resize',schedule,{passive:true});
 window.visualViewport?.addEventListener('resize',schedule,{passive:true});
 desktop.addEventListener?.('change',schedule);
 window.addEventListener('load',schedule,{once:true});
 refresh();
})();
