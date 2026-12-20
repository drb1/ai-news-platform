import {test,expect} from '@playwright/test';

test('top banners scroll normally and the viewport-fitted portrait video stays in place',async({page})=>{
 await page.setViewportSize({width:1280,height:800});
 await page.emulateMedia({reducedMotion:'no-preference'});
 // Hold video bytes until the first-paint geometry has been measured.
 let releaseVideo;const videoGate=new Promise(resolve=>releaseVideo=resolve);
 await page.route('**/advertisements/*/image',async route=>{
  if(route.request().resourceType()==='media')await videoGate;
  await route.continue();
 });
 await page.goto('http://sticky-ads.localhost:8000/en/news/sticky-article',{waitUntil:'domcontentloaded'});
 const top=page.locator('article.article-page > [data-ad-slot="article_top"]'),vertical=page.locator('[data-article-vertical-ads]');
 const image=top.first().locator('img'),video=vertical.locator('video');
 await expect(image).toBeVisible();
 await expect(video).toBeVisible();
 await expect.poll(()=>image.evaluate(el=>el.naturalWidth)).toBe(120);
 await expect(top).toHaveCount(4);
 await expect(video).toHaveAttribute('width','40');
 await expect(video).toHaveAttribute('height','120');
 await expect.poll(()=>video.evaluate(el=>el.videoWidth)).toBe(0);
 const firstPaint=await page.locator('.article-page').evaluate(el=>el.getBoundingClientRect().width);
 releaseVideo();
 await expect.poll(()=>video.evaluate(el=>el.videoWidth)).toBe(40);
 expect(Math.abs(await page.locator('.article-page').evaluate(el=>el.getBoundingClientRect().width)-firstPaint)).toBeLessThan(1);
 await expect(top.first()).toHaveCSS('position','static');
 await expect(vertical).toHaveCSS('position','sticky');
 const dimensions=await page.evaluate(()=>{
  const image=document.querySelector('article.article-page > [data-ad-slot="article_top"] img'),video=document.querySelector('[data-article-vertical-ads] video');
  const geometry=el=>el.getBoundingClientRect().toJSON();
  const anchor=parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--article-ad-anchor'));
  return {image:geometry(image),topFrame:geometry(image.closest('.ad-banner')),video:geometry(video),videoFrame:geometry(video.closest('.ad-banner')),available:Math.floor(Math.min(innerHeight,document.documentElement.clientHeight,visualViewport.height))-anchor-8,controls:video.controls};
 });
 expect(dimensions.image.width/dimensions.image.height).toBeCloseTo(12,1);
 expect(dimensions.topFrame.height).toBeCloseTo(dimensions.image.height,0);
 expect(dimensions.video.height/dimensions.video.width).toBeCloseTo(3,1);
 expect(dimensions.videoFrame.height).toBeCloseTo(dimensions.video.height,0);
 expect(dimensions.videoFrame.width).toBeCloseTo(dimensions.video.width,0);
 expect(dimensions.video.height).toBeLessThanOrEqual(dimensions.available+1);
 expect(dimensions.video.height).toBeGreaterThan(dimensions.available-4);
 expect(dimensions.controls).toBe(false);
 const getPositions=()=>page.evaluate(()=>({
  top:document.querySelector('article.article-page > [data-ad-slot="article_top"]').getBoundingClientRect().top,
  rail:document.querySelector('[data-article-vertical-ads]').getBoundingClientRect().top,
  heading:document.querySelector('.article-page h1').getBoundingClientRect().top,
  anchor:parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--article-ad-anchor'))
 }));
 await page.evaluate(()=>window.scrollTo(0,400));
 await expect.poll(async()=>{const p=await getPositions();return Math.abs(p.rail-p.anchor);}).toBeLessThanOrEqual(1);
 const first=await getPositions();
 await page.evaluate(()=>window.scrollTo(0,900));
 await expect.poll(async()=>{const p=await getPositions();return first.heading-p.heading;}).toBeGreaterThan(400);
 const second=await getPositions();
 expect(first.top-second.top).toBeGreaterThan(400);
 expect(second.top).toBeLessThan(0);
 expect(second.rail).toBeCloseTo(first.rail,0);
 // A tall desktop viewport should not impose a fixed 300px width on the portrait.
 await page.setViewportSize({width:1280,height:1250});
 await expect.poll(()=>video.evaluate(el=>el.getBoundingClientRect().width)).toBeGreaterThan(300);
 await expect.poll(()=>video.evaluate(el=>{
  const anchor=parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--article-ad-anchor'));
  const available=Math.floor(Math.min(innerHeight,document.documentElement.clientHeight,visualViewport.height))-anchor-8;
  return Math.abs(el.getBoundingClientRect().height-available);
 })).toBeLessThan(4);
 // Top banners retain their normal width on short viewports as well.
 await page.setViewportSize({width:1280,height:580});
 await expect(top.first()).toHaveCSS('position','static');
 await expect.poll(()=>top.first().evaluate(el=>{const article=el.closest('.article-page'),style=getComputedStyle(article);return Math.abs(el.getBoundingClientRect().width-(article.clientWidth-parseFloat(style.paddingLeft)-parseFloat(style.paddingRight)));})).toBeLessThan(1);
 await page.setViewportSize({width:390,height:800});
 await expect(vertical).not.toHaveAttribute('data-sticky-ad','');
 await expect(vertical).toHaveCSS('position','static');
});
