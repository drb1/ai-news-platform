(()=>{
 const form=document.getElementById('news-article-form')||document.querySelector('form[data-editor-media-url]');
 if(!form?.dataset.editorMediaUrl)return;
 const inline=document.getElementById('editor-asset'),featured=document.getElementById('featured-media-asset');
 const find=(select,id)=>Array.from(select?.options??[]).find(o=>o.value===String(id));
 const add=(select,item)=>{
  if(!select||!item||!item.id)return;
  let option=find(select,item.id);
  if(!option){option=new Option(item.name,String(item.id));select.add(option);}
  option.dataset.preview=item.url||'';
  option.dataset.alt=item.alt_text||'';
  return option;
 };
 async function fetchItems(params){
  const url=new URL(form.dataset.editorMediaUrl,location.origin);
  for(const [key,value] of params)url.searchParams.append(key,String(value));
  const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'},cache:'no-store',signal:typeof AbortSignal.timeout==='function'?AbortSignal.timeout(15000):undefined});
  if(!response.ok||response.redirected)throw Error('Media library unavailable');
  const data=await response.json();
  if(!Array.isArray(data.items))throw Error('Invalid media response');
  return data;
 }
 for(const picker of form.querySelectorAll('[data-editor-media-picker]')){
  const select=document.getElementById(picker.dataset.selectId);
  if(!select)continue;
  const search=picker.querySelector('[data-editor-media-search]');
  const findButton=picker.querySelector('[data-editor-media-find]');
  const results=picker.querySelector('[data-editor-media-results]');
  const next=picker.querySelector('[data-editor-media-next]');
  const status=picker.querySelector('[data-editor-media-status]');
  const dialog=picker.closest('dialog');
  let page=0,query='',busy=false,more=false;

  function syncSelection(){
   const selected=new Set(Array.from(select.selectedOptions,option=>option.value).filter(Boolean));
   for(const button of results.querySelectorAll('button')){
    button.setAttribute('aria-pressed',String(selected.has(button.dataset.assetId)));
   }
   return selected.size;
  }

  function card(item){
   const button=document.createElement('button');
   button.type='button';
   button.dataset.assetId=String(item.id);
   const image=document.createElement('img');
   const preview=new URL(item.url,location.origin);
   preview.searchParams.set('preview','160');
   image.src=preview.href;
   image.alt='';
   image.loading='lazy';
   image.decoding='async';
   const name=document.createElement('span');
   name.textContent=item.name;
   button.append(image,name);
   button.addEventListener('click',()=>{
    const option=add(select,item);
    if(select.multiple)option.selected=!option.selected;
    else select.value=option.value;
    select.dispatchEvent(new Event('change',{bubbles:true}));
    status.textContent=select.multiple?syncSelection()+' selected.':'Selected: '+item.name;
   });
   return button;
  }

  async function load(reset){
   if(busy)return;
   const requestedPage=reset?1:page+1;
   const requestedQuery=reset?search.value.trim():query;
   busy=true;
   findButton.disabled=true;
   next.disabled=true;
   status.textContent='Loading images…';
   try{
    const data=await fetchItems([['q',requestedQuery],['page',requestedPage]]);
    if(reset)results.replaceChildren();
    results.append(...data.items.map(card));
    page=requestedPage;
    query=requestedQuery;
    more=Boolean(data.more);
    next.hidden=!more;
    const count=syncSelection();
    status.textContent=count?count+' selected.':(results.childElementCount?(query?'Search results':'Recent images'):'No matching images.');
   }catch{
    status.textContent='Unable to load images. Try searching or reopening the library.';
   }finally{
    busy=false;
    findButton.disabled=false;
    next.disabled=!more;
   }
  }

  function loadRecent(){if(picker.open&&!page&&(!dialog||dialog.open))load(true);}
  picker.addEventListener('toggle',loadRecent);
  dialog?.addEventListener('editor-media:open',loadRecent);
  findButton.addEventListener('click',()=>load(true));
  search.addEventListener('keydown',event=>{if(event.key==='Enter'){event.preventDefault();load(true);}});
  next.addEventListener('click',()=>{if(more)load(false);});
  select.addEventListener('change',()=>{
   const count=syncSelection();
   if(select.multiple&&page)status.textContent=count+' selected.';
  });
  loadRecent();
 }
 const upload=document.getElementById('featured-image-upload');
 const preview=document.getElementById('current-featured-image');
 const figure=document.getElementById('featured-image-preview');
 if(upload&&featured&&preview&&figure){
  const status=document.getElementById('featured-image-preview-status');
  const clear=document.getElementById('featured-image-clear');
  let objectUrl=null;

  function updatePreview(){
   if(objectUrl)URL.revokeObjectURL(objectUrl);
   objectUrl=null;
   const file=upload.files[0];
   const option=featured.selectedOptions[0];
   let source=preview.dataset.currentSrc||'';
   let label='Current featured image';
   if(file){
    objectUrl=URL.createObjectURL(file);
    source=objectUrl;
    label='Selected file: '+file.name+' (will upload when you save)';
   }else if(option?.value&&option.dataset.preview){
    const url=new URL(option.dataset.preview,location.origin);
    url.searchParams.set('preview','640');
    source=url.href;
    label='Selected library image: '+option.textContent;
   }
   figure.hidden=!source;
   clear.hidden=!file;
   status.textContent=source?label:'';
   preview.hidden=!source;
   if(source)preview.src=source;
   else preview.removeAttribute('src');
  }

  preview.addEventListener('error',()=>{
   preview.hidden=true;
   status.textContent='This image could not be previewed. Choose another file if necessary.';
  });
  upload.addEventListener('change',updatePreview);
  featured.addEventListener('change',updatePreview);
  form.addEventListener('draft:restore',updatePreview);
  clear.addEventListener('click',()=>{
   upload.value='';
   upload.dispatchEvent(new Event('change',{bubbles:true}));
  });
  updatePreview();
 }
 // Fetch references before draft restoration: never silently discard images that
 // were uploaded or selected after this page was generated.
 form.prepareMediaRecovery=async values=>{
  const fields=new Map(values);
  const raw=fields.get('structured_media');
  const rows=raw?JSON.parse(raw):[];
  if(!Array.isArray(rows))throw Error('Invalid draft media');
  const inlineIds=[...new Set(rows.map(row=>String(row.asset_id)))];
  const featuredId=String(fields.get('media_asset_id')||'');
  const missing=[...new Set([...inlineIds.filter(id=>!find(inline,id)),...(featuredId&&!find(featured,featuredId)?[featuredId]:[])])];
  if(missing.some(id=>!/^[1-9]\d*$/.test(id)))throw Error('Invalid draft media reference');
  const found=new Map();
  for(let offset=0;offset<missing.length;offset+=50){
   const batch=missing.slice(offset,offset+50);
   const data=await fetchItems(batch.map(id=>['ids[]',id]));
   for(const item of data.items)found.set(String(item.id),item);
   if(batch.some(id=>!found.has(id)))throw Error('Draft media no longer available');
  }
  for(const id of inlineIds)if(!find(inline,id))add(inline,found.get(id));
  if(featuredId&&!find(featured,featuredId))add(featured,found.get(featuredId));
 };
})();
