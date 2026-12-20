import {test,expect} from '@playwright/test';

for(const mode of ['light','dark']){
 test('footer icons are legible in '+mode,async({page})=>{
  await page.addInitScript(m=>localStorage.setItem('news-theme-choice-v2',m),mode);
  await page.goto('/');
  await expect(page.locator('html')).toHaveAttribute('data-reader-theme',mode);
  const icon=page.locator('.footer-social-icon[aria-label="Facebook"]');
  await expect(icon).toBeVisible();
  await expect(icon.locator('svg')).toBeVisible();
  const contrast=el=>{
   const s=getComputedStyle(el);
   const lum=v=>v.match(/[\d.]+/g).slice(0,3).map(x=>Number(x)/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4).reduce((a,x,i)=>a+x*[.2126,.7152,.0722][i],0);
   const f=lum(s.color),b=lum(s.backgroundColor);
   return (Math.max(f,b)+.05)/(Math.min(f,b)+.05);
  };
  expect(await icon.evaluate(contrast)).toBeGreaterThanOrEqual(4.5);
  await icon.hover();
  expect(await icon.evaluate(contrast)).toBeGreaterThanOrEqual(4.5);
 });
}

test('homepage headlines retain their viewport-bounded lead image',async({page})=>{
 for(const width of [375,768,1280]){
  await page.setViewportSize({width,height:700});
  await page.goto('/');
  await page.locator('main').evaluate(main=>{
   const section=document.createElement('section');
   section.className='headline-stack headline-image-stack';
   const anchor=document.createElement('a');anchor.className='headline-lead-picture';
   const image=document.createElement('img');image.width=400;image.height=800;image.className='news-thumbnail';anchor.append(image);section.append(anchor);
   main.prepend(section);
  });
  const frame=page.locator('.headline-lead-picture').first(),image=frame.locator('img');
  await expect(image).toHaveCSS('object-fit','cover');
  const bounds=await frame.evaluate(el=>({height:el.clientHeight,width:el.clientWidth,imageWidth:el.firstElementChild.clientWidth,imageHeight:el.firstElementChild.clientHeight,available:innerHeight-document.querySelector('.site-header').getBoundingClientRect().height-24}));
  expect(bounds.height).toBeLessThanOrEqual(Math.max(1,bounds.available)+2);
  expect(bounds.imageWidth).toBe(bounds.width);
  expect(bounds.imageHeight).toBe(bounds.height);
 }
});

// Tiny actual media payloads let the browser determine intrinsic dimensions, rather
// than asserting a CSS placeholder before a video or image has loaded.
const fixtures={
 'wide.gif':{type:'image/gif',base64:'R0lGODdheAAoAIEAAACAAAAAAAAAAAAAACwAAAAAeAAoAEAIcQABCBxIsKDBgwgTKlzIsKHDhxAjSpxIsaLFixgzatzIsaPHjyBDihxJsqTJkyhTqlzJsqXLlzBjypxJs6bNmzhz6tzJs6fPn0CDCh1KtKjRo0iTKl3KtKnTp1CjSp1KtarVq1izat3KtavXr2DDvgwIADs='},
 'portrait.png':{type:'image/png',base64:'iVBORw0KGgoAAAANSUhEUgAAAB4AAABaCAIAAAAgm3GPAAAAOUlEQVR4nO3MMQEAAAgDIDW50X0tsA8C0LUVMqlYrVar1Wq1Wq1Wq9VqtVqtVqvVarVarVar1Wr1d17fATQh7O+oAAAAAElFTkSuQmCC'},
 'square.png':{type:'image/png',base64:'iVBORw0KGgoAAAANSUhEUgAAACgAAAAoCAIAAAADnC86AAAALklEQVR4nO3NAQ0AAAgDoGtyoxvDzUEBKpMTfdOKxWKxWCwWi8VisVgsFot/xgt63ADQXK09JwAAAABJRU5ErkJggg=='},
 'video.webm':{type:'video/webm',base64:'GkXfo59ChoEBQveBAULygQRC84EIQoKEd2VibUKHgQJChYECGFOAZwEAAAAAAAIEEU2bdLpNu4tTq4QVSalmU6yBoU27i1OrhBZUrmtTrIHWTbuMU6uEElTDZ1OsggEjTbuMU6uEHFO7a1OsggHu7AEAAAAAAABZAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAVSalmsCrXsYMPQkBNgIxMYXZmNjEuNy4xMDNXQYxMYXZmNjEuNy4xMDNEiYhAj0AAAAAAABZUrmvIrgEAAAAAAAA/14EBc8WImqyExqcUSu2cgQAitZyDdW5kiIEAhoVWX1ZQOIOBASPjg4Q7msoA4JCwgUC6gTCagQJVsIRVuYEBElTDZ/tzc59jwIBnyJlFo4dFTkNPREVSRIeMTGF2ZjYxLjcuMTAzc3PWY8CLY8WImqyExqcUSu1nyKFFo4dFTkNPREVSRIeUTGF2YzYxLjE5LjEwMSBsaWJ2cHhnyKFFo4hEVVJBVElPTkSHkzAwOjAwOjAxLjAwMDAwMDAwMAAfQ7Z1xueBAKPBgQAAgJADAJ0BKkAAMAAARwiFhYiZhIgCAgJ1qgP4A/oCBzuBrVzMebkA/v1u8//hx9RhQf+HKf/SVLiKqv/SAAAcU7trkbuPs4EAt4r3gQHxggGj8IED'}
};
const ads=[
 {kind:'gif-home',slot:'home_top',file:'wide.gif',ratio:3},
 {kind:'gif-article',slot:'article_top',file:'wide.gif',ratio:3},
 {kind:'gif-category',slot:'category_top',file:'wide.gif',ratio:3},
 {kind:'portrait-image',format:'vertical-ad',slot:'home_vertical',file:'portrait.png',ratio:1/3},
 {kind:'square-image',format:'square-ad',slot:'spotlight_left',file:'square.png',ratio:1},
 {kind:'square-slot-portrait-image',format:'square-ad',slot:'spotlight_right',file:'portrait.png',ratio:1/3},
 {kind:'video-home',slot:'home_top',file:'video.webm',ratio:4/3,video:true},
 {kind:'video-article',slot:'article_top',file:'video.webm',ratio:4/3,video:true},
 {kind:'video-category',slot:'category_top',file:'video.webm',ratio:4/3,video:true},
 {kind:'vertical-video',format:'vertical-ad',slot:'category_vertical',file:'video.webm',ratio:4/3,video:true},
 {kind:'square-video',format:'square-ad',slot:'spotlight_right',file:'video.webm',ratio:4/3,video:true}
];
test('every ad placement preserves intrinsic image, GIF and video height',async({page})=>{
 await page.route('**/test-ad-fixtures/*',route=>{
  const fixture=fixtures[new URL(route.request().url()).pathname.split('/').at(-1)];
  return route.fulfill({contentType:fixture.type,body:Buffer.from(fixture.base64,'base64')});
 });
 for(const width of [320,768,1280]){
  await page.setViewportSize({width,height:760});
  await page.goto('/');
  await page.locator('main').evaluate((main,ads)=>{
   const section=document.createElement('section');section.dataset.adTestSection='';
   for(const ad of ads){
    const frame=document.createElement('aside');
    frame.className='ad-banner lead-ad '+(ad.format||'')+(ad.video?' video-ad':'');frame.dataset.adFixture=ad.kind;frame.dataset.adSlot=ad.slot;
    const link=document.createElement('a');link.href='https://example.test';
    const creative=document.createElement(ad.video?'video':'img');
    if(ad.video){creative.preload='metadata';creative.muted=true;creative.playsInline=true;}
    creative.src='/test-ad-fixtures/'+ad.file;
    link.append(creative);frame.append(link);section.append(frame);
   }
   main.prepend(section);
  },ads);
  await page.waitForFunction(()=>[...document.querySelectorAll('[data-ad-fixture] img,[data-ad-fixture] video')].every(el=>el.tagName==='VIDEO'?el.videoWidth>0:el.naturalWidth>0));
  const available=await page.locator('[data-ad-test-section]').evaluate(el=>el.clientWidth);
  for(const ad of ads){
   const frame=page.locator('[data-ad-fixture="'+ad.kind+'"]');
   const media=frame.locator(ad.video?'video':'img');
   const size=await media.boundingBox(),box=await frame.boundingBox();
   expect(size.width).toBeCloseTo(ad.format?Math.min(300,available):available,0);
   expect(Math.abs(size.width/size.height-ad.ratio)).toBeLessThan(.02);
   expect(Math.abs(box.height-size.height)).toBeLessThanOrEqual(1);
   await expect(media).toHaveCSS('object-fit','contain');
   await expect(media).toHaveCSS('max-height','none');
   if(ad.video)await expect(media).not.toHaveAttribute('controls','');
   if(width===1280&&!ad.format)expect(size.height).toBeGreaterThan(100);
  }
 }
});
