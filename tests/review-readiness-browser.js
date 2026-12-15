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
                { value: '11', label: 'Theme Film (2020)' },
                { value: '12', label: 'Counter Film (2015)' },
                { value: '13', label: 'Career Film (2010)' },
                { value: '14', label: 'Draft Film (2025) - Draft' },
                { value: '10', label: 'Source Film (2024)' }
            ];
            ['theme_echo', 'counter_program', 'career_context'].forEach(role => {
                const select = document.querySelector('#lunara-debrief-' + role + '_movie');
                if (!select) return;
                extraOptions.forEach(opt => {
                    if (!select.querySelector('option[value="' + opt.value + '"]')) {
                        const node = document.createElement('option');
                        node.value = opt.value;
                        node.textContent = opt.label;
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

            // Draft film in Counter Program keeps debrief failing.
            await page.locator('#lunara-debrief-counter_program_movie').selectOption('14');
            await page.locator('#lunara-debrief-counter_program_note').fill('Counter reason.');
            await page.locator('#lunara-debrief-career_context_movie').selectOption('13');
            await page.locator('#lunara-debrief-career_context_note').fill('Career reason.');
            equal(await itemStatus(page, 'debrief'), 'fail', 'A Draft companion movie keeps Debrief readiness failing');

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
    } finally {
        await browser.close();
    }

    console.log('Review readiness browser: ' + checks + ' checks, ' + passed + ' passing cases, ' + failures.length + ' failed cases.');
    process.exitCode = failures.length ? 1 : 0;
})().catch(error => { console.error(error); process.exitCode = 1; });
