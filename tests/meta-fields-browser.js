'use strict';

// Run the shipped field script against the real Film Dossier box and the real
// Essay Builder box. The markup comes from the shipped PHP
// (tests/fixtures/meta-fields-editor.php). Each case ends by handing the form
// the browser would post to the real PHP save handlers, so the names the
// script writes are proven against what PHP reads. Nothing leaves the
// browser.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright-core');

const executablePath = process.env.LUNARA_BROWSER_EXECUTABLE || [
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome'
].find(fs.existsSync);
const fixtureFile = path.join(__dirname, 'fixtures/meta-fields-editor.php');
const script = path.join(__dirname, '../assets/js/lunara-meta-fields.js');
const style = fs.readFileSync(path.join(__dirname, '../assets/css/lunara-meta-fields.css'), 'utf8');
const boxes = execFileSync('php', [fixtureFile], { encoding: 'utf8' });
// The same boxes over stored values a browser does not post back byte for byte.
const oldShapes = { ...process.env, LUNARA_FIXTURE_DATA: 'old-shapes' };
const oldBoxes = execFileSync('php', [fixtureFile], { encoding: 'utf8', env: oldShapes });

// WordPress gives .button a display value. The stylesheet must still keep a
// hidden control hidden, so the fixture carries that admin rule.
const document = html => '<!doctype html><html><head><style>.button{display:inline-block}' + style + '</style></head><body>' +
    '<form id="post"><input id="title" name="post_title" value="Saved post">' + html +
    '<button type="submit" id="publish">Update</button></form></body></html>';
const markup = document(boxes);

// Hand the browser's form body to the real save handlers.
const save = (body, env = process.env) => JSON.parse(execFileSync('php', [fixtureFile, 'save'], { encoding: 'utf8', input: body, env }));
const saveSequence = bodies => JSON.parse(execFileSync('php', [fixtureFile, 'save-sequence'], { encoding: 'utf8', input: JSON.stringify(bodies) }));

const movie = '#lunara_movie_fields';
const essay = '#lunara_essay_builder';
const directors = movie + ' [data-name="directors"]';
const watch = movie + ' [data-name="where_to_watch"]';
const backdrop = movie + ' [data-name="backdrop_image"]';

(async () => {
    const browser = await chromium.launch({ headless: true, executablePath });
    let checks = 0;
    let passed = 0;
    const failures = [];
    const equal = (actual, expected, message) => { assert.deepEqual(actual, expected, message); checks++; };

    async function fixture(settings = {}) {
        const page = await browser.newPage();
        page.setDefaultTimeout(4000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('http://lunara-editor.test/**', route => route.fulfill({ contentType: 'text/html', body: settings.markup || markup }));
        await page.goto('http://lunara-editor.test/fixture');
        await page.evaluate(withMedia => {
            const people = {
                sao: [{ id: 33, label: 'Saoirse Ronan', status: 'publish' }, { id: 31, label: 'Greta Gerwig', status: 'publish' }],
                markup: [{ id: 41, label: '<img src=x onerror="window.injected=1">', status: 'publish' }]
            };
            window.LunaraMetaFields = {
                ajaxUrl: '/wp-admin/admin-ajax.php', action: 'lunara_entity_post_search', nonce: 'search-nonce',
                strings: { tooShort: 'Too short.', searching: 'Searching.', none: 'No match.', found: 'Choose one.', added: 'Added.', already: 'Already there.', failed: 'Search failed.', rowAdded: 'Row added.', rowRemoved: 'Row removed.', rowMoved: 'Row moved.', rowLimit: 'Limit reached.', moveUp: 'Up', moveDown: 'Down', remove: 'Remove', chooseImage: 'Choose image', useImage: 'Use this image' }
            };
            window.fixture = { searches: [], submits: 0, media: [] };
            document.getElementById('post').addEventListener('submit', event => { event.preventDefault(); window.fixture.submits++; });
            window.fetch = (url, options) => {
                const request = Object.fromEntries(new URLSearchParams(options.body));
                window.fixture.searches.push(request);
                if (request.term === 'boom') return Promise.resolve({ ok: false, json: async () => ({ success: false }) });
                return Promise.resolve({ ok: true, json: async () => ({ success: true, data: { posts: people[request.term] || [] } }) });
            };
            if (withMedia) {
                // A stand-in Media Library: opening it picks attachment 302 at once.
                window.wp = { media: options => {
                    const handlers = {};
                    window.fixture.media.push(options);
                    return {
                        on: (name, handler) => { handlers[name] = handler; },
                        state: () => ({ get: () => ({ first: () => ({ toJSON: () => ({ id: 302, url: 'https://lunarafilm.test/uploads/302-full.jpg', sizes: { medium: { url: 'https://lunarafilm.test/uploads/302-medium.jpg' } } }) }) }) }),
                        open: () => handlers.select()
                    };
                } };
            }
        }, settings.media !== false);
        if (settings.script !== false) {
            await page.addScriptTag({ path: script });
        }
        return { page, errors };
    }

    async function run(name, settings, callback) {
        let context;
        try {
            context = await fixture(settings);
            await callback(context.page);
            equal(context.errors, [], 'No unhandled browser errors');
            passed++;
            console.log('PASS: ' + name);
        } catch (error) {
            failures.push(name);
            console.error('FAIL: ' + name + ': ' + error.message);
        } finally {
            if (context) await context.page.close();
        }
    }

    // The form body in document order. (A real submission also turns textarea line
    // breaks into CRLF; the PHP save test covers that.)
    const body = page => page.evaluate(() => new URLSearchParams(new FormData(document.getElementById('post'))).toString());
    const submits = page => page.evaluate(() => window.fixture.submits);
    const providers = page => page.locator(watch + ' tbody tr input[name$="[provider_name]"]').evaluateAll(nodes => nodes.map(node => node.value));
    const picked = page => page.locator(directors + ' [data-lunara-picker-item]').evaluateAll(nodes => nodes.map(node => node.querySelector('[data-lunara-picker-item-label]').textContent + ':' + node.querySelector('input').checked));
    const layouts = page => page.locator(essay + ' [data-lunara-rows-body] > [data-lunara-row]').evaluateAll(nodes => nodes.map(node => node.getAttribute('data-layout')));
    const tool = (row, kind) => row + ' [data-lunara-row-tool="' + kind + '"]';

    try {
        await run('With no script the boxes post the stored data and show no dead button', { script: false }, async page => {
            equal(await page.locator(watch + ' [data-lunara-rows-add]').isHidden(), true, 'The add-row button stays hidden without the script');
            equal(await page.locator(backdrop + ' [data-lunara-image-choose]').isHidden(), true, 'The Media Library button stays hidden without the script');
            equal(await page.locator(essay + ' [data-lunara-rows-controls]').isHidden(), true, 'The add-module control stays hidden without the script');
            equal(await page.locator('[data-lunara-row-tool]').count(), 0, 'No move or remove button is printed without the script');
            const stored = save(await body(page));
            equal(stored.writes, 0, 'The untouched form, as a browser posts it, writes nothing');
            equal(stored.directors, ['32', '31'], 'Stored directors are posted');
            equal(stored.where_to_watch.length, 2, 'Stored providers are posted; the blank row is ignored');
            equal(stored.modules.map(module => module.layout), ['prose', 'pullquote', 'inset_frame'], 'Stored modules are posted');
        });

        // The box prints a hidden copy of every control. The browser treats
        // both the same way, so an untouched form posts equal pairs whatever
        // it does to the stored text on the way.
        for (const withScript of [false, true]) {
            await run('Stored values a browser changes on the way are left alone on an untouched save' + (withScript ? '' : ', also with no script'), { markup: document(oldBoxes), script: withScript }, async page => {
                const form = Object.fromEntries(new URLSearchParams(await body(page)));
                equal(form['lunara_entity[genres]'], 'Drama & Romance,  Comedy ', 'The browser posts a stored entity back decoded');
                equal(form['lunara_entity[release_date]'], '', 'The browser posts nothing for a stored date that is not a date');
                equal(form['lunara_essay_modules[0][text]'].startsWith('\n<p>'), true, 'The browser drops one leading line break of a text area');
                equal(form['lunara_entity_copy[genres]'], form['lunara_entity[genres]'], 'The hidden copy of an input posts the same value');
                equal(form['lunara_essay_modules_copy[0][text]'], form['lunara_essay_modules[0][text]'], 'The hidden copy of a text area posts the same value');
                equal(await page.locator('.lunara-form-copy input, .lunara-form-copy textarea, .lunara-form-copy select').evaluateAll(nodes => nodes.filter(node => node.offsetParent !== null).length), 0, 'No hidden copy is shown or can take focus');
                const stored = save(await body(page), oldShapes);
                equal(stored.writes, 0, 'The untouched form, as a browser posts it, writes nothing');
                equal(stored.unchanged, true, 'Every stored row is as it was');
            });
        }

        await run('Editing one value keeps the stored text of the values beside it', { markup: document(oldBoxes) }, async page => {
            await page.locator(movie + ' [data-name="release_year"] input').fill('2020');
            await page.locator(essay + ' [data-lunara-row][data-layout="video_spread"] input[name$="[note]"]').fill('A new note');
            const stored = save(await body(page), oldShapes);
            equal(stored.modules, [
                { layout: 'prose', text: '\n\n<p>Starts after a blank line.</p>\n<script>stored()</script> &amp; more ' },
                { layout: 'pullquote', quote: '\r\n\r\nQuote after two line breaks.\n', attribution: 'Tom  &amp; Jerry' },
                { layout: 'video_spread', video: 'youtu.be/dQw4w9WgXcQ', note: 'A new note' }
            ], 'The edited note is stored and every other essay value keeps its stored bytes');
            equal(stored.directors, [32, 31, 999], 'A list the editor did not touch keeps its stored shape and its link to a missing post');
            equal(stored.where_to_watch[0].provider_name, ' Barnes &amp; Noble ', 'A table the editor did not touch keeps its stored text');
        });

        await run('Editing one cell of the provider table keeps the stored text of the cells beside it', { markup: document(oldBoxes) }, async page => {
            await page.locator(watch + ' tbody tr:nth-child(2) input[name$="[url]"]').fill('https://example.test/library-two');
            const stored = save(await body(page), oldShapes);
            equal(stored.where_to_watch[1].url, 'https://example.test/library-two', 'The edited link is stored');
            equal(stored.where_to_watch[0], { provider_name: ' Barnes &amp; Noble ', access_type: 'buy', url: 'www.example.test/bn' }, 'The row beside it keeps its stored entity, its spaces and its link with no scheme');
        });

        await run('A second save on the same page can restore the original values', {}, async page => {
            const director = page.locator(directors + ' [data-lunara-picker-item] input[value="32"]');
            const provider = page.locator(watch + ' tbody tr:first-child input[name$="[provider_name]"]');
            const quote = page.locator(essay + ' [data-layout="pullquote"] textarea[name$="[quote]"]');
            await director.uncheck();
            await provider.fill('Temporary provider');
            await quote.fill('Temporary quote');
            const first = await body(page);
            const interim = save(first);
            equal(interim.directors, ['31'], 'The first save removes one director');
            equal(interim.where_to_watch[0].provider_name, 'Temporary provider', 'The first save changes the provider');
            equal(interim.modules[1].quote, 'Temporary quote', 'The first save changes the quote');

            await director.check();
            await provider.fill('Criterion Channel');
            await quote.fill('Stored quote');
            const restored = saveSequence([first, await body(page)]);
            equal(restored.directors, ['32', '31'], 'The second save stores the restored director in the original order');
            equal(restored.where_to_watch[0].provider_name, 'Criterion Channel', 'The second save stores the restored provider');
            equal(restored.modules[1].quote, 'Stored quote', 'The second save stores the restored quote');
        });

        await run('The provider table adds, moves and removes rows', {}, async page => {
            equal(await page.locator(watch + ' [data-lunara-rows-add]').isVisible(), true, 'The script shows the add-row button');
            equal(await providers(page), ['Criterion Channel', 'Apple TV', ''], 'Stored rows and one blank row are shown');

            await page.locator(watch + ' [data-lunara-rows-add]').click();
            equal((await providers(page)).length, 4, 'A row is added');
            equal(await page.evaluate(() => document.activeElement.name.endsWith('[provider_name]')), true, 'Focus moves to the new row');
            await page.keyboard.type('Mubi');
            await page.locator(watch + ' tbody tr:last-child select').selectOption('stream');
            await page.locator(watch + ' tbody tr:last-child input[name$="[url]"]').fill('https://example.test/mubi');
            equal(await page.locator(watch + ' [data-lunara-rows-status]').textContent(), 'Row added.', 'The addition is announced');
            const names = await page.locator(watch + ' tbody input[name$="[provider_name]"]').evaluateAll(nodes => nodes.map(node => node.name));
            equal(new Set(names).size, names.length, 'Every row has its own input names');
            equal(names.some(name => name.includes('__INDEX__')), false, 'No template placeholder is left in a name');

            // Move the new row to the top: up past the blank row and the two stored rows.
            for (let step = 0; step < 3; step++) {
                await page.locator(tool(watch + ' tbody tr:nth-child(' + (4 - step) + ')', 'up')).click();
            }
            equal((await providers(page))[0], 'Mubi', 'The new row is moved to the top');
            equal(await page.locator(watch + ' [data-lunara-rows-status]').textContent(), 'Row moved.', 'The move is announced');

            // Remove the Criterion row, now second.
            await page.locator(tool(watch + ' tbody tr:nth-child(2)', 'remove')).click();
            equal(await providers(page), ['Mubi', 'Apple TV', ''], 'The removed row is gone');
            equal(await page.evaluate(() => document.activeElement.hasAttribute('data-lunara-rows-add')), true, 'Focus returns to the add-row button');
            equal(await submits(page), 0, 'No button submitted the post');

            const stored = save(await body(page));
            equal(stored.where_to_watch, [
                { provider_name: 'Mubi', access_type: 'stream', url: 'https://example.test/mubi' },
                { provider_name: 'Apple TV', access_type: 'rent', url: 'https://example.test/apple' }
            ], 'The real save stores the rows in the order shown');
        });

        await run('Emptying the provider table posts an empty table', {}, async page => {
            while (await page.locator(watch + ' tbody tr').count()) {
                await page.locator(tool(watch + ' tbody tr:first-child', 'remove')).click();
            }
            const stored = save(await body(page));
            equal(stored.where_to_watch, [], 'The real save stores no provider');
            equal(stored.directors, ['32', '31'], 'The other fields are untouched');
        });

        await run('The director picker searches, adds, reorders and removes', {}, async page => {
            equal(await picked(page), ['Bong Joon Ho:true', 'Greta Gerwig:true'], 'Stored directors are ticked in stored order');
            const search = page.locator(directors + ' [data-lunara-picker-search]');
            await search.fill('s');
            await page.waitForFunction(selector => document.querySelector(selector).textContent === 'Too short.', directors + ' [data-lunara-picker-status]');
            equal(await page.evaluate(() => window.fixture.searches.length), 0, 'One letter runs no search');

            await search.fill('sao');
            await search.press('Enter');
            await page.locator(directors + ' [data-lunara-picker-choice="33"]').waitFor();
            equal(await submits(page), 0, 'Enter in the search box never submits the post');
            equal(await page.evaluate(() => window.fixture.searches[0]), { action: 'lunara_entity_post_search', nonce: 'search-nonce', post_id: '20', post_type: 'person', term: 'sao' }, 'The search sends its nonce, the post being edited and the asked post type');

            await page.locator(directors + ' [data-lunara-picker-choice="33"]').click();
            equal(await picked(page), ['Bong Joon Ho:true', 'Greta Gerwig:true', 'Saoirse Ronan:true'], 'The chosen person is added, ticked');
            equal(await search.inputValue(), '', 'The search box is emptied');
            equal(await page.locator(directors + ' [data-lunara-picker-results]').isHidden(), true, 'The result list is closed');

            // Choosing someone already in the list does not add them twice.
            await page.locator(directors + ' li:nth-child(2) input').uncheck();
            await search.fill('sao');
            await search.press('Enter');
            await page.locator(directors + ' [data-lunara-picker-choice="31"]').click();
            equal(await picked(page), ['Bong Joon Ho:true', 'Greta Gerwig:true', 'Saoirse Ronan:true'], 'An unticked person chosen again is ticked again, not duplicated');
            equal(await page.locator(directors + ' [data-lunara-picker-status]').textContent(), 'Already there.', 'The editor is told');

            await page.locator(tool(directors + ' li:nth-child(3)', 'up')).click();
            await page.locator(tool(directors + ' li:nth-child(2)', 'up')).click();
            await page.locator(directors + ' li:nth-child(2) input').uncheck();
            equal(await picked(page), ['Saoirse Ronan:true', 'Bong Joon Ho:false', 'Greta Gerwig:true'], 'The added person is moved to the top and one is unticked');
            equal(await page.locator(tool(directors + ' li:first-child', 'up')).getAttribute('aria-label'), 'Up: Saoirse Ronan', 'A move button names its row');

            const stored = save(await body(page));
            equal(stored.directors, ['33', '31'], 'The real save stores the ticked people in the order shown');
        });

        await run('A search result is shown as text and a failed search says so', {}, async page => {
            const search = page.locator(directors + ' [data-lunara-picker-search]');
            await search.fill('markup');
            await search.press('Enter');
            await page.locator(directors + ' [data-lunara-picker-choice="41"]').click();
            equal(await page.evaluate(() => window.injected || 0), 0, 'A label with markup is never run');
            equal(await page.locator(directors + ' li:last-child [data-lunara-picker-item-label]').textContent(), '<img src=x onerror="window.injected=1">', 'The label is shown as plain text');
            await search.fill('boom');
            await search.press('Enter');
            await page.waitForFunction(selector => document.querySelector(selector).textContent === 'Search failed.', directors + ' [data-lunara-picker-status]');
            equal(await page.locator(directors + ' [data-lunara-picker-results]').isHidden(), true, 'A failed search shows no list');
        });

        await run('The backdrop field uses the Media Library and can be cleared', {}, async page => {
            const input = page.locator(backdrop + ' [data-lunara-image-id]');
            equal(await input.inputValue(), '301', 'The stored attachment ID is shown');
            equal(await page.locator(backdrop + ' [data-lunara-image-preview] img').count(), 1, 'The stored image is previewed');
            await page.locator(backdrop + ' [data-lunara-image-choose]').click();
            equal(await input.inputValue(), '302', 'The chosen attachment ID is put in the field');
            equal(await page.locator(backdrop + ' [data-lunara-image-preview] img').getAttribute('src'), 'https://lunarafilm.test/uploads/302-medium.jpg', 'The preview shows the chosen image');
            equal(await page.evaluate(() => [window.fixture.media[0].multiple, window.fixture.media[0].library.type]), [false, 'image'], 'The Media Library offers one image');
            equal(save(await body(page)).backdrop_image, '302', 'The real save stores the chosen image');
            await page.locator(backdrop + ' [data-lunara-image-clear]').click();
            equal(await input.inputValue(), '', 'Remove empties the field');
            equal(await page.locator(backdrop + ' [data-lunara-image-preview] img').count(), 0, 'Remove clears the preview');
            equal(save(await body(page)).backdrop_image, '', 'The real save clears the backdrop');
        });

        await run('Without the Media Library the image button leads to the ID field', { media: false }, async page => {
            await page.locator(backdrop + ' [data-lunara-image-choose]').click();
            equal(await page.evaluate(() => document.activeElement.hasAttribute('data-lunara-image-id')), true, 'Focus moves to the attachment ID field');
            await page.locator(backdrop + ' [data-lunara-image-id]').fill('302');
            equal(await page.locator(backdrop + ' [data-lunara-image-preview] img').count(), 0, 'A typed ID drops the stale preview');
            equal(save(await body(page)).backdrop_image, '302', 'The real save stores the typed image ID');
        });

        await run('The Essay Builder adds, moves and removes modules', {}, async page => {
            equal(await page.locator(essay + ' [data-lunara-rows-controls]').isVisible(), true, 'The script shows the add-module control');
            equal(await layouts(page), ['prose', 'pullquote', 'inset_frame'], 'Stored modules are shown in order');

            await page.locator(essay + ' [data-lunara-rows-kind]').selectOption('cinema_banner');
            await page.locator(essay + ' [data-lunara-rows-add]').click();
            equal(await layouts(page), ['prose', 'pullquote', 'inset_frame', 'cinema_banner'], 'A module of the chosen layout is added');
            const banner = essay + ' [data-lunara-row][data-layout="cinema_banner"]';
            equal(await page.locator(banner + ' [data-lunara-image-choose]').isVisible(), true, 'The new module has a working image button');
            await page.locator(banner + ' [data-lunara-image-choose]').click();
            await page.locator(banner + ' input[name$="[kicker]"]').fill('CODA');

            await page.locator(essay + ' [data-lunara-rows-kind]').selectOption('prose');
            await page.locator(essay + ' [data-lunara-rows-add]').click();
            await page.locator(essay + ' [data-lunara-row]:last-child textarea').fill('A new passage.\n\nSecond paragraph.');

            // Banner to the top, then drop the stored pull-quote.
            for (let step = 0; step < 3; step++) {
                await page.locator(tool(banner, 'up')).click();
            }
            await page.locator(tool(essay + ' [data-lunara-row][data-layout="pullquote"]', 'remove')).click();
            await page.locator(tool(essay + ' [data-lunara-row][data-layout="inset_frame"]', 'down')).click();
            equal(await layouts(page), ['cinema_banner', 'prose', 'prose', 'inset_frame'], 'The modules are in the edited order');
            equal(await page.locator(tool(banner, 'remove')).getAttribute('aria-label'), 'Remove: Cinematic Banner', 'A remove button names its module');
            equal(await submits(page), 0, 'No button submitted the post');

            const stored = save(await body(page));
            equal(stored.modules, [
                { layout: 'cinema_banner', image: '302', kicker: 'CODA', title: '' },
                { layout: 'prose', text: '<p>Stored passage.</p>' },
                { layout: 'prose', text: 'A new passage.\n\nSecond paragraph.' },
                { layout: 'inset_frame', image: '302', caption: 'Stored caption', side: 'left' }
            ], 'The real save stores the modules in the order shown, with their values');
            equal(stored.where_to_watch.length, 2, 'The Film Dossier fields in the same form are untouched');
        });

        await run('The Essay Builder stops at twenty modules', {}, async page => {
            for (let step = 0; step < 20; step++) {
                await page.locator(essay + ' [data-lunara-rows-add]').click();
            }
            equal((await layouts(page)).length, 20, 'The twenty-first module is not added');
            equal(await page.locator(essay + ' [data-lunara-rows-status]').textContent(), 'Limit reached.', 'The editor is told why');
        });
    } finally {
        await browser.close();
    }
    console.log('Meta fields browser: ' + checks + ' checks, ' + passed + ' passing cases, ' + failures.length + ' failed cases.');
    process.exitCode = failures.length ? 1 : 0;
})().catch(error => { console.error(error); process.exitCode = 1; });
