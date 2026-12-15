import {test,expect} from '@playwright/test';
test('publisher settings support section ordering and bilingual rich-text editing',async({page})=>{
 await page.goto('/login');
 await page.locator('input[name=email]').fill('ci-editor@example.test');
 await page.locator('input[name=password]').fill('CI-only-password-123');
 await page.locator('form').filter({has:page.locator('input[name=password]')}).getByRole('button',{name:'Sign in'}).click();
 await expect(page).toHaveURL(/\/newsroom\/?$/);
 await page.goto('/newsroom/design');
 const rows=page.locator('[data-sort-row]');
 await expect(rows).toHaveCount(8);
 await rows.nth(0).locator('input[name$="[title]"]').fill('First section');
 await rows.nth(1).locator('input[name$="[title]"]').fill('Second section');
 await rows.nth(1).getByRole('button',{name:'Move section up'}).click();
 await expect(rows.nth(0).locator('input[name="sections[0][title]"]')).toHaveValue('Second section');
 await expect(rows.nth(1).locator('input[name="sections[1][title]"]')).toHaveValue('First section');
 await expect(rows.nth(0).getByRole('button',{name:'Move section up'})).toBeDisabled();
 // Reuse the authenticated browser session: the public login route allows only five
 // attempts per IP per minute, including successful sign-ins across CI workers.
 await test.step('all bilingual publisher content fields support rich formatting',async()=>{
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
});
