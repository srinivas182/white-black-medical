import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

async function come(page: Page, phone: string, place: string) {
    await signIn(page, phone);
    const door = page.getByRole('button', { name: new RegExp(place) });
    await door.click();
    await setUpSecondStep(page);
    await door.click();
}

test('a full operation with a missing swab, a sample, and a plan that says what does not fit', async ({ page }) => {
    test.setTimeout(300_000);
    const [desk, boss, surgeon] = [number(), number(), number()];
    const centre = `Hillside ${desk.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', number(), centre, `--beds=${desk}`, `--coming=${number()}`, `--operations=${surgeon}`, '--shelf', '--cases=', '--theatre', `--theatre-stock=${boss}`, '--count']);

    await come(page, boss, centre);
    await page.goto('/centre/theatre');
    await page.getByRole('row', { name: /at the hip/ }).or(page.getByRole('listitem').filter({ hasText: 'at the hip' })).getByRole('button', { name: /^Open/ }).click();
    await page.getByRole('button', { name: /^Count and samples/ }).click();
    await expect(page.getByRole('heading', { name: 'The last count is missing' })).toBeVisible();
    await looksRight(page, 'count-file');

    // Nobody sees how many it should be while counting.
    await page.getByRole('button', { name: 'Count now' }).click();
    await expect(page.getByText('Has to come out again')).toHaveCount(0);
    await page.getByRole('button', { name: 'Which count: Example: before the skin is closed' }).click();
    await page.getByRole('textbox', { name: 'Example: swabs' }).fill('29');
    await page.getByRole('textbox', { name: 'Example: needles' }).fill('6');
    await page.getByRole('button', { name: 'We have counted' }).click();
    await expect(page.getByText('Type a number at each line. Type 0 if there is none.')).toBeVisible();
    await page.getByRole('textbox', { name: 'Example: clamps' }).fill('12');
    await page.getByLabel('Who does it aloud with you?').selectOption({ label: 'Sister Zodwa Khumalo' });
    await looksRight(page, 'count-counting');
    await page.getByRole('button', { name: 'We have counted' }).click();
    await expect(page.getByRole('heading', { name: 'Stop. The count is wrong' })).toBeVisible();
    await expect(page.getByText('Example: swabs: 29 counted, 30 put in. One is missing')).toBeVisible();
    await looksRight(page, 'count-wrong');
    await page.getByRole('button', { name: 'The operation' }).click();
    await expect(page.getByText('Stop. The count is wrong.')).toBeVisible();
    await looksRight(page, 'count-operation');
    await page.getByRole('button', { name: /^Count and samples/ }).click();

    // Found it.
    await page.getByRole('button', { name: 'Count again' }).click();
    for (const [name, n] of [['swabs', '30'], ['needles', '6'], ['clamps', '12']] as const) await page.getByRole('textbox', { name: `Example: ${name}` }).fill(n);
    await page.getByLabel('Who does it aloud with you?').selectOption({ label: 'Sister Zodwa Khumalo' });
    await page.getByRole('button', { name: 'We have counted' }).click();
    await expect(done(page)).toContainText('No count proves that nothing was left behind');

    // A sample of the wrong side stops. Then the label, and somebody takes it.
    await page.getByRole('button', { name: 'Add a sample' }).click();
    await page.getByLabel(/^What is it, and from where/).fill('Example: skin at the hip');
    await page.getByRole('button', { name: 'Side of the sample: Left' }).click();
    await page.getByRole('button', { name: 'Put it on the list' }).click();
    await expect(page.getByText('The operation is on the other side: Right')).toBeVisible();
    await page.getByRole('button', { name: 'Side of the sample: Right' }).click();
    await page.getByRole('button', { name: 'Put it on the list' }).click();
    await expect(done(page)).toContainText('Print the label now');
    await page.getByRole('button', { name: 'Label for sample 2, Example: skin at the hip' }).click();
    await expect(page.getByRole('heading', { name: 'Label for sample 2' })).toBeVisible();
    await looksRight(page, 'count-label');
    await page.getByRole('button', { name: 'Count and samples' }).click();
    await page.getByRole('button', { name: /^Somebody takes it: sample 2/ }).click();
    await page.getByLabel('Who takes it away?').fill('Ben, porter');
    await page.getByLabel('To which laboratory?').fill('Demo laboratory');
    await page.getByRole('button', { name: 'It is on the way' }).click();
    await expect(done(page)).toContainText('until the laboratory has it');
    await page.goto('/centre/theatre/samples');
    await expect(page.getByRole('heading', { name: /missing for more than a day/ })).toBeVisible();
    await looksRight(page, 'count-samples');
    await page.goto('/centre/theatre/counts');
    await expect(page.getByRole('heading', { name: 'Your list counts' })).toBeVisible();
    await looksRight(page, 'count-list');

    // The plan. An emergency has no room.
    await page.goto('/centre/theatre/plan');
    await expect(page.getByRole('heading', { name: 'One emergency has no room' })).toBeVisible();
    await looksRight(page, 'plan-day');
    await page.getByRole('button', { name: /^Plan / }).first().click();
    await page.getByRole('button', { name: 'Room: Theatre 1' }).click();
    await page.getByLabel('Begins').fill('09:30');
    await page.getByLabel('Minutes in the room').fill('90');
    await page.getByRole('button', { name: 'Put it into the plan' }).click();
    await expect(page.getByText('This does not fit')).toBeVisible();
    await looksRight(page, 'plan-clash');
    await page.getByLabel(/Does it have to be then all the same/).fill('Example: it gets worse by the hour');
    await page.getByRole('button', { name: 'Put it in all the same' }).click();
    await expect(done(page)).toContainText('It stands in the plan');
    await expect(page.getByText('All the same: Example: it gets worse by the hour')).toBeVisible();
    await looksRight(page, 'plan-anyway');
});
