'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright-core');

const root = path.resolve(__dirname, '..');
const css = fs.readFileSync(path.join(root, 'assets/css/lunara-image-framing.css'), 'utf8');
const js = fs.readFileSync(path.join(root, 'assets/js/lunara-image-framing.js'), 'utf8');
const executablePath = process.env.CHROME_PATH || process.env.LUNARA_BROWSER_EXECUTABLE || '/usr/bin/google-chrome';

const phpRender = `
define('ABSPATH', '/tmp/');
function __($t){return $t;}
function esc_html_e($t){echo htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function esc_attr_e($t){echo htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function esc_html($t){return htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function esc_attr($t){return htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function esc_url($t){return htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function get_post_meta(){return '';}
function get_the_post_thumbnail_url(){return 'https://example.test/still.svg';}
require ${JSON.stringify(path.join(root, 'includes/class-lunara-image-framing.php'))};
Lunara_Image_Framing::render_meta_box((object)['ID'=>55]);
`;
const html = execFileSync('php', ['-r', phpRender], { encoding: 'utf8' });

(async () => {
	const browser = await chromium.launch({ headless: true, ...(fs.existsSync(executablePath) ? { executablePath } : {}) });
	let checks = 0;
	const check = (cond, msg) => { checks++; assert.ok(cond, msg); };

	try {
		const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
		const errors = [];
		page.on('pageerror', e => errors.push(e.message));
		await page.route('https://example.test/**', route => route.fulfill({
			contentType: 'image/svg+xml',
			body: '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="450"><rect width="800" height="450" fill="#1b3a54"/><circle cx="600" cy="180" r="50" fill="#e0c481"/></svg>'
		}));
		await page.setContent(`<!doctype html><html><head><style>${css}</style></head><body>${html}<script>${js}</script></body></html>`, { waitUntil: 'load' });

		// Click at ~75% X, 40% Y on the stage source image.
		const box = await page.locator('[data-framing-source]').boundingBox();
		await page.mouse.click(box.x + box.width * 0.75, box.y + box.height * 0.40);

		const afterClick = await page.evaluate(() => ({
			x: Number(document.querySelector('[data-framing-x]').value),
			y: Number(document.querySelector('[data-framing-y]').value),
			previews: [...document.querySelectorAll('[data-framing-preview-img]')].map(img => img.style.objectPosition),
		}));
		check(Math.abs(afterClick.x - 75) <= 2 && Math.abs(afterClick.y - 40) <= 2, 'Clicking stage sets exact focal X/Y percentages');
		check(afterClick.previews.length === 4 && afterClick.previews.every(p => p === `${afterClick.x}% ${afterClick.y}%`), 'All 4 live crop previews sync object-position immediately');

		// Zoom slider applies scale transform in cover mode, clears it in contain mode.
		await page.locator('[data-framing-zoom]').fill('125');
		await page.locator('[data-framing-zoom]').dispatchEvent('input');
		check(await page.locator('[data-framing-zoom-label]').textContent() === '125%', 'Zoom label updates live');
		check(await page.locator('[data-framing-preview-img]').first().evaluate(el => el.style.transform.includes('scale(1.25)')), 'Cover zoom scales preview images');

		await page.locator('[data-framing-fit]').selectOption('contain');
		check(await page.locator('[data-framing-preview-img]').first().evaluate(el => el.style.objectFit === 'contain' && el.style.transform === ''), 'Contain mode switches to uncropped full frame');

		// Reset restores 50 / 30 / 100 / cover.
		await page.locator('[data-framing-reset]').click();
		const resetState = await page.evaluate(() => ({
			x: document.querySelector('[data-framing-x]').value,
			y: document.querySelector('[data-framing-y]').value,
			zoom: document.querySelector('[data-framing-zoom]').value,
			fit: document.querySelector('[data-framing-fit]').value,
		}));
		assert.deepEqual(resetState, { x: '50', y: '30', zoom: '100', fit: 'cover' });
		checks++;
		assert.deepEqual(errors, [], 'Zero pageerrors in Image Framing Studio');
		checks++;

		console.log(`Image Framing Studio browser: ${checks} checks passed.`);
	} finally {
		await browser.close();
	}
})().catch(err => {
	console.error(err);
	process.exit(1);
});
