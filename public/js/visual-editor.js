(()=>{
const editor=document.getElementById('visual-body'),raw=document.getElementById('body'),format=document.getElementById('body-format'),bar=document.getElementById('visual-toolbar');if(!editor||!raw||!format||!bar)return;
let changed=false,insertAfter=1;
const slots=[...document.querySelectorAll('[data-inline-slot]')],insert=bar.querySelector('#insert-inline-image'),urls=new Map();
const field=(slot,key)=>slot.querySelector('[name="inline_media['+slot.dataset.inlineSlot+']['+key+']"]');
const isPreview=n=>n.nodeType===1&&n.hasAttribute('data-inline-preview');
const blocks=()=>[...editor.childNodes].filter(n=>!isPreview(n)&&(n.nodeType===1||(n.nodeType===3&&n.textContent.trim())));
const dirty=()=>{changed=true};
const selectionPosition=()=>{const sel=window.getSelection();let n=sel?.anchorNode;if(!n||!editor.contains(n))return Math.max(1,blocks().length);if(n===editor){const children=[...editor.childNodes].slice(0,sel.anchorOffset);return Math.max(1,children.filter(x=>blocks().includes(x)).length)}while(n.parentNode!==editor&&n.parentNode)n=n.parentNode;const i=blocks().indexOf(n);return i>=0?i+1:Math.max(1,blocks().length)};
function preview(slot){
 const id=slot.dataset.inlineSlot,old=editor.querySelector('[data-inline-preview="'+id+'"]');old?.remove();if(urls.has(id)){URL.revokeObjectURL(urls.get(id));urls.delete(id)}
 const file=field(slot,'file').files[0],selected=field(slot,'asset_id'),src=file?URL.createObjectURL(file):selected.selectedOptions[0]?.dataset.preview;if(!src)return;if(file)urls.set(id,src);
 const node=document.createElement('div');node.dataset.inlinePreview=id;node.contentEditable='false';node.className='visual-inline-preview';
 const img=document.createElement('img');img.src=src;img.alt=field(slot,'alt_text').value||'Inline image preview';const caption=document.createElement('span');caption.textContent=field(slot,'caption').value||'Inline image '+(Number(id)+1);node.append(img,caption);
 const list=blocks(),position=Math.max(1,Math.min(list.length,Number(field(slot,'after').value)||1));let target=list[position-1];while(target?.nextSibling&&isPreview(target.nextSibling))target=target.nextSibling;if(target)target.after(node);else editor.append(node);
}
editor.hidden=false;bar.hidden=false;raw.hidden=true;raw.required=false;
slots.forEach(slot=>{
 ['file','asset_id','after','caption','alt_text'].forEach(key=>field(slot,key).addEventListener('change',()=>preview(slot)));
 slot.querySelector('.clear-inline-image').addEventListener('click',()=>{field(slot,'file').value='';field(slot,'asset_id').value='';preview(slot)});
 preview(slot);
});
if(insert)insert.addEventListener('click',()=>{const slot=slots.find(s=>!field(s,'asset_id').value&&!field(s,'file').files.length);if(!slot){alert('All four image slots are in use. Remove or replace an image below.');return}insertAfter=selectionPosition();field(slot,'after').value=String(Math.min(100,insertAfter));field(slot,'file').click()});
editor.addEventListener('input',dirty);editor.addEventListener('paste',e=>{e.preventDefault();document.execCommand('insertText',false,e.clipboardData.getData('text/plain'));dirty()});editor.addEventListener('drop',e=>{if(e.dataTransfer?.files.length)e.preventDefault()});
bar.addEventListener('mousedown',e=>{if(e.target.closest('button'))e.preventDefault()});
bar.addEventListener('click',e=>{const button=e.target.closest('button[data-command]');if(!button)return;editor.focus();let value=null;if(button.dataset.command==='createLink'){value=prompt('Enter an HTTPS or HTTP URL');if(!value||!/^https?:\/\//i.test(value))return;}document.execCommand(button.dataset.command,false,value);dirty()});
bar.addEventListener('change',e=>{if(e.target.dataset.command){editor.focus();document.execCommand(e.target.dataset.command,false,e.target.value);dirty()}});
raw.form.addEventListener('submit',e=>{
 const clone=editor.cloneNode(true);clone.querySelectorAll('[data-inline-preview]').forEach(n=>n.remove());
 if(!clone.textContent.trim()){e.preventDefault();editor.focus();alert('Enter the news content.');return}
 // Keep each preview's position accurate after new paragraphs are typed. Never store blob URLs or preview markup in the article body.
 let count=0;for(const n of editor.childNodes){if(isPreview(n)){const slot=slots.find(s=>s.dataset.inlineSlot===n.dataset.inlinePreview);if(slot)field(slot,'after').value=String(Math.max(1,Math.min(100,count)))}else if(n.nodeType===1||(n.nodeType===3&&n.textContent.trim()))count++}
 if(changed){raw.value=clone.innerHTML;format.value='html'}
 if(raw.value.length>20000){e.preventDefault();alert('Article exceeds the 20,000 character storage limit.');}
});
})();