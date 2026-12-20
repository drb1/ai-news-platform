import {test,expect} from '@playwright/test';

test('published article portrait ad sits beside the article on desktop and stacks on smaller screens',async({page})=>{
 for(const width of [320,768,1024,1280,1920]){
  await page.setViewportSize({width,height:800});
  await page.goto('/en/news/browser-test-article');
  const article=page.locator('.article-sidebar-main > article.article-page');
  const sidebar=page.locator('.article-sidebar-rail');
  const ad=sidebar.locator('[data-ad-slot="article_vertical"]');
  const creative=ad.locator('img');
  await expect(article).toBeVisible();
  await expect(ad).toHaveCount(1);
  await expect(ad).toBeVisible();
  await creative.scrollIntoViewIfNeeded();
  await expect.poll(()=>creative.evaluate(img=>img.naturalWidth)).toBe(30);
  await expect(creative).toHaveCSS('max-height','none');
  await expect.poll(()=>ad.evaluate(el=>Number(el.dataset.adLayoutRatio))).toBeCloseTo(1/3,5);
  const geometry=await page.locator('.article-sidebar-layout').evaluate(layout=>{
   const article=layout.querySelector('article').getBoundingClientRect();
   const sidebar=layout.querySelector('.article-sidebar-rail').getBoundingClientRect();
   const image=layout.querySelector('[data-ad-slot="article_vertical"] img').getBoundingClientRect();
   const frame=layout.querySelector('[data-ad-slot="article_vertical"]').getBoundingClientRect();
   const anchor=parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--article-ad-anchor'));
   return {article:article.toJSON(),sidebar:sidebar.toJSON(),image:image.toJSON(),frame:frame.toJSON(),available:Math.floor(Math.min(innerHeight,document.documentElement.clientHeight,visualViewport.height))-anchor-8,viewportWidth:document.documentElement.clientWidth,layout:layout.getBoundingClientRect().toJSON()};
  });
  expect(geometry.image.width).toBeGreaterThan(0);
  expect(geometry.image.width).toBeLessThanOrEqual(geometry.layout.width*(width>=1024 ? 0.4 : 1)+1);
  expect(Math.abs(geometry.image.height/geometry.image.width-3)).toBeLessThan(.02);
  expect(geometry.image.height).toBeLessThanOrEqual(geometry.available+1);
  expect(geometry.frame.height).toBeCloseTo(geometry.image.height,0);
  expect(geometry.frame.width).toBeCloseTo(geometry.image.width,0);
  expect(geometry.image.left).toBeGreaterThanOrEqual(geometry.layout.left-1);
  expect(geometry.image.right).toBeLessThanOrEqual(geometry.layout.right+1);
  if(width>=1024){
   expect(geometry.sidebar.left).toBeGreaterThanOrEqual(geometry.article.right+11);
   expect(Math.abs(geometry.sidebar.top-geometry.article.top)).toBeLessThanOrEqual(2);
   expect(Math.abs(geometry.image.width-Math.min(geometry.layout.width*.4,geometry.available/3))).toBeLessThan(1.1);
   expect(Math.abs(geometry.sidebar.width-geometry.image.width)).toBeLessThan(1);
   expect(Math.abs(geometry.image.right-geometry.layout.right)).toBeLessThan(1);
   expect(geometry.layout.left).toBeCloseTo(12,0);
   expect(geometry.viewportWidth-geometry.image.right).toBeCloseTo(12,0);
   await expect(sidebar.locator('[data-article-vertical-ads]')).toHaveAttribute('data-sticky-ad','');
  }else{
   await expect(sidebar.locator('[data-article-vertical-ads]')).not.toHaveAttribute('data-sticky-ad','');
   expect(geometry.sidebar.top).toBeGreaterThanOrEqual(geometry.article.bottom);
   expect(Math.abs((geometry.image.left-geometry.layout.left)-(geometry.layout.right-geometry.image.right))).toBeLessThan(2);
  }
 }
 // The JS failure handler hides a broken creative; an empty ad-only rail must collapse.
 await page.locator('[data-ad-slot="article_vertical"]').evaluate(ad=>ad.hidden=true);
 await expect(page.locator('.article-sidebar-rail')).toBeHidden();
 await expect(page.locator('.article-sidebar-layout')).toHaveCSS('display','block');
});
