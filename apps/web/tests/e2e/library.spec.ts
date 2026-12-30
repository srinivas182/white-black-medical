import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

test('a centre takes a copy, lends something of its own, and HQ reads it first', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, boss] = [number(), number()];
    const centre = `Lender ${owner.slice(5)}`;
    // Letters only: a long number may not go out.
    const title = `Usual visit ${[...owner.slice(4)].map((d) => 'abcdefghij'[Number(d)]).join('')}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--steps', '--library'], { timeout: 120_000 });
    execFileSync('php', ['artisan', 'hq:add', boss, 'Naledi Mokoena', 'hq-super-admin']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await page.goto('/centre/library');
    await expect(page.getByText('6 of 8 centres say it helps').first()).toBeVisible();
    await page.getByRole('button', { name: 'Read: Quick visit for a paper (demo)' }).click();
    await expect(page.getByText('Ask which form it is')).toBeVisible();
    await looksRight(page, 'library-shelf');

    await page.getByLabel('Find', { exact: true }).fill('toilets');
    await expect(page.getByTestId('item')).toHaveCount(1);
    await page.getByRole('button', { name: 'Take a copy: Waiting room (demo)' }).click();
    await page.getByLabel('Name with you').fill('Our waiting room');
    await page.getByRole('button', { name: 'Make my copy' }).click();
    await expect(done(page)).toContainText('It is not in use yet');
    await page.goto('/centre/library');
    await page.getByTestId('item').filter({ hasText: 'Front desk in the morning' }).getByRole('button', { name: 'It helps', exact: true }).click();
    await expect(done(page)).toContainText('Nobody sees who has said it');

    await page.getByRole('button', { name: 'Look at it before sending: Doctor visit' }).click();
    await expect(page.getByText('This goes out, and nothing else')).toBeVisible();
    await page.getByLabel('Name for others').fill(title);
    await page.getByLabel('For whom is it, and what is better with it?').fill('For a usual visit. Call 082 123 4567 to ask us.');
    await page.getByLabel(/^No patient, no colleague/).check();
    await page.getByLabel(/^We wrote it ourselves/).check();
    await page.getByRole('button', { name: 'Send it to the library' }).click();
    await expect(page.getByText('This may not go out', { exact: false })).toBeVisible();
    await looksRight(page, 'library-send');
    await page.getByLabel('For whom is it, and what is better with it?').fill('For a usual visit. Nobody forgets to ask about allergies.');
    await page.getByRole('button', { name: 'Send it to the library' }).click();
    await expect(done(page)).toContainText('They never see that it comes from you');

    const hq = await someone(browser);
    await signIn(hq, boss);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(hq);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await hq.goto('/hq/library');
    const mine = hq.getByTestId('waits').filter({ hasText: title });
    await expect(mine).toContainText(centre);
    await looksRight(hq, 'library-hq');
    await mine.getByRole('button', { name: 'Yes, a doctor reads it too' }).click();
    await mine.getByLabel(/^I have read every line/).check();
    await mine.getByRole('button', { name: 'On to a doctor' }).click();
    await expect(done(hq)).toContainText('Another person of HQ types who has read it');
    await expect(hq.getByTestId('waits').filter({ hasText: title })).toContainText('Another person of HQ types which doctor');
});
