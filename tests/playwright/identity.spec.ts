import { expect, test } from '@playwright/test';

// Optional local fixture with a published checkout product and a loopback mock portal.
const product = process.env.BLUEM_TEST_IDENTITY_PRODUCT;
test.skip(!product, 'Requires the local identity checkout fixture');

for (const [pagePath, provider] of [['/checkout/', 'BMIDBEBB'], ['/klassiek/', 'INGBNL2A']]) {
  test(`identity checkout returns from ${provider}`, async ({ page, baseURL }) => {
    const origin = new URL(baseURL!).origin;
    expect(new URL(origin).hostname).toBe('localhost');
    await page.route('**/*', route => {
      const url = new URL(route.request().url());
      return url.hostname === 'localhost' ? route.continue() : route.abort();
    });
    await page.goto('/?add-to-cart=' + product);
    await page.goto(pagePath);
    await page.locator('.bluem-identify-button').first().click();
    await page.locator('[name=provider]').selectOption(provider);
    await page.locator('[name=outcome]').selectOption('Success');
    await page.getByRole('button', { name: 'Terug naar de winkel' }).click();
    await expect(page).toHaveURL(origin + '/checkout/');
    await expect(page.locator('.bluem-identify-button')).toHaveCount(0);
  });
}
