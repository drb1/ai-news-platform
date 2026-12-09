(()=>{
 for(const image of document.querySelectorAll('.story-image img,.article-page figure img,.editorial-footer img')){
  const parent=image.parentElement;if(!parent)continue;parent.classList.add('media-loading');const done=()=>{parent.classList.remove('media-loading','media-failed');parent.classList.add('media-loaded')};const fail=()=>{parent.classList.remove('media-loading');parent.classList.add('media-failed')};
  if(image.complete){image.naturalWidth?done():fail()}else{image.addEventListener('load',done);image.addEventListener('error',fail)}
 }
 for(const image of document.querySelectorAll('[data-gallery-image][srcset]')){
  const retry=()=>{if(image.hasAttribute('srcset')){image.removeAttribute('srcset');image.removeAttribute('sizes')}};
  image.addEventListener('error',retry);
  if(image.complete&&!image.naturalWidth)retry();
 }
 const dialog=document.getElementById('news-gallery'),images=[...document.querySelectorAll('[data-gallery-image]')];if(!dialog||!images.length||!dialog.showModal)return;
 const full=document.getElementById('gallery-full'),caption=document.getElementById('gallery-caption'),counter=document.getElementById('gallery-counter'),download=document.getElementById('gallery-download');let index=0,opener=null;
 function show(i){index=(i+images.length)%images.length;const image=images[index];full.src=image.src;full.alt=image.alt;caption.textContent=image.closest('figure')?.querySelector('figcaption')?.textContent.trim()||image.alt;counter.textContent=(index+1)+' / '+images.length;download.href=full.src}
 images.forEach((image,i)=>{const b=document.createElement('button');b.type='button';b.className='gallery-open';b.setAttribute('aria-label','Open image '+(i+1));b.textContent='⛶';image.parentElement.classList.add('gallery-figure');image.after(b);const open=()=>{opener=b;show(i);dialog.showModal()};b.addEventListener('click',open);image.addEventListener('click',open)});
 dialog.querySelector('[data-gallery-close]').onclick=()=>dialog.close();dialog.querySelector('[data-gallery-prev]').onclick=()=>show(index-1);dialog.querySelector('[data-gallery-next]').onclick=()=>show(index+1);dialog.querySelector('[data-gallery-fullscreen]').onclick=async()=>{try{if(document.fullscreenElement)await document.exitFullscreen();else if(dialog.requestFullscreen)await dialog.requestFullscreen()}catch{}};
 dialog.addEventListener('keydown',e=>{if(e.key==='ArrowLeft'){e.preventDefault();show(index-1)}if(e.key==='ArrowRight'){e.preventDefault();show(index+1)}});
 dialog.addEventListener('close',()=>{if(document.fullscreenElement===dialog)document.exitFullscreen().catch(()=>{});full.removeAttribute('src');opener?.focus()});
})();