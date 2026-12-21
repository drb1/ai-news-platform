(()=>{
 const template=document.getElementById('opening-notices-template');
 if(!template||!template.content?.firstElementChild?.showModal)return;
 const prefix='opening-notices-dismissed-v2:';
 const seen=new Set();
 const key=n=>prefix+String(n.id);
 // Dismiss by stable notice ID, not by its editable version. Local storage
 // is shared by every page and tab of this publisher in the browser.
 const isDismissed=n=>{
  const k=key(n);
  if(seen.has(k))return true;
  try{if(localStorage.getItem(k)==='1')return true}catch{}
  try{return sessionStorage.getItem(k)==='1'}catch{return false}
 };
 const rememberId=id=>{
  const k=prefix+String(id);seen.add(k);
  try{localStorage.setItem(k,'1');return}catch{}
  try{sessionStorage.setItem(k,'1')}catch{}
 };
 // Preserve dismissals made by the previous session-only implementation.
 try{
  const legacy=JSON.parse(sessionStorage.getItem('opening-notices-v1')||'[]');
  const hostPrefix=location.host+':';
  if(Array.isArray(legacy))for(const record of legacy){
   if(typeof record!=='string'||!record.startsWith(hostPrefix))continue;
   const id=record.slice(hostPrefix.length).split(':')[0];
   if(/^\d+$/.test(id))rememberId(id);
  }
 }catch{}
 const safe=url=>{
  if(typeof url!=='string'||!url.trim())return null;
  try{const u=new URL(url,location.origin);return (u.protocol==='https:'||(u.protocol==='http:'&&u.origin===location.origin))?u.href:null}catch{return null}
 };
 // Prepare each image before opening its dialog. Missing/broken media must
 // never present an empty modal or stop the remaining notices from opening.
 const loadImage=(url,title)=>new Promise(resolve=>{
  const img=document.createElement('img');
  img.alt=title;img.decoding='async';
  const finish=ok=>{clearTimeout(timer);img.onload=img.onerror=null;if(!ok)img.removeAttribute('src');resolve(ok?img:null)};
  const timer=setTimeout(()=>finish(false),12000);
  img.onload=()=>{
   // Enlarge smaller artwork by 15%, retaining its aspect ratio. Larger
   // artwork still fits inside the visible viewport without cropping.
   if(!img.naturalWidth||!img.naturalHeight){finish(false);return}
   img.style.setProperty('--notice-image-width',Math.ceil(img.naturalWidth*1.15)+'px');
   img.style.setProperty('--notice-image-ratio',String(img.naturalWidth/img.naturalHeight));
   finish(true);
  };img.onerror=()=>finish(false);img.src=url;
 });
 const show=(n,img)=>new Promise(resolve=>{
  if(isDismissed(n)){resolve();return}
  const dialog=template.content.firstElementChild.cloneNode(true);
  dialog.dataset.noticeId=String(n.id);
  if(n.title)dialog.setAttribute('aria-label',n.title);
  const stage=dialog.querySelector('[data-notice-stage]');
  const link=safe(n.link);
  if(link){
   const a=document.createElement('a');a.href=link;a.target='_blank';a.rel='noopener noreferrer';a.append(img);stage.append(a);
  }else stage.append(img);
  dialog.querySelector('[data-notice-close]').addEventListener('click',()=>{rememberId(n.id);dialog.close()});
  // Persist before the native Escape dismissal as well as on the close event.
  dialog.addEventListener('cancel',()=>rememberId(n.id));
  // Native Escape handling closes this notice only, just like the close icon.
  const sync=e=>{if(e.key===key(n)&&e.newValue==='1'&&dialog.open)dialog.close()};
  window.addEventListener('storage',sync);
  const cleanup=()=>{window.removeEventListener('storage',sync);dialog.remove();resolve()};
  dialog.addEventListener('close',()=>{rememberId(n.id);cleanup()},{once:true});
  template.after(dialog);
  try{dialog.showModal()}catch{cleanup()}
 });
 async function openNotices(){
  const response=await fetch(template.dataset.source,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
  if(!response.ok)return;
  const data=await response.json();
  if(!Array.isArray(data?.notices))return;
  const rows=data.notices.filter(n=>n&&safe(n.image)&&!isDismissed(n)).sort((a,b)=>a.rank-b.rank||a.id-b.id);
  for(const n of rows){
   if(isDismissed(n))continue;
   const img=await loadImage(safe(n.image),n.title||'');
   if(img&&!isDismissed(n))await show(n,img);
  }
 }
 openNotices().catch(()=>{});
})();
