import {test,expect} from '@playwright/test';
test('all bilingual publisher content fields support rich formatting',async({page})=>{
 await page.goto('/login');
 await page.locator('input[name=email]').fill('ci-editor@example.test');
 await page.locator('input[name=password]').fill('CI-only-password-123');
 await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await expect(page).toHaveURL(/\/newsroom\/?$/);
 await page.goto('/newsroom/publisher-profile');
 const editors=page.locator('[data-publisher-rich-field] .tiptap');
 await expect(editors).toHaveCount(12);
 const field=page.locator('[data-publisher-rich-field="privacy_en"]');
 await expect(field.locator('.tiptap')).toBeVisible();
 await field.locator('.tiptap').fill('Privacy heading');
 await field.locator('[data-rich-block]').selectOption('h2');
 await expect(field.locator('textarea')).toHaveValue('<h2>Privacy heading</h2>');
 await expect(field.locator('[data-rich-format]')).toHaveValue('html');
 await expect(page.locator('[data-publisher-rich-field="about_ne"] .tiptap')).toHaveAttribute('lang','ne');
 await expect(page.locator('[data-publisher-rich-field="footer_description_en"] .tiptap')).toBeVisible();
});
