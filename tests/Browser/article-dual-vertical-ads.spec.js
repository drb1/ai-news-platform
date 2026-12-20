import {test,expect} from '@playwright/test';

test('independently assigned article rails fit, stay sticky on desktop and share a mobile row',async({page})=>{
 await page.setViewportSize({width:1440,height:800});
 await page.goto('http://dual-ads.localhost:8000/en/news/dual-sidebar-story');
 const left=page.locator('[data-article-ad-side="left"]');
 const right=page.locator('[data-article-ad-side="right"]');
 const leftAd=left.locator('[data-ad-slot="article_vertical_left"]');
 const rightAd=right.locator('[data-ad-slot="article_vertical"]');
 const leftGroup=left.locator('[data-article-vertical-ads]');
 const rightGroup=right.locator('[data-article-vertical-ads]');
 await expect(leftAd.locator('img')).toHaveAttribute('width','30');
 await expect(rightAd.locator('video')).toHaveAttribute('width','40');
 const sizes=()=>page.evaluate(()=>{
  const rect=selector=>document.querySelector(selector).getBoundingClientRect().toJSON();
  const layout=document.querySelector('.article-sidebar-layout');
  return {layout:layout.getBoundingClientRect().toJSON(),
   main:rect('.article-sidebar-main'),article:rect('.article-page'),
   left:rect('[data-article-ad-side="left"]'),right:rect('[data-article-ad-side="right"]'),
   leftGroup:rect('[data-article-ad-side="left"] [data-article-vertical-ads]'),
   rightGroup:rect('[data-article-ad-side="right"] [data-article-vertical-ads]'),
   leftCreative:rect('[data-article-ad-side="left"] img'),rightCreative:rect('[data-article-ad-side="right"] video'),
   anchor:parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--article-ad-anchor')),
   available:parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--article-ad-available')),
   viewport:document.documentElement.clientWidth};
 });
 await expect(leftGroup).toHaveAttribute('data-sticky-ad','');
 await expect(rightGroup).toHaveAttribute('data-sticky-ad','');
 const initial=await sizes();
 expect(initial.left.right).toBeLessThanOrEqual(initial.article.left-11);
 expect(initial.right.left).toBeGreaterThanOrEqual(initial.article.right+11);
 expect(initial.left.top).toBeCloseTo(initial.article.top,0);
 expect(initial.right.top).toBeCloseTo(initial.article.top,0);
 expect(initial.leftCreative.left).toBeCloseTo(12,0);
 expect(initial.viewport-initial.rightCreative.right).toBeCloseTo(12,0);
 for(const side of ['left','right']){
  const creative=initial[side+'Creative'],rail=initial[side];
  expect(creative.width).toBeCloseTo(rail.width,0);
  expect(creative.height/creative.width).toBeCloseTo(3,1);
  expect(creative.height).toBeLessThanOrEqual(initial.available+1);
  expect(creative.height).toBeGreaterThan(initial.available-4);
 }
 await page.evaluate(()=>scrollTo(0,500));
 await expect.poll(async()=>{const g=await sizes();return Math.max(Math.abs(g.leftGroup.top-g.anchor),Math.abs(g.rightGroup.top-g.anchor));}).toBeLessThanOrEqual(1);
 const scrolled=await sizes();
 await page.evaluate(()=>scrollTo(0,1000));
 await expect.poll(async()=>scrolled.article.top-(await sizes()).article.top).toBeGreaterThan(400);
 const later=await sizes();
 expect(later.leftGroup.top).toBeCloseTo(scrolled.leftGroup.top,0);
 expect(later.rightGroup.top).toBeCloseTo(scrolled.rightGroup.top,0);
 expect(later.article.width).toBeCloseTo(initial.article.width,0);

 for(const width of [320,390,768]){
  await page.setViewportSize({width,height:800});
  await expect(leftGroup).toHaveCSS('position','static');
  await expect(rightGroup).toHaveCSS('position','static');
  await expect(leftGroup).not.toHaveAttribute('data-sticky-ad','');
  await expect(rightGroup).not.toHaveAttribute('data-sticky-ad','');
  const g=await sizes();
  expect(g.left.top).toBeGreaterThanOrEqual(g.main.bottom);
  expect(g.left.top).toBeCloseTo(g.right.top,0);
  expect(g.left.width).toBeCloseTo(g.right.width,0);
  expect(g.leftCreative.top).toBeCloseTo(g.rightCreative.top,0);
  expect(g.leftCreative.right).toBeLessThanOrEqual(g.rightCreative.left-11);
  expect(g.leftCreative.left).toBeGreaterThanOrEqual(g.layout.left-1);
  expect(g.rightCreative.right).toBeLessThanOrEqual(g.layout.right+1);
  expect(g.leftCreative.height/g.leftCreative.width).toBeCloseTo(3,1);
  expect(g.rightCreative.height/g.rightCreative.width).toBeCloseTo(3,1);
  expect(g.viewport).toBe(width);
 }
 // One surviving mobile side uses the entire row, with its creative centred.
 await rightAd.evaluate(el=>el.hidden=true);
 await expect(right).toBeHidden();
 let g=await sizes();
 expect(g.left.width).toBeCloseTo(g.layout.width,0);
 expect(g.leftCreative.left+g.leftCreative.width/2).toBeCloseTo(g.layout.left+g.layout.width/2,0);
 // On desktop a left-only campaign should remain on the left, with no right gap.
 await page.setViewportSize({width:1440,height:800});
 await expect(leftGroup).toHaveAttribute('data-sticky-ad','');
 g=await sizes();
 expect(g.left.right).toBeLessThanOrEqual(g.article.left-11);
 expect(g.viewport-g.article.right).toBeCloseTo(12,0);
 await leftAd.evaluate(el=>el.hidden=true);
 await expect(left).toBeHidden();
 await expect(page.locator('.article-sidebar-layout')).toHaveCSS('display','block');
});
