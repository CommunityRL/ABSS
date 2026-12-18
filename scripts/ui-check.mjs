/*
 * NFR-01 / NFR-11 / NFR-12 browser check against a running ABSS with the demo seed data
 * (php artisan migrate:fresh --seed && php artisan serve).
 *
 *   node scripts/ui-check.mjs [--browser=chrome|msedge] [--url=http://127.0.0.1:8000]
 *
 * For every page of every role, at 375 px and 1280 px wide:
 *   - screenshot to storage/app/ui/<browser>/
 *   - no horizontal scrolling (NFR-01)
 *   - axe-core scan for WCAG 2.0–2.2 A/AA rules (NFR-12; automated rules only, not a full audit)
 * Then, at both widths, keyboard-driven workflows for every role: book, reschedule, cancel;
 * profile name and password; employee appointments and unavailability; admin services, employees,
 * working hours, employee deactivation, booking outcome and cancellation, reports and audit log (NFR-01, NFR-11).
 * The workflows CHANGE DATA: run on a fresh `php artisan migrate:fresh --seed` every time.
 * Uses an installed browser through playwright-core; no browser download.
 * Exits 1 if any check fails. Results also saved as results.json next to the screenshots.
 */
import { chromium } from 'playwright-core';
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';

const args = Object.fromEntries(process.argv.slice(2).map((a) => a.replace(/^--/, '').split('=')));
const browserName = args.browser ?? 'chrome';
const base = args.url ?? 'http://127.0.0.1:8000';
const outDir = `storage/app/ui/${browserName}`;
mkdirSync(outDir, { recursive: true });

const axeSource = readFileSync(createRequire(import.meta.url).resolve('axe-core/axe.min.js'), 'utf8');

// Next Monday in Riga, where the demo employees work (Mon-Fri 09-17).
const riga = new Date(new Date().toLocaleString('en-US', { timeZone: 'Europe/Riga' }));
riga.setDate(riga.getDate() + ((8 - riga.getDay()) % 7 || 7));
const nextMonday = `${riga.getFullYear()}-${String(riga.getMonth() + 1).padStart(2, '0')}-${String(riga.getDate()).padStart(2, '0')}`;

const hrefOf = (page, text) => page.locator('a', { hasText: text }).first().getAttribute('href');

const roles = {
    guest: { pages: async () => ['/', '/login', '/register', '/forgot-password', '/services/1'] },
    customer: {
        email: 'customer@example.test',
        pages: async (page) => {
            await page.goto(`${base}/services/1`);
            const times = await hrefOf(page, 'See times');
            await page.goto(`${base}/my/bookings`);
            const details = await hrefOf(page, 'Details');
            const rate = await hrefOf(page, /^Rate/); // the demo's completed visit, with the rating form (CR-10)
            return ['/', '/services/1', `${times}&date=${nextMonday}`, '/my/bookings', details, rate, '/profile'];
        },
    },
    employee: { email: 'employee@example.test', pages: async () => ['/employee', '/employee/schedule'] },
    admin: {
        email: 'admin@example.test',
        pages: async (page) => {
            await page.goto(`${base}/admin/employees`);
            const schedule = await hrefOf(page, 'Schedule');
            await page.goto(`${base}/admin/customers`);
            const customer = await hrefOf(page, 'Demo Customer');
            return ['/admin/customers', customer, `${customer}/edit`, `${customer}/book?service=1&employee=2&date=${nextMonday}`, '/admin/admins', '/admin', '/admin/bookings', '/admin/services', '/admin/services/create', '/admin/employees', schedule, '/admin/reports', '/admin/audit', '/admin/ratings'];
        },
    },
};

const browser = await chromium.launch({ channel: browserName });
const results = [];

for (const [role, def] of Object.entries(roles)) {
    for (const width of [375, 1280]) {
        const context = await browser.newContext({ viewport: { width, height: 900 } });
        const page = await context.newPage();
        if (def.email) {
            await page.goto(`${base}/login`);
            await page.fill('#email', def.email);
            await page.fill('#password', 'password');
            await Promise.all([page.waitForNavigation(), page.click('button[type=submit]:has-text("Log in")')]);
        }
        for (const path of await def.pages(page)) {
            const response = await page.goto(path.startsWith('http') ? path : base + path);
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
            await page.addScriptTag({ content: axeSource });
            const axe = await page.evaluate(() => axe.run(document, { runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'] }));
            const name = `${role}-${path.replace(base, '').replace(/[^a-z0-9]+/gi, '-').replace(/^-|-$/g, '') || 'home'}-${width}`;
            await page.screenshot({ path: `${outDir}/${name}.png`, fullPage: true });
            const violations = axe.violations.map((v) => ({ id: v.id, impact: v.impact, nodes: v.nodes.length, help: v.help, target: v.nodes[0]?.target }));
            const ok = response.status() === 200 && overflow <= 0 && violations.length === 0;
            results.push({ role, width, path: path.replace(base, ''), status: response.status(), overflowPx: overflow, violations, ok });
            console.log(`${ok ? 'ok  ' : 'FAIL'} ${role.padEnd(8)} ${String(width).padStart(4)}px ${path.replace(base, '')}`
                + (overflow > 0 ? `  overflow ${overflow}px` : '')
                + violations.map((v) => `\n       axe ${v.impact} ${v.id} (${v.nodes}): ${v.help} ${JSON.stringify(v.target)}`).join(''));
        }
        await context.close();
    }
}

// Core workflows by keyboard (NFR-01, NFR-11): every step focuses a control and presses Enter,
// Space, arrow keys or types text, as a keyboard user would. Exception: date fields are set
// with fill(), because typing into them depends on the browser's locale (dd/mm vs mm/dd).
// The flows change data (book, cancel, create a service, ...): re-seed afterwards.
const run = Date.now().toString(36); // keeps created names unique across runs
// Date `days` after next Monday, as Y-m-d.
const isoInDays = (days) => {
    const d = new Date(riga);
    d.setDate(d.getDate() + days);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

function keys(page, flow, width) {
    const k = {
        page,
        width,
        async step(name, fn) {
            try {
                await fn();
                results.push({ role: flow, width, path: `keyboard: ${name}`, ok: true });
                console.log(`ok   ${flow.padEnd(30)} ${String(width).padStart(4)}px ${name}`);
            } catch (error) {
                results.push({ role: flow, width, path: `keyboard: ${name}`, ok: false, error: error.message });
                console.log(`FAIL ${flow.padEnd(30)} ${String(width).padStart(4)}px ${name}\n       ${error.message.split('\n')[0]}`);
                throw error;
            }
        },
        async press(locator, key = 'Enter') {
            await locator.focus();
            await page.keyboard.press(key);
        },
        // Activate a link or submit button and wait for the next page.
        async go(locator, key = 'Enter') {
            await locator.focus();
            await Promise.all([page.waitForNavigation(), page.keyboard.press(key)]);
        },
        async type(locator, text) {
            await locator.focus();
            await page.keyboard.press('Control+A');
            await page.keyboard.type(text);
        },
        async expectStatus(pattern) {
            await page.getByRole('status').filter({ hasText: pattern }).waitFor({ timeout: 5000 });
        },
        async expectText(text) {
            await page.getByText(text).first().waitFor({ timeout: 5000 });
        },
        async login(email, password = 'password') {
            await page.goto(`${base}/login`);
            await k.type(page.locator('#email'), email);
            await page.keyboard.press('Tab');
            await page.keyboard.type(password);
            await Promise.all([page.waitForNavigation(), page.keyboard.press('Enter')]);
            if (new URL(page.url()).pathname === '/login') throw new Error(`login failed for ${email}`);
        },
        // Pick the last free time on the page with the keyboard and check its focus ring.
        async pickTime() {
            const slot = page.locator('input[name=starts_at]').last();
            await slot.focus();
            const outline = await slot.evaluate((input) => getComputedStyle(input.nextElementSibling).outlineStyle);
            if (outline === 'none') throw new Error('focused time has no visible outline');
            await page.keyboard.press('Space');
            if (!(await slot.isChecked())) throw new Error('Space did not select the time');
        },
        // From a page with the 7-day strip, open next Monday (or go there directly if it is a week away).
        async chooseNextMonday() {
            const day = page.locator(`a[href*="date=${nextMonday}"]`);
            if (await day.count()) {
                await k.go(day);
            } else {
                const url = new URL(page.url());
                url.searchParams.set('date', nextMonday);
                await page.goto(url.toString());
            }
        },
    };
    return k;
}

async function bookHaircut(k) {
    await k.page.goto(base);
    await k.step('choose service', () => k.go(k.page.getByRole('link', { name: 'Choose Haircut' })));
    await k.step('choose employee', () => k.go(k.page.getByRole('link', { name: /^See times with/ }).first()));
    await k.step('choose day', () => k.chooseNextMonday());
    await k.step('pick a time (visible focus)', () => k.pickTime());
    await k.step('confirm booking', async () => {
        await k.go(k.page.getByRole('button', { name: 'Confirm booking' }));
        await k.expectStatus(/is confirmed/);
    });
}

const employeeName = (width) => `Keyboard Employee ${run} ${width}`;
const employeeEmail = (width) => `kb-${run}-${width}@example.test`;
const employeePassword = 'a-long-password-1';

async function changePassword(k, from, to) {
    await k.type(k.page.locator('#current_password'), from);
    await k.type(k.page.locator('#password'), to);
    await k.type(k.page.locator('#password_confirmation'), to);
    await k.go(k.page.getByRole('button', { name: 'Change password' }));
    await k.expectStatus(/Your password was changed/);
}

// Flows grouped by account: one login per account and width, because the app rate-limits
// logins (5 per minute per account) and several logins in a row would be refused.
const flows = {
    'customer: book and cancel': async (k) => {
        await bookHaircut(k);
        await k.step('cancel booking', async () => {
            await k.go(k.page.getByRole('button', { name: 'Cancel booking' }));
            await k.expectStatus(/was cancelled/);
        });
    },
    'customer: reschedule': async (k) => {
        await bookHaircut(k);
        await k.step('open reschedule', () => k.go(k.page.getByRole('link', { name: 'Reschedule' })));
        await k.step('choose day', () => k.chooseNextMonday());
        await k.step('pick another time', async () => {
            // The booking holds the last slot; its own time is offered again, so take the first.
            const slot = k.page.locator('input[name=starts_at]').first();
            await k.press(slot, 'Space');
            if (!(await slot.isChecked())) throw new Error('Space did not select the time');
        });
        await k.step('move booking', async () => {
            await k.go(k.page.getByRole('button', { name: 'Move booking to this time' }));
            await k.expectStatus(/was rescheduled/);
        });
        await k.step('cancel booking', async () => {
            await k.go(k.page.getByRole('button', { name: 'Cancel booking' }));
            await k.expectStatus(/was cancelled/);
        });
    },
    'customer: rate a visit': async (k) => {
        await k.step('open my bookings', () => k.go(k.page.getByRole('link', { name: 'My bookings' })));
        await k.step('open rating form', () => k.go(k.page.getByRole('link', { name: /^Rate / })));
        await k.step('choose 4 stars with arrow keys', async () => {
            await k.press(k.page.getByRole('radio', { name: /^1 star/ }), 'Space');
            for (let i = 0; i < 3; i++) await k.page.keyboard.press('ArrowRight');
            if (!(await k.page.getByRole('radio', { name: /^4 stars/ }).isChecked())) throw new Error('arrow keys did not reach 4 stars');
            const ring = await k.page.locator('.star-input label:has(:focus-visible)').evaluate((el) => getComputedStyle(el).outlineStyle);
            if (ring === 'none') throw new Error('no visible focus on the chosen star');
        });
        await k.step('send rating', async () => {
            await k.type(k.page.locator('#comment'), `Keyboard check ${run}`);
            await k.go(k.page.getByRole('button', { name: 'Send rating' }));
            await k.expectStatus(/Your rating was saved/);
            await k.expectText('4/5, Very good');
        });
    },
    'customer: profile': async (k) => {
        const newName = `Demo Customer ${run}`;
        await k.step('open profile', () => k.go(k.page.getByRole('link', { name: 'Demo Customer', exact: true })));
        await k.step('change name', async () => {
            await k.type(k.page.locator('#name'), newName);
            await k.go(k.page.getByRole('button', { name: 'Save name' }));
            await k.expectStatus(/Your name was updated/);
            await k.page.getByRole('link', { name: newName }).waitFor({ timeout: 5000 }); // header shows the new name
        });
        await k.step('change password', () => changePassword(k, 'password', 'a-new-password-2'));
        await k.step('log out, log in with new password', async () => {
            await k.go(k.page.getByRole('button', { name: 'Log out' }));
            await k.login('customer@example.test', 'a-new-password-2');
        });
        await k.step('restore name and password', async () => {
            await k.page.goto(`${base}/profile`);
            await k.type(k.page.locator('#name'), 'Demo Customer');
            await k.go(k.page.getByRole('button', { name: 'Save name' }));
            await k.expectStatus(/Your name was updated/);
            await changePassword(k, 'a-new-password-2', 'password');
        });
    },
    'employee: appointments, unavailability': async (k) => {
        await k.step('filter appointments', async () => {
            await k.page.goto(`${base}/employee`);
            await k.page.locator('#to').fill(isoInDays(30));
            await k.go(k.page.getByRole('button', { name: 'Show', exact: true }));
            await k.expectText('Demo Customer');
        });
        await k.step('open appointment', async () => {
            await k.go(k.page.getByRole('link', { name: /with Demo Customer/ }).first());
            await k.expectText('Riga time');
        });
        await k.step('open schedule', () => k.go(k.page.getByRole('link', { name: 'My schedule' })));
        await k.step('add unavailability', async () => {
            await k.page.locator('#exception-exception_date').fill(isoInDays(45));
            await k.type(k.page.locator('#exception-reason'), `Training ${run} ${k.width}`);
            await k.go(k.page.getByRole('button', { name: 'Add unavailability' }));
            await k.expectStatus(/Unavailability added/);
            await k.expectText(`Training ${run} ${k.width}`);
        });
        await k.step('remove unavailability', async () => {
            await k.go(k.page.getByRole('button', { name: /^Remove unavailability/ }).first());
            await k.expectStatus(/Unavailability removed/);
        });
    },
    'admin: services': async (k) => {
        const name = `Keyboard test ${run} ${k.width}`;
        await k.page.goto(`${base}/admin`);
        await k.step('open services', () => k.go(k.page.getByRole('link', { name: 'Services', exact: true }).first()));
        await k.step('create service', async () => {
            await k.go(k.page.getByRole('link', { name: 'New service' }));
            await k.type(k.page.locator('#name'), name);
            await k.type(k.page.locator('#description'), 'Created by the keyboard check.');
            await k.type(k.page.locator('#duration_minutes'), '45');
            await k.type(k.page.locator('#price'), '30.00');
            await k.go(k.page.getByRole('button', { name: 'Create service' }));
            await k.expectStatus(/created/);
        });
        await k.step('change price', async () => {
            await k.go(k.page.getByRole('link', { name: `Edit ${name}` }));
            await k.type(k.page.locator('#price'), '32.50');
            await k.go(k.page.getByRole('button', { name: 'Save changes' }));
            await k.expectStatus(/updated/);
            await k.expectText('32,50 €');
        });
        await k.step('deactivate service', async () => {
            await k.go(k.page.getByRole('link', { name: `Edit ${name}` }));
            await k.press(k.page.getByRole('checkbox', { name: /Active/ }), 'Space');
            await k.go(k.page.getByRole('button', { name: 'Save changes' }));
            const row = k.page.getByRole('row', { name: new RegExp(name) });
            if (!(await row.textContent()).includes('Inactive')) throw new Error('service still active');
        });
    },
    'admin: employee and hours': async (k) => {
        const name = employeeName(k.width);
        await k.step('create employee', async () => {
            await k.page.goto(`${base}/admin/employees`);
            await k.go(k.page.getByRole('link', { name: 'New employee' }));
            await k.type(k.page.locator('#name'), name);
            await k.type(k.page.locator('#email'), employeeEmail(k.width));
            await k.type(k.page.locator('#password'), employeePassword);
            await k.type(k.page.locator('#password_confirmation'), employeePassword);
            await k.press(k.page.getByRole('checkbox', { name: 'Haircut' }), 'Space');
            await k.go(k.page.getByRole('button', { name: 'Create employee' }));
            await k.expectStatus(/created/);
        });
        await k.step('add working interval', async () => {
            await k.page.locator('#weekday').focus();
            await k.page.keyboard.type('Sunday'); // typing an option's text selects it
            if ((await k.page.locator('#weekday').inputValue()) !== '7') throw new Error('Sunday not selected');
            await k.go(k.page.getByRole('button', { name: 'Add interval' }));
            await k.expectStatus(/Working interval added/);
        });
        await k.step('change interval end', async () => {
            await k.page.locator('[id^="end-"]').first().fill('15:00');
            await k.go(k.page.getByRole('button', { name: 'Save', exact: true }).first());
            await k.expectStatus(/Working interval updated/);
        });
        await k.step('remove interval', async () => {
            await k.go(k.page.getByRole('button', { name: /^Remove Sunday/ }));
            await k.expectStatus(/Working interval removed/);
        });
    },
    // FR-24 / BR-15: refused while bookings are upcoming; otherwise the employee is logged out at once
    // and cannot log in again.
    'admin: deactivate employee': async (k) => {
        const employeeContext = await browser.newContext({ viewport: { width: k.width, height: 900 } });
        const employee = keys(await employeeContext.newPage(), 'admin: deactivate employee', k.width);
        try {
            await k.step('new employee logs in', () => employee.login(employeeEmail(k.width), employeePassword));
            await k.step('refused for employee with upcoming bookings', async () => {
                await k.page.goto(`${base}/admin/employees`);
                await k.go(k.page.getByRole('link', { name: /^Edit Anna/ }));
                await k.press(k.page.getByRole('checkbox', { name: /Active/ }), 'Space');
                await k.go(k.page.getByRole('button', { name: 'Save changes' }));
                await k.page.getByRole('alert').filter({ hasText: /upcoming confirmed booking/ }).waitFor({ timeout: 5000 });
            });
            await k.step('deactivate new employee', async () => {
                await k.page.goto(`${base}/admin/employees`);
                await k.go(k.page.getByRole('link', { name: `Edit ${employeeName(k.width)}` }));
                await k.press(k.page.getByRole('checkbox', { name: /Active/ }), 'Space');
                await k.go(k.page.getByRole('button', { name: 'Save changes' }));
                await k.expectStatus(/updated/);
                const row = k.page.getByRole('row', { name: new RegExp(employeeName(k.width)) });
                if (!(await row.textContent()).includes('Inactive')) throw new Error('employee still active');
            });
            await k.step('open session is ended', async () => {
                await employee.page.goto(`${base}/employee`);
                if (new URL(employee.page.url()).pathname !== '/login') throw new Error(`still on ${employee.page.url()}`);
                await employee.expectText('This account has been deactivated.');
            });
            await k.step('cannot log in again', async () => {
                const error = await employee.login(employeeEmail(k.width), employeePassword).then(() => null, (e) => e);
                if (!error) throw new Error('deactivated employee could log in');
                await employee.expectText('These credentials do not match an active account.');
            });
        } finally {
            await employeeContext.close();
        }
    },
    'admin: customer account': async (k) => {
        await k.step('open customers', () => k.go(k.page.getByRole('navigation', { name: 'Admin' }).getByRole('link', { name: 'Customers' })));
        await k.step('search customer', async () => {
            await k.type(k.page.locator('#q'), 'customer@example');
            await k.go(k.page.getByRole('button', { name: 'Search' }));
            await k.expectText('1 customer');
        });
        await k.step('open customer', () => k.go(k.page.getByRole('link', { name: 'Demo Customer', exact: true })));
        await k.step('deactivation refused while bookings are upcoming', async () => {
            await k.go(k.page.getByRole('button', { name: 'Deactivate account' }));
            await k.page.getByRole('alert').filter({ hasText: /upcoming booking/ }).waitFor({ timeout: 5000 });
        });
    },
    'admin: book, move and cancel for a customer': async (k) => {
        await k.step('open customer', async () => {
            await k.go(k.page.getByRole('navigation', { name: 'Admin' }).getByRole('link', { name: 'Customers' }));
            await k.go(k.page.getByRole('link', { name: 'Demo Customer', exact: true }));
        });
        await k.step('start booking for customer', () => k.go(k.page.getByRole('link', { name: 'Book for Demo Customer' })));
        await k.step('choose service and employee', async () => {
            await k.page.locator('#service').focus();
            await k.page.keyboard.type('Haircut'); // typing an option's text selects it
            await k.go(k.page.getByRole('button', { name: 'Show times' }));
            await k.page.locator('#employee').focus();
            await k.page.keyboard.type('Anna');
            await k.go(k.page.getByRole('button', { name: 'Show times' }));
        });
        await k.step('choose day', () => k.chooseNextMonday());
        await k.step('pick a time (visible focus)', () => k.pickTime());
        await k.step('book for customer', async () => {
            await k.go(k.page.getByRole('button', { name: 'Book for Demo Customer' }));
            await k.expectStatus(/for Demo Customer is confirmed/);
        });
        await k.step('move it', async () => {
            await k.go(k.page.getByRole('link', { name: 'Reschedule' }));
            await k.press(k.page.locator('input[name=starts_at]').first(), 'Space');
            await k.go(k.page.getByRole('button', { name: 'Move booking to this time' }));
            await k.expectStatus(/was rescheduled/);
        });
        await k.step('cancel it', async () => {
            await k.go(k.page.getByRole('button', { name: 'Cancel booking' }));
            await k.expectStatus(/was cancelled/);
        });
    },
    'admin: bookings and reports': async (k) => {
        await k.page.goto(`${base}/admin`);
        await k.step('open bookings', () => k.go(k.page.getByRole('link', { name: 'Bookings', exact: true }).first()));
        await k.step('filter confirmed bookings', async () => {
            await k.page.locator('#status').focus();
            await k.page.keyboard.type('confirmed');
            await k.go(k.page.getByRole('button', { name: 'Filter' }));
            if (!new URL(k.page.url()).searchParams.get('status')) throw new Error('filter not applied');
        });
        await k.step('record outcome of a past booking', async () => {
            await k.go(k.page.getByRole('button', { name: /^Completed for booking/ }).first());
            await k.expectStatus(/marked as completed/);
        });
        await k.step('cancel an upcoming booking', async () => {
            await k.go(k.page.getByRole('button', { name: /^Cancel booking #/ }).first());
            await k.expectStatus(/was cancelled/);
        });
        await k.step('reports', async () => {
            await k.go(k.page.getByRole('link', { name: 'Reports' }));
            await k.expectText('Anna');
        });
        await k.step('audit log', async () => {
            await k.page.goto(`${base}/admin/audit`);
            await k.expectText('BOOKING_CANCELLED');
        });
    },
};

const accounts = {
    'customer@example.test': ['customer: book and cancel', 'customer: reschedule', 'customer: rate a visit', 'customer: profile'],
    'employee@example.test': ['employee: appointments, unavailability'],
    'admin@example.test': ['admin: services', 'admin: employee and hours', 'admin: deactivate employee', 'admin: customer account', 'admin: book, move and cancel for a customer', 'admin: bookings and reports'],
};
// Uses the only past, still-confirmed booking in the demo seed, so it runs at one width.
// The rating flow uses the demo's only completed visit, so it runs once too.
const oneWidthOnly = ['admin: bookings and reports', 'customer: rate a visit'];

for (const width of [375, 1280]) {
    for (const [email, names] of Object.entries(accounts)) {
        const context = await browser.newContext({ viewport: { width, height: 900 } });
        const page = await context.newPage();
        page.on('dialog', (dialog) => dialog.accept()); // cancel confirmations
        try {
            await keys(page, email, width).step('log in', () => keys(page, email, width).login(email));
            for (const name of names.filter((n) => width === 375 || !oneWidthOnly.includes(n))) {
                try {
                    await flows[name](keys(page, name, width));
                } catch {
                    // recorded by step(); continue with the next flow
                }
            }
        } catch {
            // login failed; recorded
        }
        await context.close();
    }
}

await browser.close();
const failed = results.filter((r) => !r.ok).length;
writeFileSync(`${outDir}/results.json`, JSON.stringify({ executedAt: new Date().toISOString(), browser: browserName, base, results }, null, 2));
console.log(`\n${results.length - failed}/${results.length} checks passed in ${browserName}.`);
process.exit(failed ? 1 : 0);
