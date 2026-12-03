import {test,expect} from '@playwright/test';

test('uploaded masthead logos retain proportions and compact header height',async({page})=>{
 await page.goto('/');
 const brand=page.locator('.lead-masthead .center-brand');
 await expect(brand).toBeVisible();
 for(const [width,height] of [[400,400],[800,200],[200,800]]){
  const sizes=await brand.evaluate(async(el,{width,height})=>{
   const img=document.createElement('img');
   img.className='tenant-masthead-logo';
   img.alt='Test publisher';
   img.src='data:image/svg+xml,'+encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="'+width+'" height="'+height+'"><rect width="100%" height="100%" fill="navy"/></svg>');
   el.replaceChildren(img);
   await img.decode();
   const r=img.getBoundingClientRect();
   const h=el.closest('.lead-masthead').getBoundingClientRect();
   const cap=innerWidth<=600?54:innerWidth<=900?64:76;
   return {width:r.width,height:r.height,header:h.height,cap,ratio:Math.abs(r.width/r.height-width/height)};
  },{width,height});
  expect(sizes.height).toBeLessThanOrEqual(sizes.cap+1);
  expect(sizes.height).toBeGreaterThan(0);
  expect(sizes.header).toBeLessThanOrEqual(100);
  expect(sizes.ratio).toBeLessThan(.06);
 }
});
