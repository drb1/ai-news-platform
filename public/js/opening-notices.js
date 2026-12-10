(()=>{
 const dialog=document.getElementById('opening-notices');if(!dialog||!dialog.showModal)return;
 let rows=[],index=0,seen=new Set();
 try{seen=new Set(JSON.parse(sessionStorage.getItem('opening-notices-v1')||'[]'))}catch{}
 const key=n=>location.host+':'+n.id+':'+n.version;
 const stage=dialog.querySelector('[data-notice-stage]'),counter=dialog.querySelector('[data-notice-count]');
 const text=(tag,value)=>{const e=document.createElement(tag);e.textContent=value;return e};
 const safe=url=>{try{const u=new URL(url,location.origin);return (u.protocol==='https:'||(u.protocol==='http:'&&u.origin===location.origin))?u.href:null}catch{return null}};
 const remember=()=>{try{sessionStorage.setItem('opening-notices-v1',JSON.stringify([...seen].slice(-100)))}catch{}};
 const draw=()=>{const n=rows[index];stage.replaceChildren();if(!n){dialog.close();return;}
  counter.textContent=(index+1)+' / '+rows.length;
  stage.append(text('h2',n.title));
  if(n.body)stage.append(text('p',n.body));
  if(n.image&&safe(n.image)){const img=document.createElement('img');img.src=safe(n.image);img.alt=n.title;img.addEventListener('error',()=>img.remove());stage.append(img);}
  if(n.video&&safe(n.video)){const video=document.createElement('video');video.controls=true;video.playsInline=true;video.preload='none';video.src=safe(n.video);stage.append(video);}
  if(n.link&&safe(n.link)){const a=text('a',dialog.dataset.linkLabel);a.href=safe(n.link);a.rel='noopener noreferrer';a.target='_blank';a.className='button';stage.append(a);}
 };
 const closeAll=()=>{rows.forEach(n=>seen.add(key(n)));remember();if(dialog.open)dialog.close()};
 dialog.querySelector('[data-notice-next]').addEventListener('click',()=>{if(rows[index])seen.add(key(rows[index]));remember();index++;draw()});
 dialog.querySelector('[data-notice-close]').addEventListener('click',closeAll);
 dialog.addEventListener('cancel',e=>{e.preventDefault();closeAll()});
 dialog.addEventListener('close',()=>{stage.replaceChildren()});
 fetch(dialog.dataset.source,{credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}}).then(r=>r.ok?r.json():null).then(data=>{if(!Array.isArray(data?.notices))return;rows=data.notices.filter(n=>!seen.has(key(n))).sort((a,b)=>a.rank-b.rank||a.id-b.id);if(rows.length){draw();dialog.showModal()}}).catch(()=>{});
})();
