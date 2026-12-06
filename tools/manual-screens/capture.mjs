// Takes the user manual's screenshots from the running admin panel (docs/user-manual.md).
//
//   cd tools/manual-screens && npm install      (once)
//   node capture.mjs                            every shot in backend/resources/manual/screens.json
//   node capture.mjs terminals                  only shots whose file name starts with "terminals"
//
// Settings (environment variables): MANUAL_BASE_URL (default http://localhost:8000),
// MANUAL_EMAIL / MANUAL_PASSWORD (default: the local seeded admin), MANUAL_BROWSER
// (msedge, chrome or chromium; default msedge). Uses the installed browser: nothing is downloaded.
//
// A shot in screens.json:
//   file      output name in backend/public/manual/screens/
//   url       admin path to open, e.g. /admin/terminals
//   guest     true = not signed in (the sign-in page)
//   theme     light (default) or dark
//   steps     list of { click | fill+value | hover | press | waitFor | wait(ms) }; selectors are Playwright selectors
//   marks     list of { at: selector, n: number, place: tl|tr|bl|br|l|r (default tl), box: true|false (default true),
//             dx / dy: move the number by that many pixels }
//   clip      selector: capture only that element (e.g. ".fi-modal-window"), with a small margin
//   fullPage  true = the whole page, not only the 1366×768 window
// Run it against a freshly seeded database (php artisan migrate:fresh --seed), so every
// screen shows the same demo data.

import { chromium } from 'playwright-core';
import { readFileSync, mkdirSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const config = JSON.parse(readFileSync(join(root, 'backend/resources/manual/screens.json'), 'utf8'));
const outDir = join(root, 'backend/public/manual/screens');
mkdirSync(outDir, { recursive: true });

const baseUrl = (process.env.MANUAL_BASE_URL ?? 'http://localhost:8000').replace(/\/$/, '');
const email = process.env.MANUAL_EMAIL ?? 'admin@pos.local';
const password = process.env.MANUAL_PASSWORD ?? 'password';
const channel = process.env.MANUAL_BROWSER ?? 'msedge';
const only = process.argv[2];
const viewport = config.viewport ?? { width: 1366, height: 768 };

const shots = config.shots.filter((shot) => !only || shot.file.startsWith(only));
if (shots.length === 0) {
    console.error(`No shot matches "${only}".`);
    process.exit(1);
}

const browser = await chromium.launch(channel === 'chromium' ? {} : { channel });
const contexts = new Map();
let failed = 0;

try {
    for (const shot of shots) {
        try {
            const context = await contextFor(shot);
            const page = await context.newPage();
            await take(page, shot);
            await page.close();
            console.log(`ok    ${shot.file}`);
        } catch (error) {
            failed++;
            console.error(`FAIL  ${shot.file}: ${error.message.split('\n')[0]}`);
        }
    }
} finally {
    await browser.close();
}

process.exit(failed > 0 ? 1 : 0);

/** One browser context per theme and sign-in state, signed in once. */
async function contextFor(shot) {
    const theme = shot.theme ?? 'light';
    const key = `${theme}:${shot.guest ? 'guest' : 'admin'}`;
    if (contexts.has(key)) {
        return contexts.get(key);
    }

    const context = await browser.newContext({ viewport, deviceScaleFactor: 1, colorScheme: theme, locale: 'en-GB' });
    // Filament keeps the light/dark choice in localStorage.
    await context.addInitScript((value) => localStorage.setItem('theme', value), theme);

    if (!shot.guest) {
        const page = await context.newPage();
        await page.goto(`${baseUrl}/admin/login`);
        await page.locator('input[type="email"]').fill(email);
        await page.locator('input[type="password"]').fill(password);
        await page.locator('form button[type="submit"]').click();
        await page.waitForURL((url) => !url.pathname.endsWith('/login'), { timeout: 15000 });
        await page.close();
    }

    contexts.set(key, context);
    return context;
}

async function take(page, shot) {
    await page.goto(`${baseUrl}${shot.url}`, { waitUntil: 'networkidle' });
    // No transitions or blinking carets, so every run gives the same picture.
    await page.addStyleTag({ content: '*, *::before, *::after { transition: none !important; animation: none !important; caret-color: transparent !important; }' });

    for (const step of shot.steps ?? []) {
        if (step.click) await page.locator(step.click).first().click();
        else if (step.fill) await page.locator(step.fill).first().fill(String(step.value ?? ''));
        else if (step.hover) await page.locator(step.hover).first().hover();
        else if (step.press) await page.keyboard.press(step.press);
        else if (step.waitFor) await page.locator(step.waitFor).first().waitFor();
        if (step.wait) await page.waitForTimeout(step.wait);
        await page.waitForLoadState('networkidle');
    }
    await page.waitForTimeout(400);

    if (shot.marks?.length) {
        await drawMarks(page, shot.marks);
    }

    const path = join(outDir, shot.file);
    if (shot.clip) {
        const box = await page.locator(shot.clip).first().boundingBox();
        if (!box) throw new Error(`clip "${shot.clip}" is not on the page`);
        const margin = 12;
        const x = Math.max(0, box.x - margin);
        const y = Math.max(0, box.y - margin);
        await page.screenshot({
            path,
            clip: {
                x, y,
                width: Math.min(viewport.width - x, box.width + 2 * margin),
                height: Math.min(viewport.height - y, box.height + 2 * margin),
            },
        });
    } else {
        await page.screenshot({ path, fullPage: Boolean(shot.fullPage) });
    }
}

/**
 * Numbered markers, matching [[1]], [[2]] … in the chapter text: an outline round the
 * element and an orange numbered circle on one of its corners.
 */
async function drawMarks(page, marks) {
    const placed = [];
    for (const mark of marks) {
        const box = await page.locator(mark.at).first().boundingBox();
        if (!box) throw new Error(`mark ${mark.n}: "${mark.at}" is not on the page`);
        placed.push({ ...mark, rect: box });
    }

    await page.evaluate((items) => {
        const size = 26;
        const layer = document.createElement('div');
        layer.style.cssText = 'position:absolute;left:0;top:0;width:0;height:0;z-index:2147483647;pointer-events:none';
        const docWidth = document.documentElement.scrollWidth;

        for (const { rect: box, n, place = 'tl', box: outline = true, dx = 0, dy = 0 } of items) {
            const left = box.x + window.scrollX;
            const top = box.y + window.scrollY;

            if (outline !== false) {
                const frame = document.createElement('div');
                frame.style.cssText = `position:absolute;left:${left - 3}px;top:${top - 3}px;width:${box.width + 6}px;height:${box.height + 6}px;`
                    + 'border:2px solid #c2410c;border-radius:8px;box-shadow:0 0 0 3px rgba(194,65,12,.18)';
                layer.appendChild(frame);
            }

            const centre = {
                tl: [left, top], tr: [left + box.width, top],
                bl: [left, top + box.height], br: [left + box.width, top + box.height],
                l: [left, top + box.height / 2], r: [left + box.width, top + box.height / 2],
            }[place] ?? [left, top];
            const x = Math.min(Math.max(centre[0] - size / 2 + dx, 2), docWidth - size - 2);
            const y = Math.max(centre[1] - size / 2 + dy, 2);

            const badge = document.createElement('div');
            badge.textContent = String(n);
            badge.style.cssText = `position:absolute;left:${x}px;top:${y}px;width:${size}px;height:${size}px;border-radius:50%;`
                + 'display:grid;place-items:center;font:700 13px/1 "IBM Plex Sans",system-ui,sans-serif;color:#fff;'
                + 'background:#c2410c;box-shadow:0 0 0 2px #fff,0 2px 6px rgba(0,0,0,.35)';
            layer.appendChild(badge);
        }

        document.body.appendChild(layer);
    }, placed);
}
