(()=>{
 const top=document.querySelector('[data-article-top-ads]');
 const vertical=document.querySelector('[data-article-vertical-ads]');
 if(!top&&!vertical)return;
 const root=document.documentElement,header=document.querySelector('.site-header');
 const desktop=matchMedia('(min-width:1024px)');
 const layout=vertical?.closest('.article-sidebar-layout');
 const banners=vertical?[...vertical.querySelectorAll('.ad-banner')]:[];
 let scheduled=false;
 const set=(el,property,value)=>{if(el&&el.style.getPropertyValue(property)!==value)el.style.setProperty(property,value);};
 const ratio=media=>{
  if(media instanceof HTMLVideoElement)return media.videoWidth>0&&media.videoHeight>0?media.videoWidth/media.videoHeight:0.5;
  const w=media.naturalWidth||Number(media.getAttribute('width')),h=media.naturalHeight||Number(media.getAttribute('height'));
  return w>0&&h>0?w/h:0.5;
 };
 function refresh(){
  scheduled=false;
  // Account only for a header that actually stays at the top of the viewport.
  const headerStyle=header?getComputedStyle(header):null;
  const anchor=headerStyle&&['sticky','fixed'].includes(headerStyle.position)
   ?Math.max(0,Math.ceil(header.getBoundingClientRect().height+(parseFloat(headerStyle.top)||0))):0;
  const viewport=Math.floor(Math.min(window.innerHeight,root.clientHeight||window.innerHeight,window.visualViewport?.height||window.innerHeight));
  const available=Math.max(0,viewport-anchor-8);
  set(root,'--article-ad-anchor',anchor+'px');
  // Portrait ads may grow wider than the ordinary 300px placement to use the
  // available viewport height, while reserving most of the layout for reading.
  const layoutWidth=layout?.clientWidth||root.clientWidth;
  const widthLimit=Math.max(1,Math.floor(layoutWidth*(desktop.matches ? 0.4 : 1)));
  let railWidth=0;
  for(const banner of banners){
   if(banner.hidden)continue;
   const media=banner.querySelector('img,video');if(!media)continue;
   // Scale the WIDTH to fit the available height. Height remains auto, so
   // portrait images/videos never get an oversized letterboxed element.
   const width=available>=120?Math.max(1,Math.min(widthLimit,Math.floor(available*ratio(media)))):Math.min(300,widthLimit);
   set(banner,'--article-ad-fit-width',width+'px');
   railWidth=Math.max(railWidth,width);
  }
  set(layout,'--article-ad-rail-width',(railWidth||300)+'px');
  // A very large top creative still renders naturally, but cannot obstruct
  // reading. Likewise, multiple portrait creatives scroll if the stack won't fit.
  const topHeight=top?.getBoundingClientRect().height||0;
  const topFits=topHeight>0&&topHeight<=Math.min(available*.4,available-180);
  top?.toggleAttribute('data-sticky-ad',topFits);
  set(root,'--article-top-sticky-height',(topFits?Math.ceil(topHeight):0)+'px');
  const verticalHeight=vertical?.getBoundingClientRect().height||0;
  vertical?.toggleAttribute('data-sticky-ad',desktop.matches&&available>=120&&verticalHeight>0&&verticalHeight<=available+1);
 }
 function schedule(){if(!scheduled){scheduled=true;requestAnimationFrame(refresh);}}
 for(const banner of banners){
  const media=banner.querySelector('img,video');
  for(const event of ['load','loadedmetadata','resize','error'])media?.addEventListener(event,schedule);
 }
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
