import {Editor,Node} from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
const host=document.getElementById('visual-body'),raw=document.getElementById('body'),format=document.getElementById('body-format'),bar=document.getElementById('visual-toolbar'),media=document.getElementById('structured-media');
if(host&&raw&&format&&bar){
 const form=raw.form,dialog=document.getElementById('editor-image-dialog'),by=id=>document.getElementById(id),asset=by('editor-asset');
 const lookup=id=>Array.from(asset?.options??[]).find(o=>o.value===String(id));
 const NewsPhoto=Node.create({name:'newsPhoto',group:'block',atom:true,selectable:true,draggable:true,
  addAttributes(){return {assetId:{default:null},caption:{default:''},captionEn:{default:''},src:{default:''},alt:{default:''}}},
  parseHTML(){return [{tag:'figure[data-news-photo]',getAttrs:el=>{const id=el.getAttribute('data-asset-id');if(!lookup(id))return false;return {assetId:Number(id),caption:el.getAttribute('data-caption')||'',captionEn:el.getAttribute('data-caption-en')||'',src:lookup(id).dataset.preview||'',alt:lookup(id).dataset.alt||''}}}]},
  renderHTML({node}){const a=node.attrs;return ['figure',{'data-news-photo':'1','data-asset-id':a.assetId},['img',{src:a.src,alt:a.alt}],['figcaption',{},a.caption||a.captionEn||'News image']]},
  addNodeView(){return ({node,getPos,editor})=>{const dom=document.createElement('figure');dom.className='structured-photo';dom.contentEditable='false';const img=document.createElement('img'),cap=document.createElement('figcaption'),tools=document.createElement('div');tools.className='inline-preview-actions';
   const render=n=>{img.src=n.attrs.src;img.alt=n.attrs.alt;cap.textContent=n.attrs.caption||n.attrs.captionEn||'News image'};render(node);
   for(const [label,action] of [['Text above','above'],['Text below','below'],['Edit captions','edit'],['Remove','remove']]){const b=document.createElement('button');b.type='button';b.textContent=label;b.addEventListener('mousedown',e=>e.preventDefault());b.addEventListener('click',()=>{const p=getPos();if(typeof p!=='number')return;if(action==='remove'){editor.chain().focus().deleteRange({from:p,to:p+1}).run();return}if(action==='edit'){openImage(p);return}const at=action==='above'?p:p+1;editor.chain().insertContentAt(at,{type:'paragraph'}).setTextSelection(at+1).focus().run()});tools.append(b)}
   dom.append(img,cap,tools);return {dom,update(n){if(n.type.name!=='newsPhoto')return false;render(n);return true},stopEvent:e=>!!e.target.closest('button')};
  }}
 });
 const attributes=m=>({assetId:Number(m.asset_id),caption:m.caption||'',captionEn:m.caption_en||'',src:lookup(m.asset_id)?.dataset.preview||'',alt:lookup(m.asset_id)?.dataset.alt||''});
 let restoring=true,originalHtml=null,originalBody=raw.value,originalFormat=format.value,pasting=false;
 const editor=new Editor({element:host,extensions:[StarterKit.configure({heading:{levels:[2,3,4]},link:{openOnClick:false,autolink:true,protocols:['http','https']},trailingNode:false}),NewsPhoto],content:document.getElementById('editor-source').innerHTML,editorProps:{handlePaste:(view,event)=>handlePaste(event),attributes:{role:'textbox','aria-multiline':'true','aria-label':'News content'}},onUpdate:()=>{if(restoring)return;sync();form.dispatchEvent(new Event('input',{bubbles:true}))}});

 // Browser-side clipboard import. Remote files must be readable by the browser;
 // never send arbitrary URLs to the application server.
 async function uploadPasted(file,alt=''){
  if(!asset||!media)throw Error('Your account cannot upload inline images.');
  if(!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>5*1024*1024||!file.size)throw Error('Pasted images must be JPEG, PNG or WebP and at most 5 MB each.');
  const data=new FormData();data.append('image',file,'clipboard-'+Date.now()+'.'+({'image/jpeg':'jpg','image/png':'png','image/webp':'webp'}[file.type]));data.append('alt_text',alt.slice(0,255));
  const response=await fetch(form.dataset.uploadUrl,{method:'POST',headers:{'X-CSRF-TOKEN':form.querySelector('[name=_token]').value,Accept:'application/json'},credentials:'same-origin',body:data,signal:AbortSignal.timeout(60000)});
  if(!response.ok||response.redirected)throw Error('Image upload failed. Check your session, storage and file size.');
  const a=await response.json();if(!a.id||!a.url)throw Error('Image upload returned an invalid response.');
  const option=new Option(a.name,a.id);option.dataset.preview=a.url;option.dataset.alt=a.alt_text||'';asset.append(option);return a.id;
 }
 async function clipboardBlob(src){
  if(!/^(https?:\/\/|data:image\/(?:jpeg|png|webp);base64,|blob:)/i.test(src))throw Error('This image cannot be read from the clipboard. Copy the image itself or upload its file.');
  let response;try{response=await fetch(src,{credentials:'omit',referrerPolicy:'no-referrer',signal:AbortSignal.timeout(15000)})}catch{throw Error('The source website blocks image copying. Copy the image itself or upload the downloaded file. Nothing was inserted.')}
  if(!response.ok)throw Error('A pasted image could not be downloaded. Copy the image itself or upload its file.');
  const blob=await response.blob();return blob;
 }
 function handlePaste(event){
  if(pasting){event.preventDefault();return true}
  const data=event.clipboardData;if(!data)return false;
  const plain=data.getData('text/plain'),html=data.getData('text/html'),files=Array.from(data.items||[]).filter(i=>i.kind==='file'&&i.type.startsWith('image/')).map(i=>i.getAsFile()).filter(Boolean);
  const template=document.createElement('template');template.innerHTML=html;
  const root=template.content;
  const images=Array.from(root.querySelectorAll('img'));
  if(!images.length&&!files.length)return false; // ProseMirror handles rich text, links and normal text paste.
  event.preventDefault();
  if(!asset||!media){by('editor-help').textContent='Your account cannot upload inline images. Ask a publisher to add them.';return true}
  if(images.length>20||files.length>20){by('editor-help').textContent='Paste at most 20 images at a time.';return true}
  if(images.some(img=>img.closest('li,blockquote,table,pre')||(img.closest('figure')?.querySelectorAll('img').length??0)>1)){by('editor-help').textContent='Images inside lists, quotes or tables cannot retain their exact position. Paste those images separately.';return true}
  const selection=editor.state.selection;
  if(selection.$from.depth>1||selection.$to.depth>1){by('editor-help').textContent='Place the cursor in a normal article paragraph before pasting images.';return true}
  pasting=true;editor.setEditable(false,false);form.dataset.editorBusy='true';by('editor-help').textContent='Importing pasted images into the publisher media library…';
  (async()=>{
   const makePhoto=(id,caption)=>{const figure=document.createElement('figure');figure.dataset.newsPhoto='1';figure.dataset.assetId=String(id);figure.dataset.caption=caption.slice(0,255);return figure};
   // Remove executable and embedded content, and never accept forged internal photo nodes.
   root.querySelectorAll('script,style,iframe,object,embed,svg,math,form,video,audio,link,meta,figure[data-news-photo]').forEach(n=>n.remove());
   if(images.length){
    for(const [i,img] of images.entries()){
     if(!root.contains(img))throw Error('An unsupported image container was copied.');
     const alt=img.getAttribute('alt')||'',parentFigure=img.closest('figure'),caption=parentFigure?.querySelector('figcaption')?.textContent||'';
     const src=img.getAttribute('src')||'';
     const file=images.length===1&&files.length===1?files[0]:await clipboardBlob(src);
     const id=await uploadPasted(file,alt),photo=makePhoto(id,caption);
     // Split the enclosing block at the image, preserving preceding/following markup.
     const target=parentFigure||img;
     let top=target;while(top.parentNode&&top.parentNode!==root)top=top.parentNode;
     if(top!==target){
      const before=document.createRange(),after=document.createRange();
      before.selectNodeContents(top);before.setEndBefore(target);after.selectNodeContents(top);after.setStartAfter(target);
      // Move nodes rather than cloning other pending image references.
      const tail=after.extractContents(),head=before.extractContents();
      const left=top.cloneNode(false),right=top.cloneNode(false);left.append(head);right.append(tail);
      const meaningful=n=>n.textContent.trim()||n.querySelector('img,figure,hr,br');
      top.replaceWith(...(meaningful(left)?[left]:[]),photo,...(meaningful(right)?[right]:[]));
     }else target.replaceWith(photo);
    }
   }else{
    root.replaceChildren();const text=plain;if(text){const p=document.createElement('p');p.textContent=text;root.append(p)}
    for(const file of files)root.append(makePhoto(await uploadPasted(file),''));
   }
   // Normalize top-level wrappers so photo nodes remain block-level.
   root.querySelectorAll('figure[data-news-photo]').forEach(n=>{if(n.parentNode!==root)throw Error('Unsupported nested image layout. Paste images separately.')});
   const holder=document.createElement('div');holder.append(root);
   editor.chain().setTextSelection({from:selection.from,to:selection.to}).insertContent(holder.innerHTML).run();
   sync();form.dispatchEvent(new Event('input',{bubbles:true}));by('editor-help').textContent='Pasted text and images imported. Review formatting and image credits before saving.';
  })().catch(e=>{by('editor-help').textContent=e.message+' Uploaded files, if any, remain in the media library.'}).finally(()=>{pasting=false;delete form.dataset.editorBusy;editor.setEditable(true,false);editor.commands.focus()});
  return true;
 }
 function restoreImages(){if(!media)return;let rows=[];try{rows=JSON.parse(media.value)||[]}catch{};const positions=[0];let pos=0;editor.state.doc.forEach(n=>{pos+=n.nodeSize;positions.push(pos)});for(const m of [...rows].reverse()){if(!lookup(m.asset_id))continue;const at=positions[Math.max(0,Math.min(positions.length-1,Number(m.after)||0))];editor.commands.insertContentAt(at,{type:'newsPhoto',attrs:attributes(m)},{updateSelection:false})}}
 function sync(){const doc=editor.getJSON(),rows=[],texts=[];let count=0;for(const n of doc.content||[]){if(n.type==='newsPhoto'){rows.push({asset_id:n.attrs.assetId,after:count,caption:n.attrs.caption,caption_en:n.attrs.captionEn});continue}texts.push(n);count++}let nested=false;const check=n=>{if(n.type==='newsPhoto')nested=true;(n.content||[]).forEach(check)};texts.forEach(check);if(nested){by('editor-help').textContent='Move images outside lists or quotes before saving.';return false}const textDoc=editor.schema.nodeFromJSON({type:'doc',content:texts.length?texts:[{type:'paragraph'}]});// Serialize with a detached ProseMirror document using the schema
 const holder=document.createElement('div');holder.append(DOMSerializer.fromSchema(editor.schema).serializeFragment(textDoc.content));const html=holder.innerHTML;if(originalHtml!==null&&html===originalHtml){raw.value=originalBody;format.value=originalFormat}else{raw.value=html;format.value='html'};if(media)media.value=JSON.stringify(rows);return true}
 let editPos=null,insertPos=null,uploading=false;
 const uploaded=new Map();
 function openImage(position=null){
  if(!dialog||form.dataset.editorBusy)return;
  editPos=position;
  const selection=editor.state.selection.$from;
  insertPos=selection.depth?selection.after(1):selection.pos;
  const node=position===null?null:editor.state.doc.nodeAt(position);
  asset.multiple=!node;
  by('editor-upload').multiple=!node;
  for(const option of asset.options)option.selected=option.value===String(node?.attrs.assetId??'');
  if(!node)asset.selectedIndex=-1;
  by('editor-image-title').textContent=node?'Edit image':'Insert images';
  by('editor-image-confirm').textContent=node?'Save image':'Insert images';
  by('editor-upload').value='';
  uploaded.clear();
  by('editor-caption').value=node?.attrs.caption||'';
  by('editor-caption-en').value=node?.attrs.captionEn||'';
  by('editor-alt').value='';
  by('editor-credit').value='';
  by('editor-image-error').textContent='';
  asset.dispatchEvent(new Event('change',{bubbles:true}));
  dialog.showModal();
  dialog.dispatchEvent(new Event('editor-media:open'));
 }
 if(dialog){
  const input=by('editor-upload');
  const confirm=by('editor-image-confirm');
  const cancel=dialog.querySelector('[data-image-cancel]');
  const fields=dialog.querySelector('.form-grid');
  const status=by('editor-image-error');
  by('insert-inline-image')?.addEventListener('click',()=>openImage());
  cancel.addEventListener('click',()=>dialog.close());
  dialog.addEventListener('cancel',event=>{if(uploading)event.preventDefault();});
  input.addEventListener('change',()=>uploaded.clear());
  confirm.addEventListener('click',async()=>{
   if(uploading)return;
   const files=Array.from(input.files);
   let ids=Array.from(asset.selectedOptions,option=>option.value).filter(Boolean);
   if(editPos!==null&&files.length)ids=[];
   if(!files.length&&!ids.length){status.textContent='Choose or upload an image.';return;}
   if(files.length>20){status.textContent='Choose up to 20 files at a time.';return;}
   if(files.some(file=>!['image/jpeg','image/png','image/webp'].includes(file.type)||!file.size||file.size>5*1024*1024)){
    status.textContent='Each file must be a JPEG, PNG or WebP image up to 5 MB.';return;
   }
   uploading=true;
   form.dataset.editorBusy='true';
   cancel.disabled=true;
   fields.inert=true;
   try{
    for(const [index,file] of files.entries()){
     status.textContent='Uploading image '+(index+1)+' of '+files.length+'…';
     if(!uploaded.has(file)){
      const data=new FormData();
      data.append('image',file);
      data.append('credit',by('editor-credit').value);
      data.append('alt_text',by('editor-alt').value);
      const response=await fetch(form.dataset.uploadUrl,{method:'POST',headers:{'X-CSRF-TOKEN':form.querySelector('[name=_token]').value,Accept:'application/json'},body:data,signal:typeof AbortSignal.timeout==='function'?AbortSignal.timeout(60000):undefined});
      if(!response.ok||response.redirected)throw Error('Upload failed for '+file.name+'. Check your session and try again.');
      const image=await response.json();
      if(!image.id||!image.url)throw Error('The upload did not return an image.');
      const option=new Option(image.name,image.id);
      option.dataset.preview=image.url;
      option.dataset.alt=image.alt_text||'';
      asset.append(option);
      uploaded.set(file,option.value);
     }
     ids.push(uploaded.get(file));
    }
    const photos=ids.map(id=>({type:'newsPhoto',attrs:attributes({asset_id:id,caption:by('editor-caption').value,caption_en:by('editor-caption-en').value})}));
    if(editPos!==null)editor.view.dispatch(editor.state.tr.setNodeMarkup(editPos,undefined,photos[0].attrs));
    else if(!editor.commands.insertContentAt(insertPos,[...photos,{type:'paragraph'}]))throw Error('Unable to insert images at this position.');
    dialog.close();
    editor.commands.focus();
    sync();
    form.dispatchEvent(new Event('input',{bubbles:true}));
   }catch(error){
    status.textContent=error.message;
   }finally{
    uploading=false;
    delete form.dataset.editorBusy;
    cancel.disabled=false;
    fields.inert=false;
    if(dialog.open)confirm.focus();
   }
  });
 }
 const commands={bold:'toggleBold',italic:'toggleItalic',underline:'toggleUnderline',insertUnorderedList:'toggleBulletList',insertOrderedList:'toggleOrderedList',undo:'undo',redo:'redo'};
 bar.addEventListener('mousedown',e=>{if(e.target.closest('button'))e.preventDefault()});
 bar.addEventListener('click',e=>{const key=e.target.closest('[data-command]')?.dataset.command;if(commands[key])editor.chain().focus()[commands[key]]().run();if(key==='createLink'){const href=prompt('Enter an HTTP or HTTPS URL');if(href&&/^https?:\/\//i.test(href))editor.chain().focus().setLink({href}).run()}});
 bar.addEventListener('change',e=>{if(e.target.dataset.command!=='formatBlock')return;const val=e.target.value;if(val==='p')editor.chain().focus().setParagraph().run();else if(val==='blockquote')editor.chain().focus().toggleBlockquote().run();else editor.chain().focus().toggleHeading({level:Number(val[1])}).run()});
 // Initialize without losing the original submitted format if the bundle is unavailable.
 restoreImages();const initial=raw.value;sync();originalHtml=raw.value;raw.value=originalBody;format.value=originalFormat;restoring=false;host.hidden=false;bar.hidden=false;raw.hidden=true;raw.required=false;form.dataset.editorReady='tiptap';by('editor-engine').textContent='Tiptap · Structured editor';by('editor-engine').classList.add('ready');by('editor-help').textContent='Paste rich text, links and supported images directly. Drag images to reorder; review formatting before saving.';
 form.addEventListener('submit',e=>{if(dialog?.open){e.preventDefault();return}if(pasting||uploading){e.preventDefault();alert('Wait until the images finish uploading.');return}if(!sync()){e.preventDefault();alert('Move images outside lists or quotes before saving.')}});
 form.addEventListener('draft:sync',()=>sync());
 form.addEventListener('draft:restore',()=>{if(pasting||uploading)return;restoring=true;const m=media?.value;editor.commands.setContent(format.value==='html'?raw.value:{type:'doc',content:raw.value.split(/\n\s*\n/).map(t=>({type:'paragraph',content:t?[{type:'text',text:t}]:[]}))},{emitUpdate:false});if(media)media.value=m;restoreImages();restoring=false;sync()});
}
import {DOMSerializer} from '@tiptap/pm/model';

import './publisher-profile-editor.js';
