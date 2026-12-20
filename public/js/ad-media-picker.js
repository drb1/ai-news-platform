(()=>{
 const root=document.querySelector('[data-ad-media-picker]');if(!root)return;
 const search=root.querySelector('[data-media-search]'),find=root.querySelector('[data-media-find]'),results=root.querySelector('[data-media-results]'),options=root.querySelector('[data-media-options]'),selected=root.querySelector('[data-media-selected]'),next=root.querySelector('[data-media-next]'),use=root.querySelector('[data-media-use]'),status=root.querySelector('[data-media-status]');
 let page=1,query='',busy=false,more=false;
 async function load(reset){
  if(busy)return;
  if(reset){page=1;query=search.value.trim();}
  busy=true;find.disabled=true;next.disabled=true;use.disabled=true;status.textContent='Loading media…';
  try{
   const url=new URL(root.dataset.url,location.origin);url.searchParams.set('q',query);url.searchParams.set('page',String(page));
   const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'},cache:'no-store'});
   if(!response.ok)throw Error('Media request failed');
   const data=await response.json();if(!Array.isArray(data.items))throw Error('Invalid media response');
   options.replaceChildren();for(const item of data.items){const option=new Option(item.name+' ('+item.type+')',String(item.id));option.dataset.type=item.type;option.dataset.url=item.url;options.add(option);}
   more=Boolean(data.more);results.hidden=false;status.textContent=data.items.length?'Page '+page+' — choose a creative and select Use selected creative.':'No matching creatives.';
  }catch(e){if(!reset)page=Math.max(1,page-1);more=false;options.replaceChildren();status.textContent='Could not load media. Retry or upload a creative directly.';}
  finally{busy=false;find.disabled=false;next.disabled=!more;use.disabled=!options.options.length;}
 }
 find.addEventListener('click',()=>load(true));search.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();load(true);}});
 next.addEventListener('click',()=>{if(more&&!busy){page++;load(false);}});
 use.addEventListener('click',()=>{
  const option=options.selectedOptions[0];if(!option)return;
  selected.replaceChildren(new Option('No creative selected',''),new Option(option.text,option.value,true,true));
  const preview=root.querySelector('[data-creative-preview]'),container=root.querySelector('[data-preview-container]');
  const media=document.createElement(option.dataset.type==='video'?'video':'img');
  media.className='ad-edit-preview';media.dataset.currentPreview='';media.dataset.src=option.dataset.url;
  if(media.tagName==='VIDEO'){media.controls=true;media.muted=true;media.playsInline=true;media.preload='none';}
  else media.alt=option.text;
  container.replaceChildren(media);preview.hidden=false;preview.open=true;loadPreview();
  status.textContent='Selected: '+option.text;
 });
 const details=root.querySelector('[data-creative-preview]');
 function loadPreview(){
  const media=details.querySelector('[data-current-preview]');
  if(!media)return;
  if(details.open&&!media.hasAttribute('src'))media.src=media.dataset.src;
  if(!details.open&&media.tagName==='VIDEO')media.pause();
 }
 details.addEventListener('toggle',loadPreview);
})();
