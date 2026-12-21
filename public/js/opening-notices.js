(()=>{
 const template=document.getElementById('opening-notices-template');
 if(!template||!template.content?.firstElementChild?.showModal)return;
 let seen=new Set();
 try{seen=new Set(JSON.parse(sessionStorage.getItem('opening-notices-v1')||'[]'))}catch{}
 const key=n=>location.host+':'+n.id+':'+n.version;
 const safe=url=>{
  if(typeof url!=='string'||!url.trim())return null;
  try{const u=new URL(url,location.origin);return (u.protocol==='https:'||(u.protocol==='http:'&&u.origin===location.origin))?u.href:null}catch{return null}
 };
 const remember=n=>{seen.add(key(n));try{sessionStorage.setItem('opening-notices-v1',JSON.stringify([...seen].slice(-100)))}catch{}};
 // Prepare each image before opening its dialog. Missing/broken media must
 // never present an empty modal or stop the remaining notices from opening.
 const loadImage=(url,title)=>new Promise(resolve=>{
  const img=document.createElement('img');
  img.alt=title;img.decoding='async';
  const finish=ok=>{clearTimeout(timer);img.onload=img.onerror=null;if(!ok)img.removeAttribute('src');resolve(ok?img:null)};
  const timer=setTimeout(()=>finish(false),12000);
  img.onload=()=>finish(true);img.onerror=()=>finish(false);img.src=url;
 });
 const show=(n,img)=>new Promise(resolve=>{
  const dialog=template.content.firstElementChild.cloneNode(true);
  dialog.dataset.noticeId=String(n.id);
  if(n.title)dialog.setAttribute('aria-label',n.title);
  const stage=dialog.querySelector('[data-notice-stage]');
  const link=safe(n.link);
  if(link){
   const a=document.createElement('a');a.href=link;a.target='_blank';a.rel='noopener noreferrer';a.append(img);stage.append(a);
  }else stage.append(img);
  dialog.querySelector('[data-notice-close]').addEventListener('click',()=>dialog.close());
  // Native Escape handling closes this notice only, just like the close icon.
  dialog.addEventListener('close',()=>{remember(n);dialog.remove();resolve()},{once:true});
  template.after(dialog);
  try{dialog.showModal()}catch{dialog.remove();resolve()}
 });
 async function openNotices(){
  const response=await fetch(template.dataset.source,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}});
  if(!response.ok)return;
  const data=await response.json();
  if(!Array.isArray(data?.notices))return;
  const rows=data.notices.filter(n=>n&&safe(n.image)&&!seen.has(key(n))).sort((a,b)=>a.rank-b.rank||a.id-b.id);
  for(const n of rows){
   const img=await loadImage(safe(n.image),n.title||'');
   if(img)await show(n,img);
  }
 }
 openNotices().catch(()=>{});
})();
