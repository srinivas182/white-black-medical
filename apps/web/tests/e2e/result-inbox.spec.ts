import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

async function enter(page: Page) {
    const [owner, patient] = [number(), number()];
    const centre = `Inbox ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--follow=${patient}`, '--inbox']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

/** Every tap of a person on something that answers. A tap on a label that ticks a box is one. */
async function count(page: Page) {
    await page.evaluate(() => { const w = window as unknown as { taps: number }; w.taps = 0; document.addEventListener('click', (e) => { if (e.isTrusted && (e.target as HTMLElement).closest('button, a, input, select, label, summary')) w.taps++; }, true); });
    return () => page.evaluate(() => (window as unknown as { taps: number }).taps);
}

test('an order of three tests takes fewer taps, and asks the same questions', async ({ page }) => {
    test.setTimeout(150_000);
    await enter(page);
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Lindiwe Mthembu' }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: /^Tests/ }).filter({ visible: true }).filter({ hasText: /sample|taken|way|take/ }).first().click();
    await expect(page.getByText('With one tap')).toBeVisible();
    const why = page.getByLabel(/^Why\?/);

    // As before: each test by hand, and the reason typed.
    let taps = await count(page);
    for (const name of ['Blood count', 'Kidney and salts', 'Sugar']) await page.getByRole('button', { name, exact: true }).click();
    await why.click();
    await why.fill('First visit');
    await press(page, 'Order');
    // Sugar was ordered some days ago already. That question stays in both ways.
    await expect(page.getByRole('button', { name: 'It is needed again' })).toBeVisible();
    const before = await taps();

    await page.reload();
    await expect(page.getByText('With one tap')).toBeVisible();
    taps = await count(page);
    await page.getByRole('button', { name: /^First visit/ }).click();
    await expect(why).toHaveValue('First visit, to know where we start');
    await expect(page.getByRole('button', { name: 'HIV test', exact: true })).toHaveAttribute('aria-pressed', 'false');
    await looksRight(page, 'inbox-order');
    await press(page, 'Order');
    await expect(page.getByRole('button', { name: 'It is needed again' })).toBeVisible();
    const after = await taps();
    test.info().annotations.push({ type: 'taps', description: `${before} before, ${after} now` });
    console.log(`Taps until the order is sent: ${before} before with typing, ${after} now without`);
    expect([before, after]).toEqual([5, 2]);
    await press(page, 'It is needed again');
    await expect(done(page)).toContainText('is written down');

    // The next order on the same page is a new one, and not the old one once more.
    const first = /Order (\d+)/.exec(await done(page).innerText())![1];
    await expect(why).toHaveValue('');
    await page.getByRole('button', { name: 'Blood count', exact: true }).click();
    await why.fill('Once more');
    await press(page, 'Order');
    await press(page, 'It is needed again');
    await expect(done(page)).toContainText(`Order ${Number(first) + 1} is written down`);

    // An own set, and away again.
    await page.getByRole('button', { name: 'Blood count', exact: true }).click();
    await page.getByRole('button', { name: 'Sugar', exact: true }).click();
    await press(page, 'Keep these as a set');
    await press(page, 'Keep the set');
    await expect(page.getByText('Give the set a short name, at most 40 letters.')).toBeVisible();
    await page.getByLabel('Name of the set').fill('Tired');
    await press(page, 'Keep the set');
    await expect(page.getByRole('button', { name: /^Tired/ })).toHaveAttribute('aria-pressed', 'true');
    await page.getByText('Change the sets').click();
    await press(page, 'Take the set Tired away');
    await expect(page.getByRole('button', { name: /^Tired/ })).toHaveCount(0);
});

test('a doctor reads all results in one list, answers a question, and stands in for a colleague', async ({ page }) => {
    test.setTimeout(180_000);
    await enter(page);
    await menu(page, 'Results');
    await expect(page.getByRole('heading', { name: '1 cannot wait' })).toBeVisible();
    await expect(page.getByText('You also read for Dr Sizwe Ndlovu.')).toBeVisible();
    await looksRight(page, 'inbox-list');
    const taps = await count(page);
    const rows = await page.getByTestId('row').filter({ has: page.getByRole('button', { name: /^Read / }) }).count();
    expect(rows).toBeGreaterThan(3);
    await press(page, 'Begin');
    for (let i = 0; i < rows; i++) {
        const button = page.getByRole('button', { name: 'I have read it', exact: true });
        await expect(button).toBeVisible();
        const key = await page.getByTestId('row').filter({ has: button }).getAttribute('id');
        if (i === 0) await looksRight(page, 'inbox-read');
        await button.click();
        await expect(page.locator(`[id="${key}"]`)).toHaveCount(0);
    }
    // One tap for each result, and one to begin.
    expect(await taps()).toBe(rows + 1);
    await expect(page.getByRole('button', { name: 'I have read it', exact: true })).toHaveCount(0);

    await press(page, 'Answer Karabo Mahlangu');
    await page.getByLabel(/^Your answer/).fill('Yes, one piece of fruit is fine.');
    await press(page, 'Send my answer');
    await expect(done(page)).toContainText('Your answer is sent');
    await press(page, 'Lindiwe Mthembu knows about Sugar');
    await page.getByLabel('How did the patient hear it?').fill('In the room, last week');
    await press(page, 'Write it down');
    await expect(done(page)).toContainText('Written down');

    await press(page, 'End: Dr Naledi Mokoena reads for Dr Sizwe Ndlovu');
    await expect(done(page)).toContainText('Ended');
    await press(page, 'I am away');
    await press(page, 'Write it down');
    await expect(page.getByText('Choose who stands in.')).toBeVisible();
    await page.getByLabel('Who reads the results?').selectOption({ label: 'Dr Sizwe Ndlovu' });
    await page.getByLabel('Last day').fill(await page.getByLabel('First day').inputValue());
    await looksRight(page, 'inbox-away');
    await press(page, 'Write it down');
    await expect(page.getByRole('button', { name: 'End: Dr Sizwe Ndlovu reads for Dr Naledi Mokoena' })).toBeVisible();
});

test('a short film shows how it goes, with words and without sound', async ({ page }) => {
    test.setTimeout(120_000);
    await enter(page);
    await page.goto('/centre/help');
    await page.getByRole('button', { name: /^Read results one after the other/ }).click();
    const film = page.getByRole('region', { name: 'Read results one after the other' });
    await expect(film.getByText('1 of 5')).toBeVisible();
    // The picture is really there.
    await expect.poll(() => film.locator('img').evaluate((i: HTMLImageElement) => i.naturalWidth)).toBeGreaterThan(300);
    await press(page, 'Play');
    await expect(film.getByText('2 of 5')).toBeVisible({ timeout: 15_000 });
    await press(page, 'Pause');
    await looksRight(page, 'inbox-film');
    for (const n of [3, 4, 5]) { await press(page, 'Next'); await expect(film.getByText(`${n} of 5`)).toBeVisible(); }
    await expect(page.getByRole('button', { name: 'Next', exact: true })).toBeDisabled();
    await press(page, 'Take me there');
    await expect(page).toHaveURL(/centre\/results/);
});
