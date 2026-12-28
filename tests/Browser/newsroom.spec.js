import {test,expect} from '@playwright/test';
test('article gallery and breadcrumbs use published watermarked media',async({page})=>{
 await page.goto('/en/news/browser-test-article');await expect(page.locator('h1')).toContainText('Browser test article');
 const schemas=await page.locator('script[type="application/ld+json"]').evaluateAll(nodes=>nodes.map(node=>JSON.parse(node.textContent)));
 const crumbs=schemas.filter(schema=>schema['@type']==='BreadcrumbList');expect(crumbs).toHaveLength(1);expect(crumbs[0].itemListElement).toHaveLength(3);
 await expect(page.locator('[data-gallery-image]').first()).toBeVisible();
 await page.locator('.gallery-open').first().click();await expect(page.locator('#news-gallery')).toBeVisible();await page.locator('[data-gallery-next]').click();await expect(page.locator('#gallery-counter')).toHaveText('2 / 2');await expect(page.locator('#gallery-download')).toHaveAttribute('href',/inline-image/);await page.locator('[data-gallery-close]').click();await expect(page.locator('#news-gallery')).not.toBeVisible();
});
test('structured editor supports text, library images and server recovery',async({page},info)=>{
 await page.goto('/login');await page.locator('input[name=email]').fill('ci-editor@example.test');await page.locator('input[name=password]').fill('CI-only-password-123');await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await expect(page).toHaveURL(/\/newsroom\/?$/);
 await page.goto('/login');
 await expect(page).toHaveURL(/\/newsroom\/?$/);
 await expect(page.locator('link[href*="/build/admin-newsroom.css"]')).toHaveCount(1);
 await expect(page.locator('script[src*="/build/admin-shell.js"]')).toHaveCount(1);
 await expect(page.locator('script[src*="/build/news-editor.js"],script[src*="/build/admin-editor-support.js"]')).toHaveCount(0);
 await page.evaluate(()=>{const a=document.createElement('a');a.href='#test-fragment';document.body.append(a);a.click();});
 await expect(page.locator('html')).not.toHaveAttribute('data-admin-navigating','true');
await page.goto('/newsroom/articles/create');await expect(page.locator('script[src*="/build/admin-editor-support.js"]')).toHaveCount(1);await expect(page.locator('.tiptap.ProseMirror')).toBeVisible();await page.locator('#headline').fill('Browser draft '+info.project.name);
 await page.setViewportSize({width:390,height:844});
 await expect(page.locator('.newsroom-menu-toggle')).toBeVisible();
 await page.locator('.newsroom-menu-toggle').click();
 await expect(page.locator('#newsroom-sidebar')).toBeInViewport();
 await page.keyboard.press('Escape');
 await expect(page.locator('.newsroom-menu-toggle')).toHaveAttribute('aria-expanded','false');
 expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);

 await page.locator('.tiptap.ProseMirror').fill('First test paragraph');
 await page.locator('#insert-inline-image').click();
 const picker=page.locator('[data-editor-media-picker][data-select-id="editor-asset"]');
 for(const name of ['Browser test image','Sidebar portrait creative']){
  const image=picker.getByRole('button',{name,exact:true});
  await expect(image).toBeVisible();
  await image.click();
  await expect(image).toHaveAttribute('aria-pressed','true');
 }
 await page.locator('#editor-caption-en').fill('Inline test image');
 await page.locator('#editor-image-confirm').click();
 await expect(page.locator('.structured-photo')).toHaveCount(2);
 await page.locator('#insert-inline-image').click();
 const file=await (await page.request.get('/images/lnn-round-logo.webp')).body();
 await page.locator('#editor-upload').setInputFiles(['first.webp','second.webp'].map(name=>({name,mimeType:'image/webp',buffer:file})));
 await page.locator('#editor-image-confirm').click();
 await expect(page.locator('.structured-photo')).toHaveCount(4);
 await page.locator('.structured-photo').last().getByRole('button',{name:'Text below'}).click();
 await page.keyboard.type('Last test paragraph');
 await expect(page.locator('#draft-save-status')).toContainText('saved to server',{timeout:15000});
 await page.reload();await expect(page.locator('#draft-recovery')).toBeVisible();await page.locator('#restore-draft').click();await expect(page.locator('#headline')).toHaveValue('Browser draft '+info.project.name);await expect(page.locator('.structured-photo')).toHaveCount(4);await expect(page.locator('.tiptap.ProseMirror')).toContainText('Last test paragraph');await page.locator('#article-category').selectOption({index:1});
 const featured=page.locator('#current-featured-image');
 const featuredInput=page.locator('#featured-image-upload');
 const featuredPicker=page.locator('[data-editor-media-picker][data-select-id="featured-media-asset"]');
 await featuredPicker.locator('summary').click();
 await featuredPicker.getByRole('button',{name:'Browser test image',exact:true}).click();
 await expect(featured).toHaveAttribute('src',/preview=640/);
 await featuredInput.setInputFiles({name:'featured.webp',mimeType:'image/webp',buffer:file});
 await expect(featured).toHaveAttribute('src',/^blob:/);
 await expect.poll(()=>featured.evaluate(img=>img.complete&&img.naturalWidth>0)).toBe(true);
 await page.locator('#featured-image-clear').click();
 await expect(featured).toHaveAttribute('src',/preview=640/);
 await featuredInput.setInputFiles({name:'featured.webp',mimeType:'image/webp',buffer:file});
 await page.locator('#news-article-form button[type=submit],#news-article-form button:not([type])').filter({hasText:'Save article and status'}).click();await expect(page).toHaveURL(/\/newsroom\/articles\/\d+\/edit$/);
 await expect(featured).toBeVisible();
 const current=await featured.getAttribute('src');
 await featuredInput.setInputFiles({name:'replacement.webp',mimeType:'image/webp',buffer:file});
 await expect(featured).toHaveAttribute('src',/^blob:/);
 await page.locator('#featured-image-clear').click();
 const restored=await featured.getAttribute('src');
 expect(new URL(restored,page.url()).href).toBe(new URL(current,page.url()).href);
});

for(const [language,url] of [['en','/en'],['ne','/']]){
 test('Latest news displays the full '+language+' headline without clipping',async({page})=>{
  await page.goto(url);
  const tile=page.locator('#latest-news .latest-tile').filter({has:page.locator('strong')}).and(page.locator('a[href$="browser-long-headline-'+language+'"]'));
  await expect(tile).toBeVisible();
  await tile.scrollIntoViewIfNeeded();
  await page.evaluate(()=>document.fonts.ready);
  const dimensions=await tile.evaluate(card=>{
   const copy=card.querySelector('.latest-copy'),headline=copy.querySelector('strong');
   const c=card.getBoundingClientRect(),b=copy.getBoundingClientRect(),h=headline.getBoundingClientRect();
   const styles=getComputedStyle(headline);
   return {fits:b.top>=c.top-1&&b.bottom<=c.bottom+1&&b.left>=c.left-1&&b.right<=c.right+1&&h.top>=c.top-1&&h.bottom<=c.bottom+1,headlineFits:headline.scrollHeight<=headline.clientHeight+1&&headline.scrollWidth<=headline.clientWidth+1,whiteSpace:styles.whiteSpace,lineClamp:styles.webkitLineClamp,width:c.width,height:c.height};
  });
  expect(dimensions.fits).toBe(true);
  expect(dimensions.headlineFits).toBe(true);
  expect(dimensions.whiteSpace).toBe('normal');
  expect(dimensions.lineClamp).toBe('none');
  expect(dimensions.height).toBeGreaterThanOrEqual(260);
 });
}
