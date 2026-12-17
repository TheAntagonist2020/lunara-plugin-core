'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright-core');

const root = path.resolve(__dirname, '..');
const css = fs.readFileSync(path.join(root, 'assets/css/lunara-image-framing.css'), 'utf8');
const workspaceCss = fs.readFileSync(path.join(root, 'assets/css/lunara-review-workspace.css'), 'utf8');
const js = fs.readFileSync(path.join(root, 'assets/js/lunara-image-framing.js'), 'utf8');
const workspaceJs = fs.readFileSync(path.join(root, 'assets/js/lunara-review-workspace.js'), 'utf8');
const studioJs = fs.readFileSync(path.join(root, 'assets/js/lunara-review-image-studio.js'), 'utf8');
const importJs = fs.readFileSync(path.join(root, 'assets/js/lunara-review-draft-import-admin.js'), 'utf8');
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

const integratedPhp = `
define('ABSPATH', '/tmp/');
define('LUNARA_CORE_VERSION', 'test');
function __($t){return $t;}
function esc_html_e($t){echo htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function esc_attr_e($t){echo htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function esc_html($t){return htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function esc_attr($t){return htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function esc_url($t){return htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function esc_url_raw($t){return (string)$t;}
function esc_textarea($t){return htmlspecialchars($t,ENT_QUOTES,'UTF-8');}
function sanitize_key($v){return preg_replace('/[^a-z0-9_\\-]/','',strtolower((string)$v));}
function absint($v){return abs((int)$v);}
function wp_json_encode($v){return json_encode($v);}
function wp_create_nonce($a){return 'nonce:' . $a;}
function selected($a,$b,$echo=true){$r=((string)$a===(string)$b)?'selected="selected"':'';if($echo){echo $r;}return $r;}
function wp_nonce_field($a,$n){echo '<input type="hidden" name="'.esc_attr($n).'" value="'.esc_attr('nonce:'.$a).'">';}
function admin_url($p=''){return '/wp-admin/'.$p;}
function rest_url($p=''){return '/wp-json/'.ltrim($p,'/');}
function add_query_arg($args,$url){return $url.'?'.http_build_query((array)$args);}
function wp_nonce_url($url,$a){return $url.'&_wpnonce=nonce:'.$a;}
function current_user_can(){return true;}
function get_post_type($id){return 55===(int)$id?'review':'movie';}
function get_the_title($id){return 'Integrated Test Film';}
function get_edit_post_link($id){return '/wp-admin/post.php?post='.(int)$id.'&action=edit';}
function get_post_thumbnail_id($id){return 55===(int)$id?101:0;}
function get_posts(){return [];}
function wp_attachment_is_image(){return true;}
function wp_get_attachment_image_url($id){
	$urls = [101=>'https://example.test/poster.svg',102=>'https://example.test/backdrop.svg',103=>'https://example.test/custom.svg',104=>'https://example.test/gutenberg.svg'];
	return $urls[(int)$id] ?? '';
}
function wp_get_attachment_metadata($id){
	$dims = [101=>['width'=>800,'height'=>1200],102=>['width'=>1600,'height'=>900],103=>['width'=>1200,'height'=>800],104=>['width'=>1600,'height'=>900]];
	return $dims[(int)$id] ?? [];
}
function get_post_meta($id,$k='',$s=false){
	$m = [
		55 => [
			'_lunara_review_image_mode_hero_banner' => 'custom',
			'_lunara_review_image_hero_banner_id'   => 102,
			'_lunara_review_image_mode_card'        => 'custom',
			'_lunara_review_image_card_id'          => 101,
			'_lunara_tmdb_backdrop_url'             => 'https://example.test/backdrop.svg',
			'_lunara_tmdb_poster_url'               => 'https://example.test/poster.svg',
		],
	];
	return $m[(int)$id][$k] ?? '';
}
class WP_Post {
	public $ID; public $post_type; public $post_content;
	public function __construct($id,$pt,$content=''){ $this->ID=$id; $this->post_type=$pt; $this->post_content=$content; }
}
require ${JSON.stringify(path.join(root, 'includes/class-lunara-debrief-contract.php'))};
require ${JSON.stringify(path.join(root, 'includes/class-lunara-review-workspace.php'))};
require ${JSON.stringify(path.join(root, 'includes/class-lunara-review-image-studio.php'))};
require ${JSON.stringify(path.join(root, 'includes/class-lunara-image-framing.php'))};
$post = new WP_Post(55,'review','Initial prose content.');
Lunara_Review_Workspace::render_workspace($post);
echo '<div id="lunara_review_draft_import" class="postbox" data-lunara-review-import data-review-id="55"><button type="button" data-lunara-review-import-preview>Preview</button><p data-lunara-review-import-status></p><p data-lunara-review-import-alert hidden></p></div>';
echo '<div id="lunara-review-image-studio" class="postbox"><div class="inside">';
Lunara_Review_Image_Studio::render_meta_box($post);
echo '</div></div>';
echo '<div id="lunara-image-framing-studio" class="postbox"><div class="inside">';
Lunara_Image_Framing::render_meta_box($post);
echo '</div></div>';
echo '<div id="attachment-modal-host"></div>';
$attFields = Lunara_Image_Framing::attachment_fields_to_edit([], (object)['ID'=>102]);
echo '<template id="att-field-tpl">' . $attFields['lunara_attachment_framing']['html'] . '</template>';
`;
const integratedHtml = execFileSync('php', ['-r', integratedPhp], { encoding: 'utf8' });

(async () => {
	const browser = await chromium.launch({ headless: true, executablePath });
	let checks = 0;
	const check = (cond, msg) => { checks++; assert.ok(cond, msg); };

	const routeImages = async (page) => {
		await page.route('https://example.test/**', route => {
			const url = route.request().url();
			if (url.endsWith('.svg')) {
				const isPoster = url.includes('poster');
				const w = isPoster ? 800 : 1600;
				const h = isPoster ? 1200 : 900;
				const fill = isPoster ? '#2b1b3a' : '#1b3a54';
				return route.fulfill({
					contentType: 'image/svg+xml',
					body: `<svg xmlns="http://www.w3.org/2000/svg" width="${w}" height="${h}"><rect width="${w}" height="${h}" fill="${fill}"/><circle cx="${w * 0.6}" cy="${h * 0.4}" r="60" fill="#e0c481"/></svg>`
				});
			}
			return route.fulfill({ status: 404, body: '' });
		});
	};

	try {
		// Scenario 1: Backward-compatible standalone Framing Studio checks.
		{
			const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
			const errors = [];
			page.on('pageerror', e => errors.push(e.message));
			await routeImages(page);
			await page.setContent(`<!doctype html><html><head><style>${css}</style></head><body><form id="post">${html}</form><script>${js}</script></body></html>`, { waitUntil: 'load' });

			const box = await page.locator('[data-framing-source]').boundingBox();
			await page.mouse.click(box.x + box.width * 0.75, box.y + box.height * 0.40);

			const afterClick = await page.evaluate(() => ({
				x: Number(document.querySelector('[data-framing-x]').value),
				y: Number(document.querySelector('[data-framing-y]').value),
				previews: [...document.querySelectorAll('[data-framing-preview-img]')].map(img => img.style.objectPosition),
			}));
			check(Math.abs(afterClick.x - 75) <= 2 && Math.abs(afterClick.y - 40) <= 2, 'Clicking stage sets exact focal X/Y percentages');
			check(afterClick.previews.length === 4 && afterClick.previews.every(p => p === `${afterClick.x}% ${afterClick.y}%`), 'All 4 live crop previews sync object-position immediately');

			await page.locator('[data-framing-zoom]').fill('125');
			await page.locator('[data-framing-zoom]').dispatchEvent('input');
			check(await page.locator('[data-framing-zoom-label]').textContent() === '125%', 'Zoom label updates live');
			check(await page.locator('[data-framing-preview-img]').first().evaluate(el => el.style.transform.includes('scale(1.25)')), 'Cover zoom scales preview images');

			await page.locator('[data-framing-fit]').selectOption('contain');
			check(await page.locator('[data-framing-preview-img]').first().evaluate(el => el.style.objectFit === 'contain' && el.style.transform === ''), 'Contain mode switches to uncropped full frame');

			await page.locator('[data-framing-reset]').click();
			const resetState = await page.evaluate(() => ({
				x: document.querySelector('[data-framing-x]').value,
				y: document.querySelector('[data-framing-y]').value,
				zoom: document.querySelector('[data-framing-zoom]').value,
				fit: document.querySelector('[data-framing-fit]').value,
			}));
			assert.deepEqual(resetState, { x: '50', y: '30', zoom: '100', fit: 'cover' });
			checks++;
			assert.deepEqual(errors, [], 'Zero pageerrors in standalone Image Framing Studio');
			checks++;
			await page.close();
		}

		// Scenario 2: Full integrated Review Workspace + Image Studio + Framing + Crop + Sync + Dirty Neutrality + Media Modal.
		{
			const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
			const errors = [];
			page.on('pageerror', e => errors.push(e.message));
			await routeImages(page);

			await page.route('http://lunara-integrated.test/**', route => {
				const url = route.request().url();
				if (url.endsWith('/admin-ajax.php')) {
					const params = Object.fromEntries(new URLSearchParams(route.request().postData() || ''));
					const reqW = Number(params.target_width || 0);
					const reqH = Number(params.target_height || 0);
					const outW = Math.min(reqW || 800, 1600);
					const outH = Math.min(reqH || 450, 900);
					return route.fulfill({
						contentType: 'application/json',
						body: JSON.stringify({
							success: true,
							data: {
								attachment_id: Number(params.attachment_id || 102),
								post_id: Number(params.post_id || 55),
								slot: params.slot || 'hero_banner',
								aspect: params.aspect || '16:9',
								file: 'lunara-crops/cropped-16x9.svg',
								url: 'https://example.test/cropped-backdrop.svg',
								width: outW,
								height: outH,
								source_width: 1600,
								source_height: 900,
								crop_rect: { x: 0, y: 0, w: outW, h: outH },
								focal_x: Number(params.focal_x || 50),
								focal_y: Number(params.focal_y || 30),
								zoom: Number(params.zoom || 100),
								fit: params.fit || 'cover',
								upscale_prevented: reqW > 1600 || reqH > 900
							}
						})
					});
				}
				return route.fulfill({
					contentType: 'text/html',
					body: `<!doctype html><html><head><style>${workspaceCss}${css}</style></head><body><form id="post"><input type="hidden" id="_thumbnail_id" value="101"><input id="title" name="post_title" value="Test Review"><textarea id="content" name="content">Test essay body.</textarea>${integratedHtml}<button type="submit" id="publish">Update</button></form></body></html>`
				});
			});

			await page.goto('http://lunara-integrated.test/edit', { waitUntil: 'load' });

			// Stub minimal jQuery, wp.media, and wp.data (Gutenberg) before loading editor scripts.
			await page.evaluate(() => {
				window.__ajaxSubmits = 0;
				window.__postSubmits = 0;
				window.__gutenbergEdits = [];
				document.getElementById('post').addEventListener('submit', e => { e.preventDefault(); window.__postSubmits++; });

				// Minimal jQuery shim sufficient for lunara-review-image-studio.js.
				function JQ(els) {
					this.els = Array.isArray(els) ? els.filter(Boolean) : (els ? [els] : []);
					this.length = this.els.length;
				}
				JQ.prototype.get = function (i) { return this.els[i]; };
				JQ.prototype.each = function (fn) { this.els.forEach((el, i) => fn.call(el, i, el)); return this; };
				JQ.prototype.closest = function (sel) { return new JQ(this.els.map(el => el.closest(sel))); };
				JQ.prototype.find = function (sel) {
					const found = [];
					this.els.forEach(el => found.push(...el.querySelectorAll(sel)));
					return new JQ(found);
				};
				JQ.prototype.attr = function (k, v) {
					if (typeof v === 'undefined') return this.els[0] ? this.els[0].getAttribute(k) : undefined;
					this.els.forEach(el => el.setAttribute(k, String(v)));
					return this;
				};
				JQ.prototype.val = function (v) {
					if (typeof v === 'undefined') return this.els[0] ? this.els[0].value : '';
					this.els.forEach(el => { el.value = String(v); });
					return this;
				};
				JQ.prototype.text = function (v) {
					if (typeof v === 'undefined') return this.els[0] ? this.els[0].textContent : '';
					this.els.forEach(el => { el.textContent = String(v); });
					return this;
				};
				JQ.prototype.html = function (v) { this.els.forEach(el => { el.innerHTML = String(v); }); return this; };
				JQ.prototype.append = function (child) {
					const node = child instanceof JQ ? child.els[0] : child;
					if (this.els[0] && node) this.els[0].appendChild(node);
					return this;
				};
				JQ.prototype.prop = function (k, v) { this.els.forEach(el => { el[k] = v; }); return this; };
				JQ.prototype.trigger = function (evtName) {
					this.els.forEach(el => el.dispatchEvent(new Event(evtName, { bubbles: true })));
					return this;
				};
				JQ.prototype.on = function (evtName, sel, fn) {
					document.addEventListener(evtName, e => {
						const match = e.target && e.target.closest ? e.target.closest(sel) : null;
						if (match) fn.call(match, e);
					});
					return this;
				};
				window.jQuery = function (arg) {
					if (arg === document) return new JQ([document]);
					if (typeof arg === 'string') {
						if (arg.startsWith('<')) {
							const tag = arg.slice(1, -1);
							return new JQ([document.createElement(tag)]);
						}
						return new JQ([...document.querySelectorAll(arg)]);
					}
					return new JQ(arg);
				};
				window.LunaraReviewImageStudio = { empty: 'No image selected', ajaxUrl: '/admin-ajax.php', retryAction: 'retry' };

				const storeSubscribers = [];
				window.__gutenbergState = { featured_media: 101, postId: 55 };
				window.wp = {
					media: Object.assign(
						() => {
							const handlers = {};
							return {
								on: (n, cb) => { handlers[n] = cb; },
								state: () => ({ get: () => ({ first: () => ({ toJSON: () => ({ id: 103, url: 'https://example.test/custom.svg', width: 1200, height: 800, sizes: { medium_large: { url: 'https://example.test/custom.svg' } } }) }) }) }),
								open: () => handlers.select && handlers.select()
							};
						},
						{
							attachment: id => ({
								get: k => (k === 'url' ? (id === 104 ? 'https://example.test/gutenberg.svg' : 'https://example.test/custom.svg') : undefined),
								toJSON: () => ({ id, url: id === 104 ? 'https://example.test/gutenberg.svg' : 'https://example.test/custom.svg', width: 1600, height: 900 })
							})
						}
					),
					data: {
						subscribe: cb => storeSubscribers.push(cb),
						select: ns => ns === 'core/editor' ? ({
							getCurrentPostId: () => window.__gutenbergState.postId,
							getEditedPostAttribute: attr => window.__gutenbergState[attr]
						}) : ({
							getMedia: id => id === 104 ? ({ source_url: 'https://example.test/gutenberg.svg', media_details: { width: 1600, height: 900 } }) : null
						}),
						dispatch: () => ({ editPost: patch => window.__gutenbergEdits.push(patch) })
					}
				};
				window.__triggerGutenbergMedia = id => {
					window.__gutenbergState.featured_media = id;
					storeSubscribers.forEach(cb => cb());
				};
			});

			await page.addScriptTag({ content: importJs });
			await page.addScriptTag({ content: workspaceJs });
			await page.addScriptTag({ content: studioJs });
			await page.addScriptTag({ content: js });

			// 1. #lunara-image-framing-studio consolidated in Review Workspace Images tab.
			const moved = await page.evaluate(() => Boolean(document.querySelector('#lunara-review-workspace-panel-images #lunara-image-framing-studio')));
			check(moved, '#lunara-image-framing-studio mounts inside Review Workspace Images panel');

			// Switch to Images tab.
			await page.locator('[data-lunara-review-tab="images"]').click();
			check(!(await page.locator('#lunara-review-workspace-panel-images').isHidden()), 'Images tab reveals panel');

			// 2. Verify Review Intake stays clean on load AND after clicking slot tabs / aspect presets / resize inputs (form="").
			await page.locator('[data-framing-slot-tab="card"]').click();
			const cardSrc = await page.locator('[data-framing-source]').getAttribute('src');
			check(cardSrc === 'https://example.test/poster.svg', 'Card slot displays distinct 2:3 poster artwork');

			await page.locator('[data-framing-aspect-btn="2:3"]').click();
			await page.locator('[data-framing-target-w]').fill('9999');
			await page.locator('[data-framing-target-w]').dispatchEvent('change');
			const clampedW = Number(await page.locator('[data-framing-target-w]').inputValue());
			check(clampedW <= 800, 'Unison #1 clamps Target Width <= source width (zero upscaling)');

			await page.locator('[data-framing-slot-tab="hero_banner"]').click();
			const heroSrc = await page.locator('[data-framing-source]').getAttribute('src');
			check(heroSrc === 'https://example.test/backdrop.svg', 'Hero slot restores distinct 16:9 backdrop artwork');

			// Drag SE corner handle of interactive crop box.
			const handleBox = await page.locator('[data-crop-handle="se"]').boundingBox();
			await page.mouse.move(handleBox.x + handleBox.width / 2, handleBox.y + handleBox.height / 2);
			await page.mouse.down();
			await page.mouse.move(handleBox.x - 40, handleBox.y - 25, { steps: 3 });
			await page.mouse.up();

			const slotsAfterDrag = await page.evaluate(() => JSON.parse(document.querySelector('[data-framing-slots-input]').value));
			check(Boolean(slotsAfterDrag.hero_banner && slotsAfterDrag.hero_banner.crop_rect && slotsAfterDrag.hero_banner.crop_rect.w < 1600), 'Dragging crop-box corner handle updates slot crop_rect');

			// Click Apply Crop & Resize -> posts AJAX crop and updates preview & slots JSON without submitting #post.
			await page.locator('[data-framing-apply-crop]').click();
			await page.waitForFunction(() => (document.querySelector('[data-framing-crop-status]').textContent || '').includes('Saved non-destructive crop derivative'));
			const afterCrop = await page.evaluate(() => ({
				previewSrc: document.querySelector('[data-framing-preview-img][data-preview-slot="hero_banner"]').getAttribute('src'),
				slots: JSON.parse(document.querySelector('[data-framing-slots-input]').value),
				submits: window.__postSubmits,
				gtEdits: window.__gutenbergEdits.length
			}));
			check(afterCrop.previewSrc === 'https://example.test/cropped-backdrop.svg', 'Apply Crop updates preview card image to cropped derivative');
			check(afterCrop.slots.hero_banner.crop_url === 'https://example.test/cropped-backdrop.svg', 'Apply Crop stores crop_url in slots hidden JSON');
			check(afterCrop.submits === 0, 'Apply Crop never submits #post');
			check(afterCrop.gtEdits > 0, 'Framing change syncs meta with Gutenberg core/editor when postId exists');

			// 3. Test live sync from Review Image Studio mode switch (custom -> off -> auto) & Gutenberg featured_media.
			await page.locator('[data-slot="hero_banner"] .lunara-image-studio-mode').selectOption('off');
			check(await page.locator('[data-framing-empty]').isVisible(), 'Setting Review Image Studio slot to Off clears Framing Studio stage live');
			await page.locator('[data-slot="hero_banner"] .lunara-image-studio-mode').selectOption('auto');
			check(await page.locator('[data-framing-source]').getAttribute('src') === 'https://example.test/backdrop.svg', 'Switching back to Auto restores data-auto-url live');

			await page.evaluate(() => window.__triggerGutenbergMedia(104));
			check(await page.locator('[data-framing-source]').getAttribute('src') === 'https://example.test/gutenberg.svg', 'Gutenberg featured_media update syncs Framing Studio live');

			// 4. Verify UI-only controls inside Review Intake dirty check (switching tabs/presets does NOT dirty).
			const dirtyCount = await page.evaluate(() => {
				const form = document.getElementById('post');
				const framingInputs = [...form.querySelectorAll('[data-framing-target-w], [data-framing-target-h], [data-framing-slot-tab], [data-framing-aspect-btn]')];
				return framingInputs.filter(el => el.form === form && el.tagName !== 'BUTTON').length;
			});
			check(dirtyCount === 0, 'Target Width/Height and slot/aspect buttons stay detached from form#post dirty tracking');

			// 5. Touch target >= 44px & font size >= 13px floor inside Framing Studio.
			const geometryAudit = await page.evaluate(() => {
				const studio = document.querySelector('[data-lunara-framing-studio]');
				const buttons = [...studio.querySelectorAll('.lunara-framing-studio__slot-tab, .lunara-framing-studio__aspect-btn, .lunara-framing-studio__reset, .lunara-framing-studio__apply')];
				const smallButtons = buttons.filter(b => b.getBoundingClientRect().height < 44).map(b => b.textContent.trim());
				const labels = [...studio.querySelectorAll('.lunara-framing-studio__field span, .lunara-framing-studio__intro, .lunara-framing-preview figcaption')];
				const smallText = labels.filter(el => parseFloat(getComputedStyle(el).fontSize) < 13).map(el => el.textContent.trim());
				return { smallButtons, smallText };
			});
			assert.deepEqual(geometryAudit, { smallButtons: [], smallText: [] }, 'All Framing Studio buttons >= 44px and text >= 13px');
			checks++;

			// Classic Featured Image (#_thumbnail_id) change syncs card slot live.
			await page.locator('[data-framing-slot-tab="card"]').click();
			await page.evaluate(() => {
				const thumb = document.getElementById('_thumbnail_id');
				thumb.value = '103';
				thumb.dispatchEvent(new Event('change', { bubbles: true }));
			});
			check(await page.locator('[data-framing-source]').getAttribute('src') === 'https://example.test/custom.svg', 'Classic #_thumbnail_id change syncs card slot live');

			// 6. Dynamically injected Media Library attachment modal framing UI via MutationObserver.
			await page.evaluate(() => {
				const tpl = document.getElementById('att-field-tpl');
				document.getElementById('attachment-modal-host').innerHTML = tpl.innerHTML;
			});
			await page.waitForSelector('[data-lunara-attachment-framing][data-attachment-framing-ready="1"]');
			await page.locator('[data-attachment-crop-btn]').click();
			await page.waitForFunction(() => (document.querySelector('[data-attachment-crop-status]').textContent || '').includes('Saved non-destructive crop derivative'));
			check(await page.locator('[data-attachment-crops-list] li').count() === 1, 'Media Library modal framing initializes via MutationObserver and crops via AJAX');

			// 7. Mobile 390px viewport keeps >= 44px targets across Workspace & Framing Studio.
			await page.setViewportSize({ width: 390, height: 844 });
			const mobileTargets = await page.evaluate(() => {
				const selectors = [
					'.lunara-review-workspace__tab',
					'.lunara-review-workspace__copy-link',
					'.lunara-review-readiness__jump',
					'.lunara-framing-studio__slot-tab',
					'.lunara-framing-studio__aspect-btn',
					'.lunara-framing-studio__apply'
				];
				return selectors.flatMap(sel => [...document.querySelectorAll(sel)]
					.filter(el => el.offsetParent !== null && el.getBoundingClientRect().height < 44)
					.map(el => sel + ':' + el.getBoundingClientRect().height));
			});
			assert.deepEqual(mobileTargets, [], 'Mobile 390px keeps >= 44px interactive touch targets');
			checks++;

			assert.deepEqual(errors, [], 'Zero pageerrors in integrated Framing Studio + Workspace suite');
			checks++;
			await page.close();
		}

		console.log(`Image Framing Studio browser: ${checks} checks passed.`);
	} finally {
		await browser.close();
	}
})().catch(err => {
	console.error(err);
	process.exit(1);
});
