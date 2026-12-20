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

test('homepage banners cover the viewport-bounded frame without stretching',async({page})=>{
 for(const width of [375,768,1280]){
  await page.setViewportSize({width,height:700});
  await page.goto('/');
  // Exercise the shared CSS against a portrait lead and a square advertising creative.
  await page.locator('main').evaluate(main=>{
   const section=document.createElement('section');
   section.className='headline-stack headline-image-stack';
   const anchor=document.createElement('a');anchor.className='headline-lead-picture';
   const image=document.createElement('img');image.width=400;image.height=800;image.className='news-thumbnail';anchor.append(image);section.append(anchor);
   const ad=document.createElement('aside');ad.className='ad-banner';ad.dataset.adSlot='home_top';
   const link=document.createElement('a');const creative=document.createElement('img');creative.width=400;creative.height=400;link.append(creative);ad.append(link);section.append(ad);
   main.prepend(section);
  });
  const frame=page.locator('.headline-lead-picture').first(),image=frame.locator('img');
  await expect(image).toHaveCSS('object-fit','cover');
  const bounds=await frame.evaluate(el=>({height:el.clientHeight,width:el.clientWidth,imageWidth:el.firstElementChild.clientWidth,imageHeight:el.firstElementChild.clientHeight,available:innerHeight-document.querySelector('.site-header').getBoundingClientRect().height-24}));
  expect(bounds.height).toBeLessThanOrEqual(Math.max(1,bounds.available)+2);
  expect(bounds.imageWidth).toBe(bounds.width);
  expect(bounds.imageHeight).toBe(bounds.height);
  await expect(page.locator('.ad-banner[data-ad-slot="home_top"] img').first()).toHaveCSS('object-fit','cover');
 }
});



test('portrait and video ads preserve creative proportions on narrow and wide screens',async({page})=>{
 for(const width of [320,768,1280]){
  await page.setViewportSize({width,height:760});
  await page.goto('/');
  await page.locator('main').evaluate(main=>{
   const portrait=document.createElement('aside');portrait.className='ad-banner vertical-ad';portrait.dataset.adFixture='portrait';
   const anchor=document.createElement('a'),img=document.createElement('img');img.width=300;img.height=600;anchor.append(img);portrait.append(anchor);
   const landscape=document.createElement('aside');landscape.className='ad-banner video-ad';landscape.dataset.adFixture='video';
   const video=document.createElement('video');video.controls=true;landscape.append(video);
   const portraitVideo=document.createElement('aside');portraitVideo.className='ad-banner vertical-ad video-ad';portraitVideo.dataset.adFixture='portrait-video';
   portraitVideo.append(document.createElement('video'));main.prepend(portrait,landscape,portraitVideo);
  });
  const portrait=page.locator('[data-ad-fixture="portrait"] a');
  await expect(portrait.locator('img')).toHaveCSS('object-fit','contain');
  const size=await portrait.boundingBox();expect(size.width).toBeLessThanOrEqual(300);expect(Math.abs(size.height/size.width-2)).toBeLessThan(.02);
  const landscape=page.locator('[data-ad-fixture="video"] video');
  const landscapeSize=await landscape.boundingBox();expect(landscapeSize.width).toBeLessThanOrEqual(Math.min(640,width));expect(Math.abs(landscapeSize.width/landscapeSize.height-16/9)).toBeLessThan(.02);
  const vertical=page.locator('[data-ad-fixture="portrait-video"] video');
  const verticalSize=await vertical.boundingBox();expect(verticalSize.width).toBeLessThanOrEqual(300);expect(Math.abs(verticalSize.height/verticalSize.width-2)).toBeLessThan(.02);
 }
});
