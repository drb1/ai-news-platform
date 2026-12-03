(()=>{
const section=document.querySelector('#comments');if(!section)return;
section.querySelectorAll('[data-reader-avatar]').forEach(img=>{const fallback=()=>img.remove();img.addEventListener('error',fallback,{once:true});if(img.complete&&!img.naturalWidth)fallback()});
section.addEventListener('submit',async e=>{
 const form=e.target.closest('[data-comment-reaction]');if(!form)return;e.preventDefault();e.stopImmediatePropagation();
 if(form.dataset.busy)return;form.dataset.busy='1';const buttons=[...form.querySelectorAll('button')];buttons.forEach(b=>b.disabled=true);
 try{const body=new FormData(form);body.set('reaction',e.submitter.value);const res=await fetch(form.action,{method:'POST',body,headers:{Accept:'application/json'},credentials:'same-origin'});if(res.status===429){const d=await res.json().catch(()=>({}));throw Error(d.message||'Too many requests. Try again shortly.')}if(!res.ok)throw Error();const d=await res.json();form.querySelector('[data-like-count]').textContent=d.likes;form.querySelector('[data-dislike-count]').textContent=d.dislikes;buttons.forEach(b=>b.setAttribute('aria-pressed',String(b.value===d.reaction)));}catch(error){section.querySelector('[data-discussion-status]').textContent=error.message||'Unable to save your reaction. Please try again.'}finally{delete form.dataset.busy;buttons.forEach(b=>b.disabled=false)}
},true);
})();