import {test,expect} from '@playwright/test';

for(const layout of ['featured_stack','featured_mosaic']){
 test(layout+' has three images, readable headlines below, and responsive geometry',async({page})=>{
  const host=layout.replace('_','-')+'.localhost:8000';
  for(const [width,language] of [[1280,'en'],[390,'ne']]){
   await page.setViewportSize({width,height:800});
   await page.goto('http://'+host+(language==='en'?'/en':'/'));
   const banner=page.locator('[data-featured-banner="'+layout+'"]');
   const cards=banner.locator('.featured-banner-story');
   await expect(cards).toHaveCount(3);
   for(let i=0;i<3;i++){
    const card=cards.nth(i),img=card.locator('img'),headline=card.locator('h1,h2');
    await img.scrollIntoViewIfNeeded();
    await expect.poll(()=>img.evaluate(el=>el.complete&&el.naturalWidth>0)).toBe(true);
    await expect(img).toHaveCSS('object-fit','cover');
    const imageBox=await img.boundingBox(),headBox=await headline.boundingBox();
    expect(headBox.y).toBeGreaterThanOrEqual(imageBox.y+imageBox.height-1);
    expect(await headline.evaluate(el=>el.scrollHeight<=el.clientHeight+1)).toBe(true);
    await expect(card.locator('a').first()).toHaveAttribute('href',new RegExp('/news/banner-'+language+'-'+(i+1)+'$'));
   }
   const boxes=await cards.evaluateAll(els=>els.map(el=>el.getBoundingClientRect().toJSON()));
   expect(await page.evaluate(()=>document.documentElement.scrollWidth)).toBeLessThanOrEqual(width+1);
   if(layout==='featured_mosaic'&&width>=768){
    expect(boxes[0].width).toBeGreaterThan(boxes[1].width);
    expect(boxes[1].left).toBeGreaterThanOrEqual(boxes[0].right);
    expect(boxes[2].top).toBeGreaterThanOrEqual(boxes[1].bottom);
   }else{
    expect(Math.abs(boxes[0].width-boxes[1].width)).toBeLessThan(1);
    expect(boxes[1].top).toBeGreaterThanOrEqual(boxes[0].bottom);
    expect(boxes[2].top).toBeGreaterThanOrEqual(boxes[1].bottom);
   }
  }
 });
}
