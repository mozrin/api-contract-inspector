import { chromium } from 'playwright';
import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';

const browser = await chromium.launch();
try {
    for (const width of [1280, 390]) {
        const page = await browser.newPage({ viewport: { width, height: 850 } });
        const errors: string[] = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto('http://127.0.0.1:8000/');
        await page.locator('#sample').focus();
        await page.keyboard.press('Enter');
        await page.locator('#verdict.breaking').waitFor();
        const report = await page.locator('template[id="report.json"]').evaluate(element => (element as HTMLTemplateElement).content.textContent!);
        assert.equal(JSON.parse(report).findings[0].example.priority, 'high');
        const download = page.waitForEvent('download');
        await page.locator('[data-download="report.json"]').click();
        assert.equal(await readFile(await (await download).path(), 'utf8'), report);
        await page.locator('details.test summary').click();
        const testDownload = page.waitForEvent('download');
        await page.locator('[data-download="verify-priority.php"]').click();
        assert.match(await readFile(await (await testDownload).path(), 'utf8'), /"priority":"high"/);
        await page.locator('#endpoint').selectOption('POST /orders');
        await page.locator('#severity').selectOption('breaking');
        await page.locator('article').waitFor();
        await page.locator('#theme').click();
        await page.locator('#language summary').click();
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('#language').evaluate(element => element.hasAttribute('open')), false);
        await page.locator('#language summary').click();
        await page.locator('[data-lang="ar"]').click();
        await page.locator('html.dark[dir="rtl"]').waitFor({state: 'attached'});
        await page.locator('#verdict.breaking').waitFor();
        assert.match(await page.locator('#candidate').inputValue(), /priority/);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false);
        await page.locator('#baseline').fill('{');
        await page.locator('button[type=submit]').click();
        await page.locator('#baseline-error').waitFor();
        assert.equal(await page.locator('#baseline').inputValue(), '{');
        await page.locator('#baseline-file').setInputFiles('engine/tests/fixtures/baseline.json');
        await page.waitForFunction(() => (document.querySelector('#baseline') as HTMLTextAreaElement).value.includes('/orders'));
        await page.locator('button[type=submit]').click();
        await page.locator('#verdict.breaking').waitFor();
        assert.deepEqual(errors, []);
        console.log(width + 'px: keyboard, example, downloads, filters, dark mode, RTL, validation and upload passed');
        await page.close();
    }
} finally {
    await browser.close();
}
