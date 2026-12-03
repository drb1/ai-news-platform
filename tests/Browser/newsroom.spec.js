import {test,expect} from '@playwright/test';
test('article gallery and breadcrumbs use published watermarked media',async({page})=>{
 await page.goto('/en/news/browser-test-article');await expect(page.locator('h1')).toContainText('Browser test article');
 await expect(page.locator('script[type="application/ld+json"]').filter({hasText:'BreadcrumbList'})).toHaveCount(1);
 await expect(page.locator('[data-gallery-image]').first()).toBeVisible();
 await page.locator('.gallery-open').first().click();await expect(page.locator('#news-gallery')).toBeVisible();await page.locator('[data-gallery-next]').click();await expect(page.locator('#gallery-counter')).toHaveText('2 / 2');await expect(page.locator('#gallery-download')).toHaveAttribute('href',/inline-image/);await page.locator('[data-gallery-close]').click();await expect(page.locator('#news-gallery')).not.toBeVisible();
});
test('structured editor supports text, library images and server recovery',async({page},info)=>{
 await page.goto('/login');await page.locator('input[name=email]').fill('ci-editor@example.test');await page.locator('input[name=password]').fill('CI-only-password-123');await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await page.goto('/newsroom/articles/create');await expect(page.locator('.tiptap.ProseMirror')).toBeVisible();await page.locator('#headline').fill('Browser draft '+info.project.name);
 await page.locator('.tiptap.ProseMirror').fill('First test paragraph');await page.locator('#insert-inline-image').click();await page.locator('#editor-asset').selectOption({label:'Browser test image'});await page.locator('#editor-caption-en').fill('Inline test image');await page.locator('#editor-image-confirm').click();
 await expect(page.locator('.structured-photo')).toBeVisible();await page.locator('.structured-photo').getByRole('button',{name:'Text below'}).click();await page.keyboard.type('Last test paragraph');
 await expect(page.locator('#draft-save-status')).toContainText('saved to server',{timeout:15000});
 await page.reload();await expect(page.locator('#draft-recovery')).toBeVisible();await page.locator('#restore-draft').click();await expect(page.locator('#headline')).toHaveValue('Browser draft '+info.project.name);await expect(page.locator('.structured-photo')).toBeVisible();await expect(page.locator('.tiptap.ProseMirror')).toContainText('Last test paragraph');await page.locator('#article-category').selectOption({index:1});
 await page.locator('#news-article-form button[type=submit],#news-article-form button:not([type])').filter({hasText:'Save article and status'}).click();await expect(page).toHaveURL(/\/newsroom\/articles\/\d+\/edit$/);
});