import {test,expect} from '@playwright/test';
import path from 'node:path';

async function setup(page,{blocked=false,noObserver=false}={}){
 await page.setContent('<aside class="ad-banner"><a href="https://example.test"><video data-ad-video autoplay muted playsinline preload="none" style="width:300px;height:100px"></video><span data-ad-video-fallback hidden>Sponsor</span></a><button data-ad-video-play hidden>Play video ad</button></aside>');
 await page.evaluate(({blocked,noObserver})=>{
  if(noObserver)delete window.IntersectionObserver;
  window.adAttempts=0;
  HTMLMediaElement.prototype.play=function(){
   window.adAttempts++;
   if(blocked&&window.adAttempts===1)return Promise.reject(new DOMException('Blocked','NotAllowedError'));
   this.dispatchEvent(new Event('playing'));
   return Promise.resolve();
  };
 },{blocked,noObserver});
 await page.addScriptTag({path:path.resolve('public/js/reader-upgrades.js')});
}
test('blocked autoplay exposes separate gesture fallback without hiding sponsor',async({page})=>{
 await setup(page,{blocked:true});
 const button=page.locator('[data-ad-video-play]');
 await expect(button).toBeVisible();
 await expect(page.locator('[data-ad-video-fallback]')).toBeVisible();
 await button.click();
 await expect(button).toBeHidden();
 await expect.poll(()=>page.evaluate(()=>window.adAttempts)).toBe(2);
 await expect(page.locator('.ad-banner a')).toHaveAttribute('href','https://example.test');
});
test('visible video starts even without IntersectionObserver',async({page})=>{
 await setup(page,{noObserver:true});
 await expect.poll(()=>page.evaluate(()=>window.adAttempts)).toBeGreaterThan(0);
});
test('media error keeps sponsor visible without a useless play button',async({page})=>{
 await setup(page);
 await page.locator('video').evaluate(video=>video.dispatchEvent(new Event('error')));
 await expect(page.locator('[data-ad-video-fallback]')).toBeVisible();
 await expect(page.locator('[data-ad-video-play]')).toBeHidden();
 await expect(page.locator('.ad-banner')).toBeVisible();
});
test('reduced motion requires an explicit play gesture',async({page})=>{
 await page.emulateMedia({reducedMotion:'reduce'});
 await setup(page);
 await expect(page.locator('[data-ad-video-play]')).toBeVisible();
 expect(await page.evaluate(()=>window.adAttempts)).toBe(0);
 await page.locator('[data-ad-video-play]').click();
 await expect.poll(()=>page.evaluate(()=>window.adAttempts)).toBe(1);
});

test('normal visible ad attempts native muted inline autoplay without a click',async({page})=>{
 await setup(page);
 await expect.poll(()=>page.evaluate(()=>window.adAttempts)).toBeGreaterThan(0);
 await expect(page.locator('[data-ad-video-play]')).toBeHidden();
 const settings=await page.locator('video').evaluate(v=>({autoplay:v.autoplay,muted:v.muted,inline:v.playsInline}));
 expect(settings).toEqual({autoplay:true,muted:true,inline:true});
});
test('a blocked attempt retries automatically when media becomes playable',async({page})=>{
 await setup(page,{blocked:true});
 await expect(page.locator('[data-ad-video-play]')).toBeVisible();
 await page.locator('video').evaluate(v=>v.dispatchEvent(new Event('canplay')));
 await expect.poll(()=>page.evaluate(()=>window.adAttempts)).toBe(2);
 await expect(page.locator('[data-ad-video-play]')).toBeHidden();
});
