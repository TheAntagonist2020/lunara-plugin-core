'use strict';

// Run the shipped editor scripts against the real Debrief Studio markup.
// The markup comes from the shipped PHP (tests/fixtures/debrief-studio-editor.php).
// Every request is answered inside the page; nothing leaves the browser and
// nothing is saved.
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
const asset = name => path.join(__dirname, '../assets/js', name);
const studio = execFileSync('php', [path.join(__dirname, 'fixtures/debrief-studio-editor.php')], { encoding: 'utf8' });

// The Review form as the Classic Editor lays it out: the body, the workspace
// shell, then the meta boxes. The Review Intake root is a bounded stand-in.
const page_markup = ({ body = 'Saved review body.' } = {}) => '<!doctype html><html><body><form id="post">' +
    '<input id="title" name="post_title" value="Saved review">' +
    '<textarea id="content" name="content">' + body + '</textarea>' +
    studio +
    '<section id="lunara_review_draft_import" class="postbox" data-lunara-review-import data-review-id="99">' +
    '<input type="file" data-lunara-review-import-file>' +
    '<textarea data-lunara-review-import-html>&lt;p&gt;Independent import source.&lt;/p&gt;</textarea>' +
    '<button type="button" data-lunara-review-import-preview>Preview</button>' +
    '<button type="button" data-lunara-review-import-apply disabled>Apply</button>' +
    '<p data-lunara-review-import-status></p><p data-lunara-review-import-alert hidden></p>' +
    '<p data-lunara-review-live-harvest-status></p>' +
    '</section>' +
    '<button type="submit" id="publish">Update</button>' +
    '</form></body></html>';

const film = role => '[data-lunara-debrief-film-field][data-role="' + role + '"]';
const picker = role => film(role) + ' select[data-lunara-debrief-movie]';
const search = role => film(role) + ' [data-lunara-debrief-movie-search]';
const results = role => film(role) + ' [data-lunara-debrief-movie-results]';
const status = role => film(role) + ' [data-lunara-debrief-movie-status]';

(async () => {
    const browser = await chromium.launch({ headless: true, executablePath });
    let checks = 0;
    let passed = 0;
    const failures = [];
    const equal = (actual, expected, message) => { assert.deepEqual(actual, expected, message); checks++; };
    const matches = (actual, expected, message) => { assert.match(actual, expected, message); checks++; };

    async function fixture(settings = {}) {
        const page = await browser.newPage();
        page.setDefaultTimeout(4000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.route('http://lunara-editor.test/**', route => route.fulfill({ contentType: 'text/html', body: page_markup(settings) }));
        await page.goto('http://lunara-editor.test/fixture');
        await page.evaluate(() => {
            const json = (body, ok = true) => Promise.resolve({ ok, json: async () => body });
            const films = {
                god: [
                    { id: 21, title: 'The Godfather', year: '1972', imdb_title_id: 'tt0068646', status: 'publish', label: 'The Godfather (1972)' },
                    { id: 14, title: 'Draft Film', year: '2025', imdb_title_id: 'tt0000014', status: 'draft', label: 'Draft Film (2025) - Draft' }
                ],
                godf: [{ id: 21, title: 'The Godfather', year: '1972', imdb_title_id: 'tt0068646', status: 'publish', label: 'The Godfather (1972)' }],
                slow: [{ id: 31, title: 'Slow Film', year: '1999', imdb_title_id: 'tt0000031', status: 'publish', label: 'Slow Film (1999)' }],
                markup: [{ id: 41, title: '<img src=x onerror=alert(1)>', year: '', imdb_title_id: '', status: 'publish', label: '<img src=x onerror="window.injected=1">' }]
            };
            window.LunaraDebriefStudio = {
                ajaxUrl: '/wp-admin/admin-ajax.php', action: 'lunara_debrief_studio_movie_search', nonce: 'search-nonce', reviewId: 99,
                strings: { tooShort: 'Too short.', searching: 'Searching.', none: 'No match.', found: 'Choose one.', selected: 'Selected.', failed: 'Search failed.', draft: 'Draft' }
            };
            window.LunaraMovieImportAdmin = { reviewId: 99, nonce: 'rest-nonce', restBase: '/movie-import/' };
            window.LunaraReviewDraftImport = { reviewId: 99, restBase: '/review-import/', nonce: 'rest-nonce' };
            window.fixture = { searches: [], rest: [], submits: 0, changes: [], slow: null };
            document.getElementById('post').addEventListener('submit', event => { event.preventDefault(); window.fixture.submits++; });
            // Changes of posted Review fields, as an editor script on the form sees them.
            document.getElementById('post').addEventListener('change', event => { if (event.target.name) window.fixture.changes.push(event.target.name); });
            window.fetch = (url, options) => {
                if (url === '/wp-admin/admin-ajax.php') {
                    const request = Object.fromEntries(new URLSearchParams(options.body));
                    window.fixture.searches.push(request);
                    if (request.term === 'boom') return json({ success: false, data: { message: 'Forbidden' } }, false);
                    if (request.term === 'slow') return new Promise(resolve => { window.fixture.slow = () => resolve({ ok: true, json: async () => ({ success: true, data: { movies: films.slow } }) }); });
                    return json({ success: true, data: { movies: films[request.term] || [] } });
                }
                window.fixture.rest.push({ url, payload: JSON.parse(options.body) });
                if (url === '/movie-import/lookup') return json({ candidate: { imdb_title_id: 'tt0068646', title: 'The Godfather', year: 1972 } });
                if (url === '/movie-import/import') return json({ movie: { id: 701, title: 'The Godfather', status: 'draft', edit_url: '/wp-admin/post.php?post=701&action=edit' } });
                if (url === '/review-import/harvest-preview') return json({
                    valid: true, found: true, legacyFields: {},
                    reasonFields: { theme_echo: 'Harvested theme reason.', counter_program: 'Harvested counter reason.', career_context: 'Harvested career reason.' },
                    debriefPreviewHtml: '<div class="lunara-pair-preview">Harvested rich preview</div>'
                });
                return json({ valid: true, existing: { content: false }, alreadyImported: false });
            };
        });
        for (const script of settings.scripts || ['lunara-debrief-studio.js', 'lunara-movie-import-admin.js', 'lunara-review-draft-import-admin.js', 'lunara-review-workspace.js']) {
            await page.addScriptTag({ path: asset(script) });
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

    const searches = page => page.evaluate(() => window.fixture.searches);
    async function type(page, role, term) {
        await page.locator(search(role)).fill(term);
    }
    async function openDebrief(page) {
        await page.locator('[data-lunara-review-tab="debrief"]').click();
    }

    try {
        await run('The workspace Debrief tab holds the native Studio box', {}, async page => {
            equal(await page.locator('[data-lunara-review-tab="debrief"]').isHidden(), false, 'The Debrief tab is offered');
            equal(await page.locator('#lunara-review-workspace-panel-debrief > #lunara_debrief_studio').count(), 1, 'The Studio box is moved into the Debrief panel, not cloned');
            equal(await page.locator('#lunara_debrief_studio').count(), 1, 'There is one Studio box');
            equal(await page.locator('#lunara_debrief_studio').evaluate(node => node.classList.contains('closed')), false, 'A collapsed Studio box is opened inside the workspace');
            await openDebrief(page);
            equal(await page.locator(picker('theme_echo')).isVisible(), true, 'The Debrief tab shows the film pickers');
            equal(await page.locator('#lunara-review-workspace-panel-intake').isHidden(), true, 'Only the chosen section is shown');
        });

        await run('Without the Studio box the workspace hides its Debrief tab', { scripts: [] }, async page => {
            await page.evaluate(() => document.getElementById('lunara_debrief_studio').remove());
            await page.addScriptTag({ path: asset('lunara-review-workspace.js') });
            equal(await page.locator('[data-lunara-review-tab="debrief"]').isHidden(), true, 'No Studio box, no Debrief tab');
            equal(await page.locator('[data-lunara-review-tab="intake"]').isHidden(), false, 'The other sections still work');
        });

        await run('The saved film submits with no script at all', { scripts: [] }, async page => {
            const posted = await page.evaluate(() => Array.from(new FormData(document.getElementById('post')).entries()));
            const studioFields = posted.filter(([name]) => name.startsWith('lunara_debrief_studio['));
            equal(studioFields.length, 8, 'The form posts the eight Studio fields');
            equal(Object.fromEntries(studioFields)['lunara_debrief_studio[theme_echo_movie]'], '11', 'The saved film is posted from the plain select');
            equal(Object.fromEntries(studioFields)['lunara_debrief_studio[theme_echo_note]'], 'Saved theme reason.', 'The saved reason is posted from the plain textarea');
            equal(posted.filter(([name]) => name === 'lunara_debrief_studio_nonce').length, 1, 'The Studio nonce is posted once');
            equal(await page.locator(picker('theme_echo') + ' option:checked').textContent(), 'Theme Film (2020)', 'The saved film is named in the select');
        });

        await run('Searching and choosing a Film Dossier fills the select', {}, async page => {
            await openDebrief(page);
            await type(page, 'counter_program', 'g');
            await page.waitForFunction(selector => document.querySelector(selector).textContent === 'Too short.', status('counter_program'));
            await page.waitForTimeout(400);
            equal(await searches(page), [], 'One character sends no request');

            await type(page, 'counter_program', 'god');
            await page.locator(results('counter_program') + ' button').first().waitFor();
            equal(await searches(page), [{ action: 'lunara_debrief_studio_movie_search', nonce: 'search-nonce', review_id: '99', term: 'god' }], 'One debounced request carries the action, the nonce, the Review and the term');
            equal(await page.locator(results('counter_program') + ' button').count(), 2, 'Each match is one button');
            matches(await page.locator(results('counter_program') + ' button').nth(1).textContent(), /Draft Film \(2025\) - Draft.*tt0000014 \| Draft/, 'A draft match says so');
            equal(await page.locator(status('counter_program')).textContent(), 'Choose one.', 'The status announces the list');
            equal(await page.locator(results('theme_echo')).isHidden(), true, 'Only the searched field opens its list');

            await page.locator(results('counter_program') + ' button').nth(1).click();
            equal(await page.locator(picker('counter_program')).inputValue(), '14', 'The chosen film is the select value');
            equal(await page.locator(picker('counter_program') + ' option:checked').textContent(), 'Draft Film (2025) - Draft', 'The chosen film is named in the select');
            equal(await page.locator(picker('counter_program') + ' option:checked').getAttribute('data-status'), 'draft', 'The chosen draft option carries data-status="draft"');
            equal(await page.locator(picker('counter_program') + ' option:checked').getAttribute('data-imdb-id'), 'tt0000014', 'The chosen option carries data-imdb-id');
            equal(await page.locator(picker('counter_program') + ' option:checked').getAttribute('data-public'), '0', 'The chosen draft option carries data-public="0"');
            equal(await page.locator(results('counter_program')).isHidden(), true, 'The list closes after a choice');
            equal(await page.locator(search('counter_program')).inputValue(), '', 'The search box is cleared after a choice');
            equal(await page.locator(status('counter_program')).textContent(), 'Selected.', 'The status confirms the choice');
            equal(await page.evaluate(() => window.fixture.changes), ['lunara_debrief_studio[counter_program_movie]'], 'The choice is one change of the select, so the editor knows the Review is unsaved');
            equal(await page.locator(picker('theme_echo')).inputValue(), '11', 'Another pairing keeps its film');
            equal(await page.evaluate(() => window.fixture.submits), 0, 'Choosing a film never submits the Review');

            const posted = await page.evaluate(() => Array.from(new FormData(document.getElementById('post')).entries()));
            equal(Object.fromEntries(posted)['lunara_debrief_studio[counter_program_movie]'], '14', 'The chosen film is what the Review form posts');
            equal(posted.filter(([name, value]) => name === '' || value === 'god').length, 0, 'The search box is never posted');

            await page.locator(picker('counter_program')).selectOption('');
            equal(await page.locator(picker('counter_program')).inputValue(), '', 'A pairing can be cleared with the plain select');
        });

        await run('Enter searches at once and never saves the Review', {}, async page => {
            await openDebrief(page);
            await page.locator(search('theme_echo')).focus();
            await page.keyboard.type('godf');
            await page.keyboard.press('Enter');
            await page.locator(results('theme_echo') + ' button').first().waitFor();
            equal(await page.evaluate(() => window.fixture.submits), 0, 'Enter in the search box does not submit the Review form');
            equal((await searches(page)).map(request => request.term), ['godf'], 'Enter and the debounce together send one request');
            await page.waitForTimeout(400);
            equal((await searches(page)).length, 1, 'The debounced request was cancelled by Enter');

            await page.keyboard.press('Escape');
            equal(await page.locator(results('theme_echo')).isHidden(), true, 'Escape closes the list');
            equal(await page.locator(picker('theme_echo')).inputValue(), '11', 'Escape keeps the saved film');
            equal(await page.evaluate(selector => document.activeElement === document.querySelector(selector), search('theme_echo')), true, 'Focus returns to the search box');
        });

        await run('A slow, failed or empty answer never shows the wrong films', {}, async page => {
            await openDebrief(page);
            await type(page, 'career_context', 'slow');
            await page.waitForFunction(() => !!window.fixture.slow);
            await type(page, 'career_context', 'god');
            await page.locator(results('career_context') + ' button').first().waitFor();
            await page.evaluate(() => window.fixture.slow());
            await page.waitForTimeout(50);
            equal(await page.locator(results('career_context') + ' button').first().getAttribute('data-lunara-debrief-movie-choice'), '21', 'A late answer to an older search is ignored');

            await type(page, 'career_context', 'boom');
            await page.waitForFunction(selector => document.querySelector(selector).textContent === 'Search failed.', status('career_context'));
            equal(await page.locator(results('career_context')).isHidden(), true, 'A failed search closes the list');
            equal(await page.locator(results('career_context') + ' button').count(), 0, 'A failed search shows no stale films');

            await type(page, 'career_context', 'nothing here');
            await page.waitForFunction(selector => document.querySelector(selector).textContent === 'No match.', status('career_context'));
            equal(await page.locator(results('career_context')).isHidden(), true, 'An empty answer shows no list');

            await type(page, 'career_context', 'markup');
            await page.locator(results('career_context') + ' button').first().waitFor();
            equal(await page.locator(results('career_context') + ' img').count(), 0, 'A film title is shown as text, never as markup');
            await page.locator(results('career_context') + ' button').first().click();
            equal(await page.locator(picker('career_context') + ' option:checked').textContent(), '<img src=x onerror="window.injected=1">', 'The chosen label is text in the select');
            equal(await page.evaluate(() => window.injected), undefined, 'No markup from a search answer runs');
        });

        await run('Typing a search is not an unsaved edit; choosing a film is', {}, async page => {
            await openDebrief(page);
            await type(page, 'counter_program', 'god');
            await page.locator(results('counter_program') + ' button').first().waitFor();
            await page.locator('[data-lunara-review-tab="intake"]').click();
            await page.locator('[data-lunara-review-import-preview]').click();
            await page.waitForFunction(() => window.fixture.rest.some(request => request.url === '/review-import/preview'));
            equal(await page.locator('[data-lunara-review-import-alert]').isHidden(), true, 'Review Intake still previews after a search that chose nothing');

            await openDebrief(page);
            await page.locator(results('counter_program') + ' button').first().click();
            const before = await page.evaluate(() => window.fixture.rest.length);
            await page.locator('[data-lunara-review-tab="intake"]').click();
            await page.locator('[data-lunara-review-import-preview]').click();
            await page.waitForFunction(() => !document.querySelector('[data-lunara-review-import-alert]').hidden);
            matches(await page.locator('[data-lunara-review-import-alert]').textContent(), /Save the Review draft/, 'A chosen film is an unsaved edit, so Review Intake asks for a save first');
            equal(await page.evaluate(() => window.fixture.rest.length), before, 'No import request is sent over an unsaved film choice');
        });

        await run('The importer launcher selects its new Film Dossier in the native picker', {}, async page => {
            await openDebrief(page);
            const launcher = film('counter_program') + ' [data-lunara-movie-import-launcher]';
            await page.locator(launcher + ' [data-lunara-movie-import-open]').click();
            await page.locator(launcher + ' dialog[open]').waitFor();
            await page.locator(launcher + ' [data-lunara-imdb-input]').fill('tt0068646');
            await page.locator(launcher + ' [data-lunara-movie-lookup]').click();
            await page.locator(launcher + ' [data-lunara-movie-import-draft]').click();
            await page.waitForFunction(selector => document.querySelector(selector).getAttribute('data-state') === 'imported', launcher);
            equal(await page.evaluate(() => window.fixture.rest.map(request => [request.url, request.payload.role, request.payload.review_id])), [['/movie-import/lookup', 'counter_program', 99], ['/movie-import/import', 'counter_program', 99]], 'The launcher looks up and imports for its own role');
            equal(await page.locator(picker('counter_program')).inputValue(), '701', 'The imported Film Dossier is selected in that pairing');
            equal(await page.locator(picker('counter_program') + ' option:checked').textContent(), 'The Godfather - Draft', 'The imported draft is named in the select');
            equal(await page.locator(picker('theme_echo')).inputValue(), '11', 'The other pairings keep their films');
            equal(await page.locator(picker('career_context')).inputValue(), '', 'An empty pairing stays empty');
            equal(await page.evaluate(() => window.fixture.changes), ['lunara_debrief_studio[counter_program_movie]'], 'The import is one change of that select');
            equal(await page.evaluate(() => window.fixture.submits), 0, 'Importing never submits the Review');
        });

        await run('A Debrief typed in the body fills the empty native reason fields', { body: 'Review text.\n\nLUNARA DEBRIEF\nEcho: a film.' }, async page => {
            const reason = role => '[data-key="field_lunara_review_' + role + '_note"] textarea';
            await page.waitForFunction(selector => document.querySelector(selector).value !== '', reason('counter_program'));
            equal(await page.evaluate(() => window.fixture.rest.map(request => request.url)), ['/review-import/harvest-preview'], 'The body is read once');
            equal(await page.locator(reason('counter_program')).inputValue(), 'Harvested counter reason.', 'An empty reason is filled');
            equal(await page.locator(reason('career_context')).inputValue(), 'Harvested career reason.', 'Every empty reason is filled');
            equal(await page.locator(reason('theme_echo')).inputValue(), 'Saved theme reason.', 'A reason an editor already saved is kept');
            const slot = '[data-key="field_lunara_review_debrief_preview"] [data-lunara-debrief-preview]';
            matches(await page.locator(slot).textContent(), /Live Preview.*Harvested rich preview/s, 'The live preview replaces the saved preview in the Studio slot');
            const posted = Object.fromEntries(await page.evaluate(() => Array.from(new FormData(document.getElementById('post')).entries())));
            equal(posted['lunara_debrief_studio[counter_program_note]'], 'Harvested counter reason.', 'The filled reason is what the Review form posts');
        });
    } finally {
        await browser.close();
    }
    console.log('Debrief Studio browser: ' + checks + ' checks, ' + passed + ' passing cases, ' + failures.length + ' failed cases.');
    process.exitCode = failures.length ? 1 : 0;
})().catch(error => { console.error(error); process.exitCode = 1; });
