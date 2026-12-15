(()=>{
 const root=document.documentElement,indicator=document.getElementById('reader-page-loading');
 if(!indicator)return;
 const label=indicator.querySelector('[data-loading-label]');
 let timeout;
 const articlePath=path=>/^\/(?:(?:en|ne)\/)?(?:news\/[^/]+|archives\/\d+)\/?$/.test(path);
 const stop=()=>{clearTimeout(timeout);delete root.dataset.readerLoading;};
 const start=(url)=>{
  const article=articlePath(url.pathname);
  label.textContent=article?indicator.dataset.articleLabel:indicator.dataset.pageLabel;
  root.dataset.readerLoading=article?'article':'page';
  clearTimeout(timeout);
  // Recover from a cancelled navigation or a response that becomes a download.
  timeout=setTimeout(stop,20000);
 };
 const targetUrl=(href,target)=>{
  if(target&&target.toLowerCase()!=='_self')return null;
  try{const url=new URL(href,location.href);
   if(!['http:','https:'].includes(url.protocol)||url.origin!==location.origin)return null;
   if(url.pathname===location.pathname&&url.search===location.search&&url.hash)return null;
   if(/\/(?:image|audio|inline-image)(?:\/|$)/.test(url.pathname)||/\.(?:pdf|zip|csv|xml|gif|webp|png|jpe?g|mp[34]|webm|woff2?)$/i.test(url.pathname))return null;
   return url;
  }catch{return null;}
 };
 if(document.readyState==='loading'){
  start(new URL(location.href));
  document.addEventListener('DOMContentLoaded',stop,{once:true});
 }
 window.addEventListener('click',event=>{
  if(event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;
  const anchor=event.target?.closest?.('a[href]');
  if(!anchor||anchor.hasAttribute('download')||anchor.hasAttribute('data-no-page-loading'))return;
  const target=anchor.getAttribute('target')||document.querySelector('base[target]')?.getAttribute('target')||'';
  const href=anchor.getAttribute('href');
  if(!href||href.startsWith('#'))return;
  const url=targetUrl(anchor.href,target);
  if(url&&!event.defaultPrevented)start(url);
 });
 window.addEventListener('submit',event=>{
  if(event.defaultPrevented)return;
  const form=event.target,submitter=event.submitter;
  if(!form?.matches?.('form')||form.hasAttribute('data-no-page-loading'))return;
  const method=submitter?.getAttribute('formmethod')||form.method||'get';
  if(method.toLowerCase()!=='get')return;
  const target=submitter?.getAttribute('formtarget')||form.target||document.querySelector('base[target]')?.getAttribute('target')||'';
  const url=targetUrl(submitter?.getAttribute('formaction')||form.action,target);
  if(url&&!event.defaultPrevented)start(url);
 });
 window.addEventListener('pageshow',event=>{stop();if(event.persisted)location.reload();});
 window.addEventListener('pagehide',stop);
 window.addEventListener('keydown',event=>{if(event.key==='Escape')stop();});
})();
