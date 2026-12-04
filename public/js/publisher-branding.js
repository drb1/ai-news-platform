document.querySelectorAll('[data-branding-fields]').forEach(group=>{
 const preview=group.querySelector('[data-brand-preview]');
 const ink=hex=>{const rgb=[1,3,5].map(i=>parseInt(hex.slice(i,i+2),16)/255).map(v=>v<=.04045?v/12.92:Math.pow((v+.055)/1.055,2.4));return .2126*rgb[0]+.7152*rgb[1]+.0722*rgb[2]>.179?'#000000':'#ffffff';};
 group.querySelectorAll('.branding-color-input').forEach((wrap,i)=>{
  const picker=wrap.querySelector('[data-color-picker]'),code=wrap.querySelector('[data-color-code]'),key=i?'secondary':'primary';
  const apply=()=>{if(!/^#[0-9a-f]{6}$/i.test(code.value))return;picker.value=code.value;preview.style.setProperty('--preview-'+key,code.value);preview.style.setProperty('--preview-'+key+'-ink',ink(code.value));};
  picker.addEventListener('input',()=>{code.value=picker.value;apply();});code.addEventListener('input',apply);
 });
 let url=null;const file=group.querySelector('[data-brand-logo]'),image=group.querySelector('[data-brand-image]');
 file.addEventListener('change',()=>{if(url)URL.revokeObjectURL(url);url=null;image.hidden=true;image.removeAttribute('src');const chosen=file.files?.[0];if(chosen&&['image/png','image/jpeg','image/webp'].includes(chosen.type)){url=URL.createObjectURL(chosen);image.src=url;image.hidden=false;}});
});
