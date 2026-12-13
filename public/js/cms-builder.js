(()=>{'use strict';
const form=document.querySelector('[data-cms-builder]');
const template=document.getElementById('cms-block-template');
if(!form||!template)return;
const blocks=form.querySelector('[data-cms-blocks]');
const preview=form.querySelector('[data-cms-preview]');
const render=()=>{
 if(!preview)return;
 preview.replaceChildren();
 const title=document.createElement('h2');title.textContent=form.querySelector('[name="title"]').value||'Page title';preview.append(title);
 const summary=document.createElement('p');summary.textContent=form.querySelector('[name="summary"]').value;preview.append(summary);
 for(const block of blocks.children){
  const field=key=>block.querySelector('[data-field="'+key+'"]')?.value||'';
  const section=document.createElement('section');section.className='cms-preview-block cms-preview-'+field('type');
  if(field('heading')){const heading=document.createElement('h3');heading.textContent=field('heading');section.append(heading);}
  if(field('type')==='image'){
   const id=field('asset_id');
   if(/^[1-9]\d*$/.test(id)){const image=document.createElement('img');image.src='/newsroom/media/'+id+'/image?preview=160';image.alt=field('label');image.loading='lazy';section.append(image);}
   else{const placeholder=document.createElement('p');placeholder.textContent='Select an image';section.append(placeholder);}
  }
  if(field('text')){const body=document.createElement('p');body.textContent=field('text');section.append(body);}
  if(field('type')==='cta'){const label=document.createElement('span');label.className='cms-preview-cta-label';label.textContent=field('label')||'Learn more';section.append(label);}
  preview.append(section);
 }
};
const renumber=()=>{
 Array.from(blocks.children).forEach((block,i)=>block.querySelectorAll('[data-field]').forEach(input=>{input.name='blocks['+i+']['+input.dataset.field+']';}));
 render();
};
form.addEventListener('input',render);
form.addEventListener('change',render);
render();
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