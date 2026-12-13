(()=>{'use strict';
const form=document.querySelector('[data-cms-builder]');
const template=document.getElementById('cms-block-template');
if(!form||!template)return;
const blocks=form.querySelector('[data-cms-blocks]');
const renumber=()=>Array.from(blocks.children).forEach((block,i)=>{
 block.querySelectorAll('[data-field]').forEach(input=>{input.name='blocks['+i+']['+input.dataset.field+']';});
});
form.addEventListener('click',event=>{
 const button=event.target.closest('button');if(!button)return;
 if(button.hasAttribute('data-cms-add')){
  if(blocks.children.length>=24)return;
  blocks.append(template.content.cloneNode(true));renumber();blocks.lastElementChild.querySelector('select')?.focus();return;
 }
 const block=button.closest('[data-cms-block]');if(!block)return;
 if(button.hasAttribute('data-cms-remove')){block.remove();renumber();return;}
 if(button.dataset.cmsMove==='up'&&block.previousElementSibling)blocks.insertBefore(block,block.previousElementSibling);
 if(button.dataset.cmsMove==='down'&&block.nextElementSibling)blocks.insertBefore(block.nextElementSibling,block);
 renumber();
});
form.addEventListener('submit',renumber);
})();