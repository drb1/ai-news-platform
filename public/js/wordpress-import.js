(()=>{
 const form=document.querySelector('[data-wordpress-advance]');if(!form)return;
 const button=form.querySelector('button'),status=document.querySelector('[data-import-status]'),progress=document.querySelector('[data-import-progress]');
 let running=false;
 form.addEventListener('submit',async e=>{
  e.preventDefault();if(running)return;running=true;button.disabled=true;button.textContent='Importing…';
  try{
   while(true){
    const response=await fetch(form.action,{method:'POST',body:new FormData(form),headers:{Accept:'application/json'},credentials:'same-origin'});
    if(!response.ok){if(response.status===429)throw new Error('Rate limit reached. Continue after a minute.');throw new Error('Import paused. Refresh this page to review progress and any errors.');}
    const data=await response.json();
    if(!Number.isInteger(data.processed)||!Number.isInteger(data.total))throw new Error('Unexpected response. Refresh to resume.');
    progress.value=data.processed;progress.max=data.total;
    status.textContent=data.processed+' / '+data.total+' articles processed. '+data.imported+' imported · '+data.skipped+' skipped.';
    if(data.status==='completed'||data.status==='cancelled'){location.reload();return;}
    await new Promise(resolve=>setTimeout(resolve,600));
   }
  }catch(err){status.textContent+=' '+err.message;button.textContent='Resume import';button.disabled=false;running=false;}
 });
})();
