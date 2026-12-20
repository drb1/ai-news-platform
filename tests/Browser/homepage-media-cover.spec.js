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



test('video ads match GIF banner geometry without player chrome on narrow and wide screens',async({page})=>{
 for(const width of [320,768,1280]){
  await page.setViewportSize({width,height:760});
  await page.goto('/');
  await page.locator('main').evaluate(main=>{
   const makeAd=(kind,format='',video=false)=>{
    const ad=document.createElement('aside');ad.className='ad-banner '+format+(video?' video-ad':'');ad.dataset.adFixture=kind;ad.dataset.adSlot='home_top';
    const link=document.createElement('a');link.href='https://example.test';
    const creative=document.createElement(video?'video':'img');
    if(!video){creative.width=1200;creative.height=100;}
    link.append(creative);ad.append(link);return ad;
   };
   const vertical=makeAd('portrait','vertical-ad');
   const gif=makeAd('gif');
   const banner=makeAd('video','',true);
   const square=makeAd('square-video','square-ad',true);
   const portraitVideo=makeAd('portrait-video','vertical-ad',true);
   main.prepend(vertical,gif,banner,square,portraitVideo);
  });
  const gif=page.locator('[data-ad-fixture="gif"] img');
  const video=page.locator('[data-ad-fixture="video"] video');
  const gifSize=await gif.boundingBox(),videoSize=await video.boundingBox();
  expect(videoSize.width).toBeCloseTo(gifSize.width,0);
  expect(videoSize.height).toBeCloseTo(gifSize.height,0);
  expect(videoSize.height).toBeLessThanOrEqual(100);
  await expect(video).toHaveCSS('object-fit','cover');
  await expect(video).not.toHaveAttribute('controls','');
  const videoFrame=await page.locator('[data-ad-fixture="video"]').boundingBox();
  expect(videoFrame.height).toBeCloseTo(videoSize.height,0);
  const portrait=page.locator('[data-ad-fixture="portrait"] a');
  await expect(portrait.locator('img')).toHaveCSS('object-fit','contain');
  const size=await portrait.boundingBox();expect(size.width).toBeLessThanOrEqual(300);expect(Math.abs(size.height/size.width-2)).toBeLessThan(.02);
  const square=await page.locator('[data-ad-fixture="square-video"] video').boundingBox();
  expect(square.width).toBeLessThanOrEqual(300);expect(Math.abs(square.height/square.width-1)).toBeLessThan(.02);
  const verticalSize=await page.locator('[data-ad-fixture="portrait-video"] video').boundingBox();
  expect(verticalSize.width).toBeLessThanOrEqual(300);expect(Math.abs(verticalSize.height/verticalSize.width-2)).toBeLessThan(.02);
 }
});
