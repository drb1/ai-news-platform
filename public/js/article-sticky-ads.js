(()=>{
 const groups=[...document.querySelectorAll('[data-article-vertical-ads]')];
 if(!groups.length)return;
 const root=document.documentElement,header=document.querySelector('.site-header');
 const desktop=matchMedia('(min-width:1024px)');
 const layout=groups[0].closest('.article-sidebar-layout');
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
  for(const group of groups){
   const side=group.closest('[data-article-ad-side]')?.dataset.articleAdSide;
   if(side==='left'||side==='right')stack(group,layout,side,.5);
   group.toggleAttribute('data-sticky-ad',desktop.matches&&group.getBoundingClientRect().height>0&&getComputedStyle(group).position==='sticky');
  }
 }
 function schedule(){if(!scheduled){scheduled=true;requestAnimationFrame(refresh);}}
 if('ResizeObserver'in window){
  const observer=new ResizeObserver(schedule);
  for(const el of [header,...groups])if(el)observer.observe(el);
 }
 if('MutationObserver'in window){
  const observer=new MutationObserver(schedule);
  for(const group of groups)observer.observe(group,{subtree:true,attributes:true,attributeFilter:['hidden']});
 }
 window.addEventListener('resize',schedule,{passive:true});
 window.visualViewport?.addEventListener('resize',schedule,{passive:true});
 desktop.addEventListener?.('change',schedule);
 window.addEventListener('load',schedule,{once:true});
 refresh();
})();
