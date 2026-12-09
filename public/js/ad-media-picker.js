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
   options.replaceChildren();for(const item of data.items)options.add(new Option(item.name,String(item.id)));
   more=Boolean(data.more);results.hidden=false;status.textContent=data.items.length?'Page '+page+' — choose an image and select Use selected image.':'No matching images.';
  }catch(e){if(!reset)page=Math.max(1,page-1);more=false;options.replaceChildren();status.textContent='Could not load media. Retry or upload an image directly.';}
  finally{busy=false;find.disabled=false;next.disabled=!more;use.disabled=!options.options.length;}
 }
 find.addEventListener('click',()=>load(true));search.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();load(true);}});
 next.addEventListener('click',()=>{if(more&&!busy){page++;load(false);}});
 use.addEventListener('click',()=>{
  const option=options.selectedOptions[0];if(!option)return;
  selected.replaceChildren(new Option('No library image selected',''),new Option(option.text,option.value,true,true));
  const preview=root.querySelector('[data-current-preview]');
  if(preview){preview.closest('details').remove();}
  status.textContent='Selected: '+option.text;
 });
 const preview=root.querySelector('[data-current-preview]');
 if(preview){const details=preview.closest('details');details.addEventListener('toggle',()=>{if(details.open&&!preview.hasAttribute('src'))preview.src=preview.dataset.src;});}
})();
