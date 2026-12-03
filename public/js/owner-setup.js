document.querySelectorAll('[data-password-method]').forEach(select=>{
 const root=select.closest('fieldset');
 const panel=root.querySelector('[data-manual-password]');
 function update(){
  const manual=select.value==='manual';
  panel.hidden=!manual;
  panel.querySelectorAll('input').forEach(input=>{input.disabled=!manual;input.required=manual;if(!manual)input.value='';});
 }
 select.addEventListener('change',update);update();
});