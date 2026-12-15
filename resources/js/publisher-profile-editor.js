import {Editor} from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';

const commands={bold:'toggleBold',italic:'toggleItalic',underline:'toggleUnderline',strike:'toggleStrike',bulletList:'toggleBulletList',orderedList:'toggleOrderedList',blockquote:'toggleBlockquote',horizontalRule:'setHorizontalRule',undo:'undo',redo:'redo'};
const states=['bold','italic','underline','strike','bulletList','orderedList','blockquote','link'];
for(const field of document.querySelectorAll('[data-publisher-rich-field]')){
 const source=field.querySelector('[data-rich-source]'),format=field.querySelector('[data-rich-format]'),host=field.querySelector('[data-rich-host]'),toolbar=field.querySelector('[data-rich-toolbar]'),status=field.querySelector('[data-rich-status]'),style=field.querySelector('[data-rich-block]');
 const original=source.value,originalFormat=format.value;
 try{
  let baseline=null;
  const sync=editor=>{
   const html=editor.isEmpty?'':editor.getHTML();
   if(html===baseline){source.value=original;format.value=originalFormat;}
   else{source.value=html;format.value='html';}
   const length=Array.from(source.value).length,valid=length<=source.maxLength;
   status.textContent=valid?'':'Content is too long ('+length+' / '+source.maxLength+' characters including formatting).';
   return valid;
  };
  const editor=new Editor({element:host,extensions:[StarterKit.configure({heading:{levels:[2,3,4]},link:{openOnClick:false,autolink:true,protocols:['http','https']},trailingNode:false})],content:field.querySelector('[data-rich-initial]').innerHTML,editorProps:{attributes:{role:'textbox','aria-multiline':'true','aria-labelledby':field.dataset.publisherRichField+'-label',lang:field.dataset.language}},onUpdate:({editor})=>sync(editor)});
  baseline=editor.isEmpty?'':editor.getHTML();
  function refresh(){
   for(const button of toolbar.querySelectorAll('[data-rich-command]')){
    const key=button.dataset.richCommand;
    if(states.includes(key))button.setAttribute('aria-pressed',String(editor.isActive(key)));
    if(key==='undo'||key==='redo')button.disabled=!editor.can()[key]();
   }
   style.value=[2,3,4].map(level=>'h'+level).find((h)=>editor.isActive('heading',{level:Number(h[1])}))||'p';
  }
  editor.on('transaction',refresh);
  toolbar.addEventListener('mousedown',e=>{if(e.target.closest('button'))e.preventDefault()});
  toolbar.addEventListener('click',e=>{
   const key=e.target.closest('[data-rich-command]')?.dataset.richCommand;
   if(commands[key])editor.chain().focus()[commands[key]]().run();
   else if(key==='clear')editor.chain().focus().unsetAllMarks().clearNodes().run();
   else if(key==='unlink')editor.chain().focus().extendMarkRange('link').unsetLink().run();
   else if(key==='link'){
    const href=prompt('Enter an HTTP or HTTPS URL',editor.getAttributes('link').href||'');
    if(href===null)return;
    try{const url=new URL(href);if(!['https:','http:'].includes(url.protocol))throw Error();editor.chain().focus().extendMarkRange('link').setLink({href:url.href}).run();}
    catch{status.textContent='Enter a valid HTTP or HTTPS URL.';}
   }
  });
  style.addEventListener('change',()=>{const value=style.value;if(value==='p')editor.chain().focus().setParagraph().run();else editor.chain().focus().setHeading({level:Number(value[1])}).run()});
  source.form.addEventListener('submit',e=>{if(!sync(editor)){e.preventDefault();host.scrollIntoView({block:'center'});editor.commands.focus();}});
  host.hidden=false;toolbar.hidden=false;source.hidden=true;refresh();
 }catch(error){source.hidden=false;host.hidden=true;toolbar.hidden=true;status.textContent='Rich-text editor unavailable. You can edit the original text below.';}
}
