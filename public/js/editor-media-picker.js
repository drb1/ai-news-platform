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
  const search=picker.querySelector('[data-editor-media-search]'),findButton=picker.querySelector('[data-editor-media-find]'),results=picker.querySelector('[data-editor-media-results]'),options=picker.querySelector('[data-editor-media-options]'),use=picker.querySelector('[data-editor-media-use]'),next=picker.querySelector('[data-editor-media-next]'),status=picker.querySelector('[data-editor-media-status]');
  let page=1,query='',busy=false,more=false,items=[];
  async function load(reset){
   if(busy)return;
   const requestedPage=reset?1:page+1;
   const requestedQuery=reset?search.value.trim():query;
   busy=true;findButton.disabled=true;next.disabled=true;use.disabled=true;status.textContent='Loading media…';
   try{
    const data=await fetchItems([['q',requestedQuery],['page',requestedPage]]);
    page=requestedPage;query=requestedQuery;items=data.items;more=Boolean(data.more);
    options.replaceChildren(...items.map(item=>new Option(item.name,String(item.id))));
    results.hidden=false;use.hidden=!items.length;next.hidden=!more;
    status.textContent=items.length?'Page '+page+' — select an image.':'No matching images.';
   }catch{status.textContent='Unable to load images. Please retry.';}
   finally{busy=false;findButton.disabled=false;next.disabled=!more;use.disabled=!items.length;}
  }
  findButton.addEventListener('click',()=>load(true));
  search.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();load(true);}});
  next.addEventListener('click',()=>{if(more)load(false);});
  use.addEventListener('click',()=>{
   const item=items.find(i=>String(i.id)===options.value);if(!item)return;
   add(select,item);select.value=String(item.id);select.dispatchEvent(new Event('change',{bubbles:true}));
   status.textContent='Selected: '+item.name;
  });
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
