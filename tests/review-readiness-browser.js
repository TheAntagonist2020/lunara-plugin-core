'use strict';

// Browser behavior test for the live Press & Debrief Readiness Guard in
// Review Workspace. Renders real PHP Workspace + Debrief Studio markup and
// exercises live DOM transitions in Chromium without network requests.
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

const noteCases = JSON.parse(fs.readFileSync(path.join(__dirname, 'debrief-note-cases.json'), 'utf8'));
const asset = name => path.join(__dirname, '../assets/js', name);
const studioMarkup = execFileSync('php', [path.join(__dirname, 'fixtures/debrief-studio-editor.php')], { encoding: 'utf8' });

const words = (count, token = 'cinema') => Array.from({ length: count }, () => token).join(' ');

const buildPage = ({ body = 'Short initial draft.', score = '', imdb = '', screening = '' } = {}) =>
    '<!doctype html><html><body><form id="post">' +
    '<div id="post-body-content">' +
    '<input id="title" name="post_title" value="Test Review">' +
    '<textarea id="content" name="content">' + body + '</textarea>' +
    '</div>' +
    studioMarkup +
    '<section id="lunara_debrief_meta" class="postbox"><div class="inside">' +
    '<input type="text" id="lunara_score" name="lunara_score" value="' + score + '">' +
    '<input type="text" id="lunara_imdb_title_id" name="lunara_imdb_title_id" value="' + imdb + '">' +
    '<textarea id="lunara_screening_note" name="lunara_screening_note">' + screening + '</textarea>' +
    '</div></section>' +
    '<button type="submit" id="publish">Publish</button>' +
    '</form></body></html>';

(async () => {
    const browser = await chromium.launch({ headless: true, executablePath });
    let checks = 0;
    let passed = 0;
    const failures = [];
    const equal = (actual, expected, message) => { assert.deepEqual(actual, expected, message); checks++; };
    const matches = (actual, expected, message) => { assert.match(actual, expected, message); checks++; };

    async function openFixture(opts = {}) {
        const page = await browser.newPage();
        page.setDefaultTimeout(4000);
        // The page comes from this file, so its load tests nothing. On a busy machine it can take Chrome more than 4 seconds.
        page.setDefaultNavigationTimeout(30000);
        const errors = [];
        page.on('pageerror', err => errors.push(err.message));
        await page.route('http://lunara-readiness.test/**', route => route.fulfill({ contentType: 'text/html', body: buildPage(opts) }));
        await page.goto('http://lunara-readiness.test/edit');
        await page.evaluate(() => {
            window.readinessChanges = [];
            document.getElementById('post').addEventListener('change', event => {
                if (event.target && event.target.name) {
                    window.readinessChanges.push(event.target.name);
                }
            });
            // Offer additional published + draft film options in the real Studio selects so we can switch them like an editor.
            const extraOptions = [
                { value: '11', label: 'Theme Film (2020)', imdb: 'tt0000011' },
                { value: '12', label: 'Counter Film (2015)', imdb: 'tt0000012' },
                { value: '13', label: 'Career Film (2010)', imdb: 'tt0000013' },
                { value: '14', label: 'Draft Film (2025) - Draft', imdb: 'tt0000014' },
                { value: '10', label: 'Source Film (2024)', imdb: 'tt0000010' }
            ];
            ['theme_echo', 'counter_program', 'career_context'].forEach(role => {
                const select = document.querySelector('#lunara-debrief-' + role + '_movie');
                if (!select) return;
                extraOptions.forEach(opt => {
                    if (!select.querySelector('option[value="' + opt.value + '"]')) {
                        const node = document.createElement('option');
                        node.value = opt.value;
                        node.textContent = opt.label;
                        node.setAttribute('data-imdb-id', opt.imdb);
                        select.appendChild(node);
                    }
                });
            });
        });
        await page.addScriptTag({ path: asset('lunara-review-workspace.js') });
        return { page, errors };
    }

    async function run(name, opts, fn) {
        let ctx;
        try {
            ctx = await openFixture(opts);
            await fn(ctx.page);
            equal(ctx.errors, [], 'No unhandled browser errors');
            passed++;
            console.log('PASS: ' + name);
        } catch (err) {
            failures.push(name);
            console.error('FAIL: ' + name + ': ' + err.message);
        } finally {
            if (ctx) await ctx.page.close();
        }
    }

    const itemStatus = (page, key) => page.locator('[data-lunara-readiness-item="' + key + '"]').getAttribute('data-status');
    const itemSummary = (page, key) => page.locator('[data-lunara-readiness-item="' + key + '"] [data-lunara-readiness-summary]').textContent();

    try {
        await run('Live readiness tracks 300 words (stripping inline Debrief), 0-5 half-stars, IMDb ID, 3-of-3 pairings, and optional screening note', {}, async page => {
            equal(await page.locator('[data-lunara-review-readiness]').getAttribute('data-state'), 'attention', 'Incomplete review starts in attention state');
            equal(await page.locator('[data-lunara-review-readiness] input, [data-lunara-review-readiness] select, [data-lunara-review-readiness] textarea').count(), 0, 'Readiness panel contains zero form inputs');
            equal(await page.evaluate(() => window.readinessChanges), [], 'Initializing live readiness emits zero synthetic change events');
            equal(await page.locator('[data-lunara-review-tab="debrief"]').textContent().then(t => t.includes('Theme Echo, Counter Program, and Career Context')), true, 'Debrief tab advertises full canonical role labels');

            // 1. Word count: 299 prose words + 40 inline Debrief words must stay failing; 300 prose words passes.
            await page.locator('#content').fill(words(299) + '\n\nLUNARA DEBRIEF\nTheme Echo: ' + words(40));
            equal(await itemStatus(page, 'word_count'), 'fail', '299 prose words plus inline Debrief still fails 300-word floor');
            matches(await itemSummary(page, 'word_count'), /299 \/ 300 words/, 'Word summary reports exact 299 / 300');

            await page.locator('#content').fill(words(300) + '\n\nLUNARA DEBRIEF\nTheme Echo: ' + words(40));
            equal(await itemStatus(page, 'word_count'), 'pass', '300 prose words passes word count');

            // 2. Score & IMDb via Jump to Details tab.
            await page.locator('[data-lunara-readiness-item="score"] [data-lunara-readiness-jump="details"]').click();
            equal(await page.locator('#lunara-review-workspace-panel-details').isHidden(), false, 'Jump button opens Film Details tab');

            await page.locator('#lunara_score').fill('3.25');
            equal(await itemStatus(page, 'score'), 'fail', 'Non-half-star score 3.25 fails');
            await page.locator('#lunara_score').fill('0');
            equal(await itemStatus(page, 'score'), 'pass', 'Numeric zero score 0 passes');
            matches(await itemSummary(page, 'score'), /0\/5/, 'Zero score formats as 0/5');
            await page.locator('#lunara_score').fill('4.5');
            equal(await itemStatus(page, 'score'), 'pass', 'Half-star score 4.5 passes');

            await page.locator('#lunara_imdb_title_id').fill('tt12345');
            equal(await itemStatus(page, 'imdb_id'), 'fail', '5-digit IMDb ID fails');
            await page.locator('#lunara_imdb_title_id').fill('tt1234567890');
            equal(await itemStatus(page, 'imdb_id'), 'pass', '10-digit IMDb ID passes');

            // Optional screening disclosure flips advisory <-> pass without blocking overall readiness.
            equal(await itemStatus(page, 'screening_note'), 'advisory', 'Empty screening note starts advisory');
            await page.locator('#lunara_screening_note').fill('Screened via official festival link.');
            equal(await itemStatus(page, 'screening_note'), 'pass', 'Filled screening note reports pass');
            await page.locator('#lunara_screening_note').fill('');
            equal(await itemStatus(page, 'screening_note'), 'advisory', 'Cleared screening note returns to advisory');

            // 3. Jump to Debrief tab and test draft, duplicate, self-pair, and complete 3-of-3 transitions.
            await page.locator('[data-lunara-readiness-item="debrief"] [data-lunara-readiness-jump="debrief"]').click();
            equal(await page.locator('#lunara-review-workspace-panel-debrief').isHidden(), false, 'Jump button opens Debrief tab');

            // A missing third film keeps debrief failing. A draft film has an identity, so it counts.
            await page.locator('#lunara-debrief-counter_program_movie').selectOption('14');
            await page.locator('#lunara-debrief-counter_program_note').fill('Counter reason.');
            await page.locator('#lunara-debrief-career_context_movie').selectOption('');
            await page.locator('#lunara-debrief-career_context_note').fill('Career reason without a film.');
            equal(await itemStatus(page, 'debrief'), 'fail', 'A missing companion film keeps Debrief readiness failing');
            matches(await itemSummary(page, 'debrief'), /2 of 3 pairings complete — needs Career Context/, 'Only the missing film is named');
            await page.locator('#lunara-debrief-career_context_movie').selectOption('13');
            equal(await itemStatus(page, 'debrief'), 'pass', 'A Draft companion movie with an IMDb ID counts');

            // Duplicate film (11 reused in Counter Program) keeps debrief failing.
            await page.locator('#lunara-debrief-counter_program_movie').selectOption('11');
            equal(await itemStatus(page, 'debrief'), 'fail', 'A duplicate companion movie fails Debrief readiness');

            // Self-pairing (reviewed movie 10 in Counter Program) keeps debrief failing.
            await page.locator('#lunara-debrief-counter_program_movie').selectOption('10');
            equal(await itemStatus(page, 'debrief'), 'fail', 'Pairing the reviewed film with itself fails Debrief readiness');

            // Selecting distinct published film 12 completes 3-of-3 and flips the overall guard to Ready!
            await page.locator('#lunara-debrief-counter_program_movie').selectOption('12');
            equal(await itemStatus(page, 'debrief'), 'pass', '3 distinct published pairings with reasons passes Debrief readiness');
            matches(await itemSummary(page, 'debrief'), /Theme Echo, Counter Program, Career Context/, 'Summary names full canonical roles');
            equal(await page.locator('[data-lunara-review-readiness]').getAttribute('data-state'), 'ready', 'Overall readiness transitions to ready once all 4 required checks pass');
            equal(await page.locator('[data-lunara-readiness-badge]').textContent(), '4 / 4 Ready', 'Badge reports 4 / 4 Ready');
        });

        await run('HTML5 named entities, double-encoded entities, invalid numeric code points, canonical Debrief headings, enclosing shortcodes, and < > prose match PHP with zero pageerrors', {}, async page => {
            // 20 smart-quoted phrases + 240 words = 260 real words (must NOT inflate to 300+).
            const tinymce260 = '<p>' + Array.from({ length: 20 }, () => '&ldquo;film&rdquo;').join(' ') + ' ' + words(240) + '</p>';
            await page.locator('#content').fill(tinymce260);
            equal(await itemStatus(page, 'word_count'), 'fail', '260 prose words with HTML5 named quotes must fail 300-word floor');
            matches(await itemSummary(page, 'word_count'), /^260 \/ 300 words/, 'HTML5 named entities count identically to PHP (260, not inflated)');

            // Accented entities + ellipses + smart quotes.
            await page.locator('#content').fill('<p>&ldquo;Cinema&rdquo; &lsquo;art&rsquo; Chlo&eacute;&rsquo;s na&iuml;ve r&eacute;sum&eacute; wait&hellip;really</p>');
            matches(await itemSummary(page, 'word_count'), /^7 \/ 300 words/, 'Named HTML5 accented/ellipsis entities count strictly 7 words');

            // Double-encoded entities must not double-decode (&amp; stays single pass = 6 words, matching PHP).
            await page.locator('#content').fill('<p>&amp;nbsp; &amp;#8217; &amp;lt;tag&amp;gt; real</p>');
            matches(await itemSummary(page, 'word_count'), /^6 \/ 300 words/, 'Double-encoded entities single-decode cleanly to 6 words');

            // Out-of-range numeric entities + textarea breakout XSS must never throw RangeError or execute markup.
            await page.locator('#content').fill('<p>Broken &#9999999; and &#x110000; </textarea><img src=x onerror="window.__readinessXss=1"> ' + words(298) + '</p>');
            equal(await itemStatus(page, 'word_count'), 'pass', 'Out-of-range numeric entities keep live readiness updating without crashing');
            equal(await page.evaluate(() => window.__readinessXss), undefined, 'Inert textarea entity decoder never executes HTML payloads');

            // Canonical "The Lunara Film Debrief", trailing colon, bare <em>, and Shift+Enter <p>...<br> stripped; mid-sentence prose preserved.
            for (const heading of [
                '<h2>The Lunara Film Debrief</h2>',
                '<p><strong>THE LUNARA FILM DEBRIEF</strong></p>',
                '<p><strong>LUNARA DEBRIEF:</strong></p>',
                '<em>LUNARA DEBRIEF</em>',
                '<p>LUNARA DEBRIEF<br>Theme Echo: ' + words(150) + '</p>'
            ]) {
                await page.locator('#content').fill('<p>' + words(200) + '</p>' + heading + '<p>' + words(150) + '</p>');
                matches(await itemSummary(page, 'word_count'), /^200 \/ 300 words/, 'Inline Debrief variant stripped cleanly: ' + heading.slice(0, 32));
            }
            await page.locator('#content').fill('<p>In this review, the Lunara Film Debrief pairings highlight the director\'s range.</p>');
            matches(await itemSummary(page, 'word_count'), /^12 \/ 300 words/, 'Mid-sentence prose mention of Lunara Film Debrief is preserved');

            // Enclosing shortcodes, HTML5 script closing whitespace, and prose comparison operators.
            await page.locator('#content').fill('[caption id="1"]Five caption words[/caption]<script>var x = "ten fake words";</script ><p>Score < 3 and > 1 in theaters</p>');
            matches(await itemSummary(page, 'word_count'), /^6 \/ 300 words/, 'Enclosing shortcodes and script tags with whitespace are stripped while < and > prose keeps 6 words');
        });

        await run('Strict IMDb validation and exact 0-5 half-star score parity reject trailing garbage, non-IMDb URLs, and float epsilon drift', {}, async page => {
            for (const badImdb of ['tt1234567 extra garbage', 'tt1234567 tt7654321', 'https://evil.test/tt1234567', 'javascript:alert(1)//tt1234567', 'see tt1234567 soon']) {
                await page.locator('#lunara_imdb_title_id').fill(badImdb);
                equal(await itemStatus(page, 'imdb_id'), 'fail', 'Malformed IMDb input rejected: ' + badImdb);
            }
            for (const goodImdb of ['tt1234567.', 'https://www.imdb.com/title/tt1234567/', 'http://m.imdb.com/title/TT1234567890?ref_=fn_al_tt_1']) {
                await page.locator('#lunara_imdb_title_id').fill(goodImdb);
                equal(await itemStatus(page, 'imdb_id'), 'pass', 'Canonical IMDb URL accepted: ' + goodImdb);
            }

            for (const badScore of ['3.500001', '0.000001', '4.999999', '-0', '1e0', '5.5', '3.50000000001']) {
                await page.locator('#lunara_score').fill(badScore);
                equal(await itemStatus(page, 'score'), 'fail', 'Non-half-star score rejected: ' + badScore);
            }
            for (const goodScore of ['0', '0.00', '3.50', '5.0']) {
                await page.locator('#lunara_score').fill(goodScore);
                equal(await itemStatus(page, 'score'), 'pass', 'Exact half-star score accepted: ' + goodScore);
            }
        });

        await run('Server-rendered legacy-fallback Debrief readiness is preserved on mount and live Debrief checks enforce option metadata, IMDb self-pairing, cross-CPT duplicates, and NBSP reasons', {}, async page => {
            // Build a separate page with server-rendered pass Debrief and empty Studio selects (legacy fallback state).
            const legacyPage = await browser.newPage();
            const legacyErrors = [];
            legacyPage.on('pageerror', err => legacyErrors.push(err.message));
            await legacyPage.route('http://lunara-legacy-preserve.test/**', route => {
                const patched = buildPage({ body: words(305), score: '4.0', imdb: 'tt1234567' })
                    .replace(/data-lunara-readiness-item="debrief"\s+data-status="fail"/, 'data-lunara-readiness-item="debrief" data-status="pass"')
                    .replace(/1 of 3 pairings complete[^<]*/, '3 of 3 pairings complete (Theme Echo, Counter Program, Career Context)');
                return route.fulfill({ contentType: 'text/html', body: patched });
            });
            await legacyPage.goto('http://lunara-legacy-preserve.test/edit');
            await legacyPage.evaluate(() => {
                ['theme_echo', 'counter_program', 'career_context'].forEach(role => {
                    const sel = document.querySelector('#lunara-debrief-' + role + '_movie');
                    const note = document.querySelector('#lunara-debrief-' + role + '_note');
                    if (sel) sel.value = '';
                    if (note) note.value = '';
                });
            });
            await legacyPage.addScriptTag({ path: asset('lunara-review-workspace.js') });
            equal(await itemStatus(legacyPage, 'debrief'), 'pass', 'Initial mount preserves authoritative server-rendered legacy-fallback Debrief pass state');
            await legacyPage.locator('#lunara_score').fill('4.5');
            equal(await itemStatus(legacyPage, 'debrief'), 'pass', 'Editing non-Debrief fields keeps server-rendered legacy-fallback Debrief pass state intact');
            equal(legacyErrors, [], 'No browser errors on legacy-fallback preservation page');
            await legacyPage.close();

            // Live Studio option checks: Pending/Private/Future/Trash, data-public="0", IMDb self-pairing, cross-CPT duplicate IMDb, NBSP reason.
            const livePage = await browser.newPage();
            const liveErrors = [];
            livePage.on('pageerror', err => liveErrors.push(err.message));
            await livePage.route('http://lunara-live-debrief.test/**', route => {
                const patched = buildPage({ body: words(305), score: '4.0', imdb: '' })
                    .replace(/data-reviewed-movie-id="[^"]*"/, 'data-reviewed-movie-id="0"')
                    .replace(/data-reviewed-imdb-id="[^"]*"/, 'data-reviewed-imdb-id="tt0000011"');
                return route.fulfill({ contentType: 'text/html', body: patched });
            });
            await livePage.goto('http://lunara-live-debrief.test/edit');
            await livePage.evaluate(() => {
                const options = [
                    { value: '11', label: 'Theme Film (2020)', status: 'publish', imdb: 'tt0000011', pub: '1' },
                    { value: '12', label: 'Counter Film (2015)', status: 'publish', imdb: 'tt0000012', pub: '1' },
                    { value: '13', label: 'Career Film (2010)', status: 'publish', imdb: 'tt0000013', pub: '1' },
                    { value: '20', label: 'Fourth Film (2019)', status: 'publish', imdb: 'tt0000020', pub: '1' },
                    { value: '17', label: 'Same IMDb Film (2019)', status: 'publish', imdb: 'tt0000020', pub: '1' },
                    { value: '16', label: 'Missing IMDb Film (2022)', status: 'publish', imdb: '', pub: '0' },
                    { value: '18', label: 'Pending Film (2024) - Pending', status: 'pending', imdb: 'tt0000018', pub: '0' },
                    { value: '19', label: 'Private Film (2024) - Private', status: 'private', imdb: 'tt0000019', pub: '0' }
                ];
                ['theme_echo', 'counter_program', 'career_context'].forEach(role => {
                    const sel = document.querySelector('#lunara-debrief-' + role + '_movie');
                    sel.innerHTML = '<option value="">No film selected</option>';
                    options.forEach(o => {
                        const node = document.createElement('option');
                        node.value = o.value;
                        node.textContent = o.label;
                        node.setAttribute('data-status', o.status);
                        node.setAttribute('data-imdb-id', o.imdb);
                        node.setAttribute('data-public', o.pub);
                        sel.appendChild(node);
                    });
                });
            });
            await livePage.addScriptTag({ path: asset('lunara-review-workspace.js') });
            await livePage.locator('[data-lunara-readiness-item="debrief"] [data-lunara-readiness-jump="debrief"]').click();

            // Self-pairing via data-reviewed-imdb-id="tt0000011" even when data-reviewed-movie-id="0" and #lunara_imdb_title_id is empty.
            await livePage.locator('#lunara-debrief-theme_echo_movie').selectOption('11');
            await livePage.locator('#lunara-debrief-theme_echo_note').fill('Theme reason.');
            await livePage.locator('#lunara-debrief-counter_program_movie').selectOption('12');
            await livePage.locator('#lunara-debrief-counter_program_note').fill('Counter reason.');
            await livePage.locator('#lunara-debrief-career_context_movie').selectOption('13');
            await livePage.locator('#lunara-debrief-career_context_note').fill('Career reason.');
            equal(await itemStatus(livePage, 'debrief'), 'fail', 'data-reviewed-imdb-id catches IMDb self-pairing when reviewed_movie_id is 0');

            // Switch Theme Echo to Movie 20 (tt0000020) -> passes!
            await livePage.locator('#lunara-debrief-theme_echo_movie').selectOption('20');
            equal(await itemStatus(livePage, 'debrief'), 'pass', '3 distinct public options with reasons pass');

            // A Movie without an IMDb ID does not say which film it is.
            await livePage.locator('#lunara-debrief-counter_program_movie').selectOption('16');
            equal(await itemStatus(livePage, 'debrief'), 'fail', 'A Movie without an IMDb ID fails Debrief readiness');

            // A Dossier that is not public still names its film.
            await livePage.locator('#lunara-debrief-counter_program_movie').selectOption('18');
            equal(await itemStatus(livePage, 'debrief'), 'pass', 'A Pending companion movie with an IMDb ID counts');

            // No Dossier is chosen: the note names the film, with or without a period after the ID.
            await livePage.locator('#lunara-debrief-counter_program_movie').selectOption('');
            equal(await itemStatus(livePage, 'debrief'), 'fail', 'A reason without a film fails Debrief readiness');
            for (const note of ['Counter Film (2015) tt0000031 It turns the pressure.', 'Counter Film (2015) tt0000031. It turns the pressure.']) {
                await livePage.locator('#lunara-debrief-counter_program_note').fill(note);
                equal(await itemStatus(livePage, 'debrief'), 'pass', 'A film that its note names counts: ' + note);
            }
            await livePage.locator('#lunara-debrief-counter_program_note').fill('Same Film (2019) tt0000020 The film of another role.');
            equal(await itemStatus(livePage, 'debrief'), 'fail', 'A note that repeats the film of another role fails Debrief readiness');

            // An empty Studio note falls back to the retained note of the Review.
            await livePage.locator('#lunara-debrief-counter_program_note').fill('');
            equal(await itemStatus(livePage, 'debrief'), 'fail', 'An empty role fails Debrief readiness');
            await livePage.evaluate(() => {
                const sel = document.querySelector('#lunara-debrief-counter_program_movie');
                sel.setAttribute('data-retained-imdb-id', 'tt0000032');
                sel.setAttribute('data-retained-reason', '1');
            });
            await livePage.locator('#lunara-debrief-career_context_note').fill('Career reason again.');
            equal(await itemStatus(livePage, 'debrief'), 'pass', 'A retained note counts while the Studio note is empty');

            // The same cases as review-readiness-regression.php. What Debrief Studio prints for an old note is set by hand.
            await livePage.locator('#lunara-debrief-counter_program_movie').selectOption('12');
            await livePage.locator('#lunara-debrief-counter_program_note').fill('Counter reason.');
            await livePage.evaluate(() => {
                const gone = document.createElement('option');
                gone.value = '555';
                gone.setAttribute('data-status', 'missing');
                gone.setAttribute('data-imdb-id', '');
                document.querySelector('#lunara-debrief-theme_echo_movie').appendChild(gone);
            });
            const answers = await livePage.evaluate(cases => cases.map(item => {
                const sel = document.querySelector('#lunara-debrief-theme_echo_movie');
                const note = document.querySelector('#lunara-debrief-theme_echo_note');
                const old = /^(.*?)\s*\((\d{4})[^)]*\) (tt\d+) ?(.*)$/.exec(item.old || '') || [];
                [['imdb-id', old[3]], ['title', old[1]], ['year', old[2]], ['reason', old[4] ? '1' : '']].forEach(([name, value]) => {
                    if (value) { sel.setAttribute('data-retained-' + name, value); } else { sel.removeAttribute('data-retained-' + name); }
                });
                sel.value = item.movie ? String(item.movie) : '';
                note.value = item.note;
                note.dispatchEvent(new Event('input', { bubbles: true }));
                sel.dispatchEvent(new Event('change', { bubbles: true }));
                return document.querySelector('[data-lunara-readiness-item="debrief"]').getAttribute('data-status');
            }), noteCases);
            noteCases.forEach((item, index) => equal(answers[index], item.complete ? 'pass' : 'fail', 'The live panel: ' + item.why));
            await livePage.evaluate(() => {
                const sel = document.querySelector('#lunara-debrief-theme_echo_movie');
                ['imdb-id', 'title', 'year', 'reason'].forEach(name => sel.removeAttribute('data-retained-' + name));
            });
            await livePage.locator('#lunara-debrief-theme_echo_movie').selectOption('20');
            await livePage.locator('#lunara-debrief-theme_echo_note').fill('Theme reason.');

            // The chosen film and the note must name the same film.
            await livePage.locator('#lunara-debrief-counter_program_movie').selectOption('12');
            await livePage.locator('#lunara-debrief-counter_program_note').fill('Counter Film (1996) tt0000033 Another film of the same title.');
            equal(await itemStatus(livePage, 'debrief'), 'fail', 'A chosen film that is not the film of the note fails Debrief readiness');
            await livePage.locator('#lunara-debrief-counter_program_note').fill('Counter reason.');

            // Cross-CPT duplicate IMDb (Movie 17 shares tt0000020 with Movie 20) fails.
            await livePage.locator('#lunara-debrief-counter_program_movie').selectOption('17');
            equal(await itemStatus(livePage, 'debrief'), 'fail', 'Cross-CPT duplicate IMDb ID fails Debrief readiness');

            // Restore Movie 12 -> passes, then edit #lunara_imdb_title_id to tt0000020 -> live IMDb self-pairing fails!
            await livePage.locator('#lunara-debrief-counter_program_movie').selectOption('12');
            equal(await itemStatus(livePage, 'debrief'), 'pass', 'Restoring distinct Movie 12 passes');
            await livePage.locator('[data-lunara-readiness-item="imdb_id"] [data-lunara-readiness-jump="details"]').click();
            await livePage.locator('#lunara_imdb_title_id').fill('tt0000020');
            equal(await itemStatus(livePage, 'debrief'), 'fail', 'Live #lunara_imdb_title_id matching companion data-imdb-id fails as self-pairing');
            await livePage.locator('#lunara_imdb_title_id').fill('tt9999999');
            equal(await itemStatus(livePage, 'debrief'), 'pass', 'Changing #lunara_imdb_title_id away resolves self-pairing');

            // NBSP-only reason fails.
            await livePage.locator('[data-lunara-readiness-item="debrief"] [data-lunara-readiness-jump="debrief"]').click();
            await livePage.locator('#lunara-debrief-career_context_note').fill('\u00A0\u00A0\u200B');
            equal(await itemStatus(livePage, 'debrief'), 'fail', 'NBSP/ZWSP-only editorial reason fails Debrief readiness');
            equal(liveErrors, [], 'No browser errors on live Debrief parity page');
            await livePage.close();
        });

        await run('Legacy fallback Debrief inputs enforce reason, uniqueness, and IMDb self-pairing, and TinyMCE AddEditor syncs immediately', {}, async page => {
            const legacyFallbackPage = await browser.newPage();
            const fallbackErrors = [];
            legacyFallbackPage.on('pageerror', err => fallbackErrors.push(err.message));
            const legacyHtml = buildPage({ body: 'Short draft.', score: '4.0', imdb: 'tt9999999' })
                .replace(/<div id="lunara_debrief_studio"[\s\S]*?(?=<section id="lunara_debrief_meta")/, '')
                .replace(
                    '<textarea id="lunara_screening_note"',
                    '<textarea id="lunara_theme_echo"></textarea><textarea id="lunara_counter_program"></textarea><textarea id="lunara_career_context"></textarea><textarea id="lunara_screening_note"'
                );
            await legacyFallbackPage.route('http://lunara-legacy-inputs.test/**', route => route.fulfill({ contentType: 'text/html', body: legacyHtml }));
            await legacyFallbackPage.goto('http://lunara-legacy-inputs.test/edit');
            await legacyFallbackPage.evaluate(() => {
                // Remove Studio box if present in markup and set up mock TinyMCE AddEditor hook.
                const studio = document.getElementById('lunara_debrief_studio');
                if (studio) studio.remove();
                window._tinyAddCallbacks = [];
                window.tinymce = {
                    editors: [],
                    _editor: null,
                    get: id => (id === 'content' ? window.tinymce._editor : null),
                    on: (name, cb) => { if (name === 'AddEditor') window._tinyAddCallbacks.push(cb); }
                };
            });
            await legacyFallbackPage.addScriptTag({ path: asset('lunara-review-workspace.js') });

            // Bare tt-IDs without reasons fail (0 of 3).
            await legacyFallbackPage.locator('#lunara_theme_echo').fill('tt0000011');
            await legacyFallbackPage.locator('#lunara_counter_program').fill('tt0000012');
            await legacyFallbackPage.locator('#lunara_career_context').fill('tt0000013');
            equal(await itemStatus(legacyFallbackPage, 'debrief'), 'fail', 'Bare IMDb IDs without title/reason fail legacy Debrief evaluation');
            matches(await itemSummary(legacyFallbackPage, 'debrief'), /^0 of 3/, 'Bare legacy IMDb IDs count 0 of 3');

            // Duplicate IMDb ID across roles fails (2 of 3).
            await legacyFallbackPage.locator('#lunara_theme_echo').fill('Film A (2020) [tt0000011] — Reason A.');
            await legacyFallbackPage.locator('#lunara_counter_program').fill('Film B (2020) [tt0000011] — Reason B.');
            await legacyFallbackPage.locator('#lunara_career_context').fill('Film C (2018) [tt0000013] — Reason C.');
            equal(await itemStatus(legacyFallbackPage, 'debrief'), 'fail', 'Duplicate legacy IMDb ID fails');
            matches(await itemSummary(legacyFallbackPage, 'debrief'), /^2 of 3/, 'Duplicate legacy IMDb ID counts 2 of 3');

            // Self-pairing against #lunara_imdb_title_id fails (2 of 3).
            await legacyFallbackPage.locator('#lunara_counter_program').fill('Self Film (2024) [tt9999999] — Self reason.');
            equal(await itemStatus(legacyFallbackPage, 'debrief'), 'fail', 'Self-paired legacy IMDb ID fails');

            // Three valid distinct non-self legacy pairings pass (3 of 3).
            await legacyFallbackPage.locator('#lunara_counter_program').fill('Counter Film (2015) https://www.imdb.com/title/tt0000012/ — Counter reason.');
            equal(await itemStatus(legacyFallbackPage, 'debrief'), 'pass', '3 distinct valid legacy pairings pass');

            // TinyMCE AddEditor immediately syncs 300-word content without waiting for keyup/SetContent.
            equal(await itemStatus(legacyFallbackPage, 'word_count'), 'fail', 'Initial short content fails word_count');
            const body300 = '<p>' + words(300) + '</p>';
            await legacyFallbackPage.evaluate(html => {
                const ed = {
                    isHidden: () => false,
                    getContent: () => html,
                    on: () => {}
                };
                window.tinymce._editor = ed;
                window._tinyAddCallbacks.forEach(cb => cb({ editor: ed }));
            }, body300);
            equal(await itemStatus(legacyFallbackPage, 'word_count'), 'pass', 'TinyMCE AddEditor immediately syncs live readiness word_count');
            equal(fallbackErrors, [], 'No browser errors on legacy fallback & TinyMCE AddEditor test');
            await legacyFallbackPage.close();
        });
    } finally {
        await browser.close();
    }

    console.log('Review readiness browser: ' + checks + ' checks, ' + passed + ' passing cases, ' + failures.length + ' failed cases.');
    process.exitCode = failures.length ? 1 : 0;
})().catch(error => { console.error(error); process.exitCode = 1; });
