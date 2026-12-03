(()=>{
const editor=document.getElementById('visual-body'),raw=document.getElementById('body'),format=document.getElementById('body-format'),bar=document.getElementById('visual-toolbar');if(!editor||!raw||!format||!bar)return;
const dialog=document.getElementById('editor-image-dialog'),slots=[...document.querySelectorAll('[data-inline-slot]')],insert=bar.querySelector('#insert-inline-image'),urls=new Map();
let changed=false,currentSlot=null,adding=false,savedPosition=0;
const field=(slot,key)=>slot.querySelector('[name="inline_media['+slot.dataset.inlineSlot+']['+key+']"]');
const isPreview=n=>n.nodeType===1&&n.hasAttribute('data-inline-preview');
const isEmptyCaret=n=>n.nodeType===1&&n.hasAttribute('data-editor-caret')&&!n.textContent.trim()&&!n.querySelector('hr');
const isBlock=n=>!isPreview(n)&&!isEmptyCaret(n)&&(n.nodeType===1||(n.nodeType===3&&n.textContent.trim()));
const blocks=()=>[...editor.childNodes].filter(isBlock);
const dirty=()=>{changed=true};
const positionBefore=node=>{let count=0;for(const n of editor.childNodes){if(n===node)break;if(isBlock(n))count++}return count};
function selectionPosition(){
 const sel=window.getSelection();let n=sel?.anchorNode;if(!n||!editor.contains(n))return blocks().length;
 if(n===editor)return [...editor.childNodes].slice(0,sel.anchorOffset).filter(isBlock).length;
 while(n.parentNode!==editor&&n.parentNode)n=n.parentNode;
 return positionBefore(n)+(isBlock(n)?1:0);
}
function focusParagraph(p){editor.focus();const range=document.createRange();range.selectNodeContents(p);range.collapse(true);const sel=window.getSelection();sel.removeAllRanges();sel.addRange(range)}
function paragraphNear(node,before,focus=false){
 const existing=before?node.previousElementSibling:node.nextElementSibling;
 let p=existing?.matches('p[data-editor-caret]')&&!existing.textContent.trim()?existing:null;
 if(!p){p=document.createElement('p');p.dataset.editorCaret='1';p.append(document.createElement('br'));if(before)node.before(p);else node.after(p)}
 if(focus)focusParagraph(p);return p;
}
function clear(slot){field(slot,'file').value='';field(slot,'asset_id').value='';for(const key of ['caption','caption_en','credit','alt_text'])field(slot,key).value='';if(urls.has(slot.dataset.inlineSlot)){URL.revokeObjectURL(urls.get(slot.dataset.inlineSlot));urls.delete(slot.dataset.inlineSlot)}}
function button(label,action){const b=document.createElement('button');b.type='button';b.textContent=label;b.dataset.inlineAction=action;return b}
function preview(slot,at=null,focus=false){
 const id=slot.dataset.inlineSlot,old=editor.querySelector('[data-inline-preview="'+id+'"]');
 const file=field(slot,'file').files[0],selected=field(slot,'asset_id'),src=file?URL.createObjectURL(file):selected.selectedOptions[0]?.dataset.preview;
 if(urls.has(id)){URL.revokeObjectURL(urls.get(id));urls.delete(id)}
 if(!src){old?.remove();return}
 if(file)urls.set(id,src);
 const node=document.createElement('div');node.dataset.inlinePreview=id;node.contentEditable='false';node.className='visual-inline-preview';
 const img=document.createElement('img');img.src=src;img.alt=field(slot,'alt_text').value||'Inline image preview';img.draggable=false;
 const caption=document.createElement('span');caption.textContent=field(slot,'caption').value||'Inline image '+(Number(id)+1);
 const controls=document.createElement('div');controls.className='inline-preview-actions';controls.append(button('↑ Add text above','above'),button('↓ Add text below','below'),button('Edit image','edit'),button('Remove','remove'));node.append(img,caption,controls);
 if(old&&at===null){old.replaceWith(node)}else{
  old?.remove();const list=blocks(),position=Math.max(0,Math.min(list.length,Number(at??field(slot,'after').value)||0));
  let target=list[position-1];
  if(target){while(target.nextSibling&&(isPreview(target.nextSibling)||isEmptyCaret(target.nextSibling)))target=target.nextSibling;target.after(node)}
  else{let first=editor.firstChild;while(first&&(isPreview(first)||isEmptyCaret(first)))first=first.nextSibling;editor.insertBefore(node,first)}
 }
 // A contenteditable paragraph on both sides gives the caret somewhere legal
 // to land, even when an image is the first or last block.
 if(!node.previousElementSibling||isPreview(node.previousElementSibling))paragraphNear(node,true);
 if(!node.nextElementSibling||isPreview(node.nextElementSibling))paragraphNear(node,false);
 if(focus)paragraphNear(node,false,true);
}
function openSlot(slot,isNew=false){
 if(!dialog||typeof dialog.showModal!=='function')return;
 currentSlot=slot;adding=isNew;savedPosition=isNew?selectionPosition():positionBefore(editor.querySelector('[data-inline-preview="'+slot.dataset.inlineSlot+'"]'));
 if(isNew)field(slot,'after').value=String(Math.min(100,savedPosition));
 slots.forEach(s=>s.hidden=s!==slot);dialog.showModal();
}
editor.hidden=false;bar.hidden=false;raw.hidden=true;raw.required=false;
slots.forEach(slot=>{field(slot,'asset_id').addEventListener('change',()=>{if(field(slot,'asset_id').value)field(slot,'file').value=''});field(slot,'file').addEventListener('change',()=>{if(field(slot,'file').files.length)field(slot,'asset_id').value=''});preview(slot)});
if(dialog){
 dialog.querySelectorAll('[data-image-done]').forEach(b=>b.addEventListener('click',()=>dialog.close()));
 dialog.addEventListener('close',()=>{if(!currentSlot)return;preview(currentSlot,adding?savedPosition:null,adding);currentSlot=null;adding=false});
 dialog.addEventListener('keydown',e=>{if(e.key==='Enter'&&e.target.matches('input:not([type=file])'))e.preventDefault()});
}
if(insert)insert.addEventListener('click',()=>{const slot=slots.find(s=>!field(s,'asset_id').value&&!field(s,'file').files.length);if(!slot){alert('All four image slots are in use. Remove an image to insert another.');return}openSlot(slot,true)});
editor.addEventListener('click',e=>{
 const control=e.target.closest('[data-inline-action]'),node=control?.closest('[data-inline-preview]');if(!node)return;
 const slot=slots.find(s=>s.dataset.inlineSlot===node.dataset.inlinePreview);if(!slot)return;
 switch(control.dataset.inlineAction){
 case 'above':paragraphNear(node,true,true);break;
 case 'below':paragraphNear(node,false,true);break;
 case 'edit':openSlot(slot);break;
 case 'remove':{const p=paragraphNear(node,false);clear(slot);node.remove();focusParagraph(p);break;}
 }
});
editor.addEventListener('mousedown',e=>{if(e.target.closest('[data-inline-action]'))e.preventDefault()});
editor.addEventListener('input',dirty);
editor.addEventListener('paste',e=>{e.preventDefault();document.execCommand('insertText',false,e.clipboardData.getData('text/plain'));dirty()});
editor.addEventListener('drop',e=>{if(e.dataTransfer?.files.length)e.preventDefault()});
bar.addEventListener('mousedown',e=>{if(e.target.closest('button'))e.preventDefault()});
bar.addEventListener('click',e=>{const button=e.target.closest('button[data-command]');if(!button)return;editor.focus();let value=null;if(button.dataset.command==='createLink'){value=prompt('Enter an HTTPS or HTTP URL');if(!value||!/^https?:\/\//i.test(value))return;}document.execCommand(button.dataset.command,false,value);dirty()});
bar.addEventListener('change',e=>{if(e.target.dataset.command){editor.focus();document.execCommand(e.target.dataset.command,false,e.target.value);dirty()}});
function sync(validate=false){
 if(dialog?.open)return false;
 const clone=editor.cloneNode(true);
 clone.querySelectorAll('[data-inline-preview]').forEach(n=>n.remove());
 clone.querySelectorAll('[data-editor-caret]').forEach(n=>{if(isEmptyCaret(n))n.remove();else n.removeAttribute('data-editor-caret')});
 if(validate&&!clone.textContent.trim()){editor.focus();alert('Enter the news content.');return false}
 // Positions are measured using only the blocks that will be saved.
 const seen=new Set();let count=0;
 for(const n of editor.childNodes){if(isPreview(n)){const slot=slots.find(s=>s.dataset.inlineSlot===n.dataset.inlinePreview);if(slot){field(slot,'after').value=String(Math.min(100,count));seen.add(slot)}}else if(isBlock(n))count++}
 slots.forEach(slot=>{if(!seen.has(slot))clear(slot)});
 if(changed){raw.value=clone.innerHTML;format.value='html'}
 if(validate&&raw.value.length>20000){alert('Article exceeds the 20,000 character storage limit.');return false;}return true;
}
raw.form.addEventListener('submit',e=>{if(!sync(true))e.preventDefault()});
raw.form.addEventListener('draft:sync',()=>sync());
raw.form.addEventListener('draft:restore',()=>{editor.innerHTML=format.value==='html'?raw.value:'';if(format.value!=='html'){for(const text of raw.value.split(/\n\s*\n/)){const p=document.createElement('p');p.textContent=text;editor.append(p)}}changed=format.value==='html';slots.forEach(s=>preview(s));});
// Normalize Enter to real paragraphs and keep a usable writing position around images.
try{document.execCommand('defaultParagraphSeparator',false,'p')}catch{}
editor.addEventListener('keydown',e=>{if(e.key==='Enter'&&window.getSelection()?.anchorNode===editor){e.preventDefault();const p=document.createElement('p');p.append(document.createElement('br'));const pos=window.getSelection().anchorOffset;editor.insertBefore(p,editor.childNodes[pos]||null);focusParagraph(p);dirty()}});
})();