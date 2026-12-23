import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

const STATUSES = ['Created', 'Assigned', 'Picked up', 'In transit', 'Delivered', 'Failed'];

function column(page: Page, status: string) {
    return page.locator(`#column-${status}`);
}

/** Every request the page makes stays on the app's own origin: no CDN, no map tiles, no fonts from elsewhere. */
function trackForeignRequests(page: Page, origin: string): string[] {
    const foreign: string[] = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (!['data:', 'blob:'].includes(url.protocol) && url.origin !== origin) {
            foreign.push(request.url());
        }
    });
    return foreign;
}

test('the board shows every status with sample data and fits the screen', async ({ page, baseURL }, info) => {
    const foreign = trackForeignRequests(page, new URL(baseURL!).origin);
    await page.goto('/');

    await expect(page.getByRole('heading', { level: 1, name: 'Freight dispatch' })).toBeVisible();
    for (const status of STATUSES) {
        await expect(page.getByRole('heading', { level: 2, name: new RegExp(`^${status}`) })).toBeVisible();
    }
    await expect(page.locator('.card')).not.toHaveCount(0);
    await expect(page.getByRole('heading', { level: 2, name: 'Fleet' })).toBeVisible();

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow, 'no horizontal page scroll').toBe(0);
    expect(foreign, 'requests to other hosts').toEqual([]);

    await page.screenshot({ path: info.outputPath(`board-${info.project.name}.png`), fullPage: true });
    if (process.env.DOCS_SCREENSHOTS && info.project.name === 'desktop-1440') {
        await page.screenshot({ path: 'docs/board.png' });
    }
});

test('no WCAG 2.2 A/AA violations (axe-core), contrast included', async ({ page }) => {
    await page.goto('/');
    const results = await new AxeBuilder({ page })
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
        .analyze();

    expect(results.violations.map((v) => `${v.id}: ${v.nodes.length} × ${v.help}`)).toEqual([]);
});

test('keyboard users get a skip link and a visible focus ring', async ({ page, isMobile }) => {
    test.skip(isMobile, 'no keyboard on the phone profile');
    await page.goto('/');

    await page.keyboard.press('Tab');
    const skip = page.getByRole('link', { name: 'Skip to the board' });
    await expect(skip).toBeFocused();
    await expect(skip).toBeInViewport();

    await page.locator('#origin').focus();
    await page.keyboard.press('Tab');
    await expect(page.locator('#destination')).toBeFocused();
    const outline = await page.locator('#destination').evaluate((el) => {
        const style = getComputedStyle(el);
        return { width: style.outlineWidth, style: style.outlineStyle };
    });
    expect(outline).toEqual({ width: '3px', style: 'solid' });
});

test('a dispatcher moves a shipment through its whole life cycle', async ({ page }, info) => {
    const origin = `Tallinn ${info.project.name} ${Date.now() % 100000}`;
    await page.goto('/');

    await page.getByLabel('From').fill(origin);
    await page.getByLabel('To').fill('Riga');
    await page.getByLabel('Weight (kg)').fill('420');
    await page.getByRole('button', { name: 'Create shipment' }).click();
    await expect(page.getByRole('status')).toHaveText('Shipment created.');

    const card = () => page.locator('.card', { hasText: origin });
    await expect(column(page, 'created').locator('.card', { hasText: origin })).toBeVisible();

    // Pick a vehicle with room: the busy driver/vehicle rules are covered by the unit tests.
    await card().locator('summary', { hasText: 'Assign' }).click();
    await card().getByLabel('Driver').selectOption({ label: 'Jonas Weber (on FD 460)' });
    await card().getByLabel('Vehicle').selectOption({ index: 7 });
    await card().getByRole('button', { name: /^Confirm assignment/ }).click();
    await expect(column(page, 'assigned').locator('.card', { hasText: origin })).toBeVisible();

    for (const [button, status] of [['Pick up', 'picked_up'], ['Depart', 'in_transit'], ['Deliver', 'delivered']]) {
        await card().getByRole('button', { name: new RegExp(`^${button}`) }).click();
        await expect(column(page, status).locator('.card', { hasText: origin })).toBeVisible();
    }
    await expect(card().getByRole('button')).toHaveCount(0);
});

test('a rule violation is explained, not hidden', async ({ page }, info) => {
    const origin = `Kaunas ${info.project.name} ${Date.now() % 100000}`;
    await page.goto('/');
    await page.getByLabel('From').fill(origin);
    await page.getByLabel('To').fill('Vilnius');
    await page.getByLabel('Weight (kg)').fill('39000');
    await page.getByRole('button', { name: 'Create shipment' }).click();
    await expect(page.getByRole('status')).toHaveText('Shipment created.');

    const card = page.locator('.card', { hasText: origin });
    await card.locator('summary', { hasText: 'Assign' }).click();
    await card.getByLabel('Vehicle').selectOption({ index: 0 });
    await card.getByRole('button', { name: /^Confirm assignment/ }).click();

    await expect(page.getByRole('alert')).toContainText('does not fit');
    await expect(column(page, 'created').locator('.card', { hasText: origin })).toBeVisible();
});

test('a change made elsewhere appears live, without reloading', async ({ page, browser, baseURL }, info) => {
    const origin = `Bergen ${info.project.name} ${Date.now()}`;
    await page.goto('/');
    await page.evaluate(() => ((window as unknown as { boardMarker: string }).boardMarker = 'same page'));
    await expect(page.locator('turbo-mercure-stream-source')).toHaveAttribute('connected');

    const other = await browser.newContext();
    const response = await other.request.post(`${baseURL}/api/shipments`, {
        data: { origin, destination: 'Stavanger', weightKg: 300 },
    });
    expect(response.status()).toBe(201);
    await other.close();

    await expect(column(page, 'created').locator('.card', { hasText: origin })).toBeVisible({ timeout: 10_000 });
    await expect(page.locator('#announcer')).toContainText('created.');
    expect(await page.evaluate(() => (window as unknown as { boardMarker?: string }).boardMarker)).toBe('same page');
});

test('the OpenAPI documentation is served by the app itself', async ({ page, baseURL }) => {
    const foreign = trackForeignRequests(page, new URL(baseURL!).origin);
    await page.goto('/api/doc');

    await expect(page.getByText('Freight dispatch API')).toBeVisible();
    await expect(page.getByText('/api/shipments/{id}/assign').first()).toBeVisible();
    expect(foreign, 'requests to other hosts').toEqual([]);
});

test('a live update keeps an open panel, the chosen values and focus', async ({ page, browser, baseURL }, info) => {
    const origin = `Aarhus ${info.project.name} ${Date.now()}`;
    await page.goto('/');
    await expect(page.locator('turbo-mercure-stream-source')).toHaveAttribute('connected');
    const card = column(page, 'created').locator('.card').last();
    const reference = await card.locator('.card__ref').innerText();
    await card.locator('summary', { hasText: 'Assign' }).click();
    const vehicle = card.getByLabel('Vehicle');
    await vehicle.selectOption({ index: 3 });
    const chosen = await vehicle.inputValue();
    await vehicle.focus();

    // A new shipment from elsewhere re-renders the whole "Created" column, including this card.
    const other = await browser.newContext();
    expect((await other.request.post(`${baseURL}/api/shipments`, { data: { origin, destination: 'Odense', weightKg: 80 } })).status()).toBe(201);
    await other.close();
    await expect(column(page, 'created').locator('.card', { hasText: origin })).toBeVisible({ timeout: 10_000 });

    const same = column(page, 'created').locator('.card', { hasText: reference });
    await expect(same.getByLabel('Vehicle')).toBeVisible();
    await expect(same.getByLabel('Vehicle')).toHaveValue(chosen);
    await expect(same.getByLabel('Vehicle')).toBeFocused();
});
