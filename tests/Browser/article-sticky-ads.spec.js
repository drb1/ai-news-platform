import {test,expect} from '@playwright/test';

test('top banner and viewport-fitted portrait video stay in place while the article scrolls',async({page})=>{
 await page.setViewportSize({width:1280,height:800});
 await page.emulateMedia({reducedMotion:'no-preference'});
 await page.goto('http://sticky-ads.localhost:8000/en/news/sticky-article');
 const top=page.locator('[data-article-top-ads]'),vertical=page.locator('[data-article-vertical-ads]');
 const image=top.locator('img'),video=vertical.locator('video');
 await expect(image).toBeVisible();
 await expect(video).toBeVisible();
 await expect.poll(()=>image.evaluate(el=>el.naturalWidth)).toBe(120);
 await expect.poll(()=>video.evaluate(el=>el.videoWidth)).toBe(40);
 await expect(top).toHaveCSS('position','sticky');
 await expect(vertical).toHaveCSS('position','sticky');
 const dimensions=await page.evaluate(()=>{
  const image=document.querySelector('[data-article-top-ads] img'),video=document.querySelector('[data-article-vertical-ads] video');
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
  top:document.querySelector('[data-article-top-ads]').getBoundingClientRect().top,
  rail:document.querySelector('[data-article-vertical-ads]').getBoundingClientRect().top,
  heading:document.querySelector('.article-page h1').getBoundingClientRect().top,
  anchor:parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--article-ad-anchor'))
 }));
 await page.evaluate(()=>window.scrollTo(0,400));
 await expect.poll(async()=>{const p=await getPositions();return Math.max(Math.abs(p.top-p.anchor),Math.abs(p.rail-p.anchor));}).toBeLessThanOrEqual(1);
 const first=await getPositions();
 await page.evaluate(()=>window.scrollTo(0,900));
 await expect.poll(async()=>{const p=await getPositions();return first.heading-p.heading;}).toBeGreaterThan(400);
 const second=await getPositions();
 expect(second.top).toBeCloseTo(first.top,0);
 expect(second.rail).toBeCloseTo(first.rail,0);
 // A tall desktop viewport should not impose a fixed 300px width on the portrait.
 await page.setViewportSize({width:1280,height:1250});
 await expect.poll(()=>video.evaluate(el=>el.getBoundingClientRect().width)).toBeGreaterThan(300);
 await expect.poll(()=>video.evaluate(el=>{
  const anchor=parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--article-ad-anchor'));
  const available=Math.floor(Math.min(innerHeight,document.documentElement.clientHeight,visualViewport.height))-anchor-8;
  return Math.abs(el.getBoundingClientRect().height-available);
 })).toBeLessThan(4);
 await page.setViewportSize({width:390,height:800});
 await expect(vertical).not.toHaveAttribute('data-sticky-ad','');
 await expect(vertical).toHaveCSS('position','static');
});
