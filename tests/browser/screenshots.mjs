// Walks a real browser through the add-on in a real SuiteCRM 8 and saves the README's screenshots to out/, numbered
// in the order of the story: install in the Module Loader, subscribe, test, change records, fail, send again, update,
// move the subscriptions to a new SuiteCRM, remove. Everything is done on the screens, as an administrator does it;
// only konnek is not real: a MockServer, which this script tells how to answer. Started by
// tests/Screenshots/ScreenshotsTest.php, once for each PHASE, which hands it the addresses and the names of the zips.
// The test runs konnek-webhooks-settings.sh between the phases; the terminal pictures show what it printed.
// The phase suitecrm-7 is one of its own: the installation in a real SuiteCRM 7.15, for docs/INSTALL_SUITECRM_7.md.
import { chromium } from 'playwright';
import { mkdirSync, readFileSync } from 'node:fs';

const CRM = process.env.SUITECRM_URL;
const MOCKSERVER = process.env.MOCKSERVER_URL;
const KONNEK_ADDRESS = process.env.KONNEK_ADDRESS;
const ZIP = process.env.ADDON_ZIP;
const UPDATE_ZIP = process.env.ADDON_UPDATE_ZIP;
const PHASE = process.env.PHASE;
const IN_SUITECRM_7 = PHASE === 'suitecrm-7';
const OUT = 'out';
// Made-up values; the form shows both as dots.
const KEY = 'demo-key-for-the-screenshots';
const SIGNING_SECRET = 'demo-signing-secret-for-the-screenshots';

mkdirSync(OUT, { recursive: true });

const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, locale: 'en-US' });
const page = await context.newPage();
page.setDefaultTimeout(60_000);
// A "leave this page?" question or a confirm: answer yes, as a click on Leave would.
page.on('dialog', (dialog) => dialog.accept());
// SuiteCRM 8 shows its older screens in a frame of its own page; SuiteCRM 7 has only those screens.
const screen = IN_SUITECRM_7 ? page : page.frameLocator("iframe[src*='legacy/index.php']");

/** The browser's picture of what an administrator sees now, once the page has settled. */
async function shot(name) {
    await page.waitForTimeout(800);
    await page.screenshot({ path: `${OUT}/${name}.png` });
    console.log(`  ${name}.png`);
}

/** Makes konnek answer every message with this status; the answer comes after delaySeconds. */
async function konnekAnswers(status, delaySeconds = 0) {
    await fetch(`${MOCKSERVER}/mockserver/reset`, { method: 'PUT' });
    const response = { statusCode: status };
    if (delaySeconds > 0) {
        response.delay = { timeUnit: 'SECONDS', value: delaySeconds };
    }
    const answer = await fetch(`${MOCKSERVER}/mockserver/expectation`, {
        method: 'PUT',
        headers: { 'content-type': 'application/json' },
        body: JSON.stringify({
            httpRequest: { method: 'POST', path: new URL(KONNEK_ADDRESS).pathname },
            httpResponse: response,
        }),
    });
    if (!answer.ok) {
        throw new Error(`MockServer refused the answer: ${answer.status}`);
    }
}

/** Tries again until the check passes; the add-on sends in the background, so a screen may be a moment behind. */
async function until(what, check) {
    for (let attempt = 0; attempt < 60; attempt++) {
        if (await check()) {
            return;
        }
        await page.waitForTimeout(500);
    }
    throw new Error(`still waiting for ${what}`);
}

async function signIn() {
    await page.goto(`${CRM}/`);
    if (IN_SUITECRM_7) {
        await page.locator('[name=user_name]').fill('admin');
        await page.locator('[name=username_password]').fill('Admin-password-1');
        await page.locator('[name=Login]').click();
        await userMenu().waitFor();
        return;
    }
    await page.locator('[name=username]').fill('admin');
    await page.locator('[name=password]').fill('Admin-password-1');
    await page.locator('[id=login-button]').click();
    await page.waitForURL((url) => !url.toString().includes('/Login'));
}

/** SuiteCRM 7's menu behind the person at the top right; it holds the way to Admin. */
const userMenu = () => page.locator('.globalLinks-desktop button');
const adminInUserMenu = () => page.locator('.globalLinks-desktop a').filter({ hasText: /^\s*Admin\s*$/ });

function adminEntry(name) {
    if (IN_SUITECRM_7) {
        return page.locator('a.tabDetailViewDL2Link').filter({ hasText: name });
    }
    return page.locator('[href][title]').filter({ hasText: name });
}

/** The Admin page. SuiteCRM 8's reads its texts when it starts, so a page that must show new ones is loaded afresh. */
async function openAdmin({ afresh = false } = {}) {
    if (IN_SUITECRM_7) {
        await userMenu().click();
        await adminInUserMenu().click();
        await adminEntry('Module Loader').waitFor();
        return;
    }
    await page.goto(`${CRM}/#/administration`);
    if (afresh) {
        await page.reload();
    }
    await adminEntry('Module Loader').waitFor();
}

async function openFromAdmin(name) {
    await openAdmin();
    await adminEntry(name).click();
}

async function openDeliveries() {
    await openFromAdmin('Webhook deliveries');
    await screen.locator('[id=deliveries_title]').waitFor();
}

/** The list of deliveries, loaded again, until a row of this record shows all of these texts (its event, its status). */
async function awaitDelivery(recordName, ...texts) {
    await until(`the delivery of ${recordName} to show ${texts.join(', ')}`, async () => {
        await screen.locator('[id=filter_all]').click();
        await screen.locator('[id=deliveries_title]').waitFor();
        const rows = texts.reduce(
            (found, text) => found.filter({ hasText: text }),
            screen.locator('[data-delivery]').filter({ hasText: recordName })
        );
        return (await rows.count()) > 0;
    });
}

const leadField = (name) => page.locator(`scrm-field.field-name-${name} input`);
const saveButton = () => page.getByRole('button', { name: 'Save', exact: true }).first();
const editButton = () => page.getByRole('button', { name: 'Edit', exact: true }).first();

/** Fills SuiteCRM's new-lead form and saves it; answers the address of the saved lead. */
async function createLead(firstName, lastName, company, phone) {
    await page.goto(`${CRM}/#/leads/edit`);
    await leadField('full_name').nth(1).waitFor();
    await leadField('full_name').nth(0).fill(firstName);
    await leadField('full_name').nth(1).fill(lastName);
    await leadField('account_name').fill(company);
    await leadField('phone_work').fill(phone);
    await saveButton().click();
    await page.waitForURL(/leads\/record\//);
    await editButton().waitFor();
    return page.url();
}

/** The add-on's description carries a style (manifest.php); a grid of the Module Loader must not print it as text. */
async function awaitNoStyleAsText(id) {
    await until(`the description in ${id} to show no style as text`, () =>
        screen.locator(`[id=${id}]`).evaluate((el) => !el.innerText.includes('box-sizing'))
    );
}

/**
 * The grid of the uploaded package as that style leaves it: the column headers apart, and the buttons of a row in line.
 * Only this grid carries the style: SuiteCRM strips it from the description it keeps for the installed package.
 */
async function awaitTidyGrid(id) {
    const grid = screen.locator(`[id=${id}]`);
    await until(`the headers of ${id} to be apart`, () =>
        grid.evaluate((el) => ![...el.querySelectorAll('.yui-dt-hd .yui-dt-liner')].some((liner) => liner.scrollWidth > liner.clientWidth))
    );
    await until(`the buttons of ${id} to be in line`, () =>
        grid.evaluate((el) => new Set([...el.querySelectorAll('.yui-dt-bd input.button')].map((button) => button.getBoundingClientRect().top)).size === 1)
    );
    await awaitNoStyleAsText(id);
}

/** A terminal as an administrator sees it: the text the test saved, its command lines ($ ...) typed, the rest printed. */
async function terminalShot(name, file) {
    const html = (text) => text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
    const lines = readFileSync(`terminal/${file}`, 'utf8')
        .trimEnd()
        .split('\n')
        .map((line) => (line.startsWith('$ ') ? `<b><i>$</i> ${html(line.slice(2))}</b>` : html(line)));
    await page.setContent(`<style>
        body { margin: 0; }
        pre { margin: 0; padding: 22px 26px; width: 880px; box-sizing: content-box; white-space: pre-wrap;
              background: #1e1f24; color: #d6d8dd; font: 17px/1.5 'DejaVu Sans Mono', monospace; }
        b { color: #ffffff; font-weight: normal; }
        i { color: #7fd48a; font-style: normal; }
    </style><pre>${lines.join('\n')}</pre>`);
    await page.locator('pre').screenshot({ path: `${OUT}/${name}.png` });
    console.log(`  ${name}.png`);
}

/** The install in the Module Loader, up to the konnek section it adds to Admin. */
async function install() {
    // --- Install in the Module Loader -----------------------------------------------------------------------------
    console.log('install');
    await openFromAdmin('Module Loader');
    await screen.locator('[name=upgrade_zip]').setInputFiles(ZIP);
    await shot('01-module-loader-upload');
    await screen.locator('[value=Upload]').click();
    await screen.locator('[name=btn_mode][value=Install]').waitFor();
    await awaitTidyGrid('patch_downloads');
    await shot('02-module-loader-install');
    await screen.locator('[name=btn_mode][value=Install]').click();
    await screen.locator('[value=Commit]').waitFor();
    await shot('03-module-loader-commit');
    await screen.locator('[value=Commit]').click();
    await screen.locator("[value='Back to Module Loader']").click();
    await screen.locator('[id=installed_grid]').filter({ hasText: 'konnek webhooks' }).waitFor();
    await awaitNoStyleAsText('installed_grid');
    await shot('04-module-loader-installed');

    // --- The konnek section in Admin ------------------------------------------------------------------------------
    console.log('admin');
    await openAdmin({ afresh: true });
    await adminEntry('Webhook subscriptions').waitFor();
    if (IN_SUITECRM_7) {
        await adminEntry('Webhook settings').scrollIntoViewIfNeeded();
    }
    await shot('05-admin-konnek-section');

}

/** The installation in SuiteCRM 7.15, from the way to Admin to the first screen of the add-on. */
async function suiteCrm7() {
    await signIn();
    await userMenu().click();
    await adminInUserMenu().waitFor();
    await shot('00-admin-menu');
    await install();
    await adminEntry('Webhook subscriptions').click();
    await screen.locator('[id=no_subscriptions]').waitFor();
    await shot('06-subscriptions-empty');
}

/** From the install in the Module Loader to the update, with the add-on at work in between. */
async function walk() {
    await signIn();
    await install();

    // --- A subscription -------------------------------------------------------------------------------------------
    console.log('subscription');
    await adminEntry('Webhook subscriptions').click();
    await screen.locator('[id=no_subscriptions]').waitFor();
    await shot('06-subscriptions-empty');
    await screen.locator('[id=create_subscription]').click();
    await screen.locator('[id=name]').fill('New leads');
    await screen.locator('[id=module_name]').selectOption('Leads');
    await screen.locator('[id=events]').selectOption(['created', 'updated']);
    await screen.locator('[id=address]').fill(KONNEK_ADDRESS);
    await screen.locator('[id=key_value]').fill(KEY);
    await screen.locator('[id=signing_secret]').fill(SIGNING_SECRET);
    if (!(await screen.locator('[id=active]').isChecked())) {
        throw new Error('Active is not ticked on a new subscription');
    }
    await screen.locator('body').evaluate(() => document.activeElement.blur());
    await shot('07-subscription-form');
    await screen.locator('[id=SAVE]').first().click();
    await screen.locator('[id=send_test]').waitFor();
    await shot('08-subscription-saved');

    // --- The edit form: the saved key and signing secret do not come back, and empty fields keep them --------------
    console.log('edit form');
    await screen.locator('[id=tab-actions] > a').click();
    await screen.locator('[id=edit_button]').click();
    await screen.locator('[id=key_value_hint]').waitFor();
    for (const field of ['key_value', 'signing_secret']) {
        if ((await screen.locator(`[id=${field}]`).inputValue()) !== '') {
            throw new Error(`the edit form sent the saved ${field} back to the browser`);
        }
    }
    await shot('09-subscription-edit-form');
    await screen.locator('[id=SAVE]').first().click();
    await screen.locator('[id=send_test]').waitFor();

    // --- The test message -----------------------------------------------------------------------------------------
    console.log('test message');
    await konnekAnswers(202);
    await screen.locator('[id=send_test]').click();
    await screen.locator('[id=test_result]').filter({ hasText: 'konnek accepted the test message.' }).waitFor();
    await shot('10-test-message-accepted');
    await konnekAnswers(401);
    await screen.locator('[id=send_test]').click();
    await screen.locator('[id=test_result]').filter({ hasText: 'did not accept the key or signing secret' }).waitFor();
    await shot('11-test-message-refused');
    await konnekAnswers(202);

    await openFromAdmin('Webhook subscriptions');
    await screen.locator('a').filter({ hasText: 'New leads' }).first().waitFor();
    await shot('12-subscriptions-list');

    // --- A record changes -----------------------------------------------------------------------------------------
    console.log('records');
    const annaBerg = await createLead('Anna', 'Berg', 'Berg Elektro GmbH', '030 1234567');
    // The counts under Relationships fill in a moment after the lead shows.
    await page.waitForTimeout(1500);
    await shot('13-lead-created');
    await openDeliveries();
    await awaitDelivery('Anna Berg', 'Sent');
    await shot('14-deliveries-sent');

    await page.goto(annaBerg);
    await editButton().click();
    await leadField('title').fill('Managing director');
    await saveButton().click();
    await editButton().waitFor();
    await openDeliveries();
    await awaitDelivery('Anna Berg', 'Updated', 'Sent');

    // --- A delivery that fails, and sending it again --------------------------------------------------------------
    console.log('failed delivery');
    await konnekAnswers(401);
    await createLead('Tom', 'Weber', 'Weber Haustechnik', '030 7654321');
    await openDeliveries();
    await awaitDelivery('Tom Weber', 'Failed');
    await openAdmin({ afresh: true });
    await adminEntry('Webhook deliveries (1 failed)').waitFor();
    await shot('15-admin-failed-count');
    await adminEntry('Webhook deliveries (1 failed)').click();
    await screen.locator('[id=deliveries_title]').waitFor();
    await shot('16-deliveries-failed');

    // konnek takes three seconds to answer, so the list still says Waiting when the picture is taken.
    await konnekAnswers(202, 3);
    await screen.locator('[data-delivery]').filter({ hasText: 'Tom Weber' }).locator('[data-field=send_again]').click();
    await screen.locator('[id=sending_again]').waitFor();
    await shot('17-deliveries-sending-again');
    await awaitDelivery('Tom Weber', 'Sent');
    await shot('18-deliveries-sent-again');

    // --- Settings -------------------------------------------------------------------------------------------------
    console.log('settings');
    await openFromAdmin('Webhook settings');
    await screen.locator('[id=timeout_seconds]').waitFor();
    await shot('19-settings');

    // --- Update to a newer version: the zip goes over the installed add-on, no uninstall -------------------------
    console.log('update');
    await openFromAdmin('Module Loader');
    await screen.locator('[name=upgrade_zip]').setInputFiles(UPDATE_ZIP);
    await screen.locator('[value=Upload]').click();
    await screen.locator('[name=btn_mode][value=Install]').waitFor();
    await awaitTidyGrid('patch_downloads');
    await shot('20-module-loader-update-upload');
    await screen.locator('[name=btn_mode][value=Install]').click();
    await screen.locator('[value=Commit]').waitFor();
    await shot('21-module-loader-update-ready');
    await screen.locator('[value=Commit]').click();
    await screen.locator("[value='Back to Module Loader']").click();
    await screen.locator('[id=installed_grid] tr').filter({ hasText: 'konnek webhooks' }).filter({ hasText: '0.0.1' }).waitFor();
    await awaitNoStyleAsText('installed_grid');
    await shot('22-module-loader-updated');
}

/** The move to a new SuiteCRM: the two terminals of the test's script runs, and the subscriptions that arrived. */
async function backup() {
    await terminalShot('23-export-script', 'export.txt');
    await terminalShot('24-import-script', 'import.txt');
    console.log('imported');
    await signIn();
    await openFromAdmin('Webhook subscriptions');
    await screen.locator('a').filter({ hasText: 'New contacts' }).first().waitFor();
    await shot('25-imported-subscriptions');
}

/** Removing the add-on; it comes after the export, which needs the add-on installed. */
async function uninstall() {
    await signIn();
    console.log('uninstall');
    await openFromAdmin('Module Loader');
    await screen.locator('[id=installed_grid] tr').filter({ hasText: 'konnek webhooks' }).locator('[value=Uninstall]').click();
    await screen.locator('[value=Commit]').waitFor();
    await shot('26-module-loader-uninstall');
    await screen.locator('[value=Commit]').click();
    await screen.locator("[value='Back to Module Loader']").click();
    await screen.locator('[id=installed_grid] tr').filter({ hasText: 'konnek webhooks' }).waitFor({ state: 'detached' });
}

const phases = { walk, backup, uninstall, 'suitecrm-7': suiteCrm7 };
if (!phases[PHASE]) {
    throw new Error(`unknown PHASE: ${PHASE}`);
}
await phases[PHASE]();

await browser.close();
console.log('done');
