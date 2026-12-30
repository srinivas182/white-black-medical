import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

test('nobody leaves recovery without the score: look, record, score, leave, sign', async ({ page }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', '--coming=', '--operations=', '--theatre', '--monitors', '--sleep']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await page.goto('/centre/theatre');
    await page.getByRole('button', { name: 'Sleep and recovery' }).click();
    await expect(page.getByRole('heading', { name: '1 score is due' })).toBeVisible();
    await looksRight(page, 'sleep-board');

    // The score is too old.
    await page.getByRole('button', { name: /^Open recovery: / }).click();
    await expect(page.getByText('Cannot leave yet.', { exact: false })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Leaves recovery' })).toHaveCount(0);
    await looksRight(page, 'sleep-recovery');
    await page.getByRole('button', { name: 'Take the score' }).click();
    await page.getByRole('button', { name: 'Write down the score' }).click();
    await expect(page.getByText('Choose one.').first()).toBeVisible();
    await page.getByRole('button', { name: /Yes \(3\)$/ }).click();
    await page.getByRole('button', { name: /Alone \(3\)$/ }).click();
    await page.getByRole('button', { name: /Little or none \(2\)$/ }).click();
    await expect(page.getByText('of 7 points that are needed', { exact: false })).toBeVisible();
    await looksRight(page, 'sleep-score');
    await page.getByRole('button', { name: 'Write down the score' }).click();
    await expect(done(page)).toContainText('Enough points');
    await page.getByRole('button', { name: 'Leaves recovery' }).click();
    await page.getByRole('button', { name: /To the ward$/ }).click();
    await page.getByLabel(/^Who takes over there\?/).fill('Sister Moloi');
    await page.getByLabel(/^What does the next place have to know\?/).fill('Look at the hand each hour');
    await page.getByRole('button', { name: 'Leaves recovery' }).click();
    await expect(done(page)).toContainText('Left recovery, with the score');
    await page.getByRole('button', { name: 'Sign the record' }).click();
    await page.getByRole('checkbox', { name: /^I have read the whole record/ }).click();
    await page.getByRole('button', { name: 'Sign the record' }).click();
    await expect(done(page)).toContainText('Signed');

    // Somebody who sleeps now: what came from the monitor, and what a person typed.
    await page.goto('/centre/sleep');
    const row = (what: string) => page.getByRole('row', { name: new RegExp(what) }).or(page.getByRole('listitem').filter({ hasText: what })).getByRole('button', { name: /^Open sleep: / }).first();
    await row('at the hip').click();
    await expect(page.getByText('This page has no alarm.')).toBeVisible();
    await looksRight(page, 'sleep-record');
    await page.getByRole('button', { name: 'Something was given' }).click();
    await page.getByLabel(/^What was given\?/).fill('Example: medicine C');
    await page.getByLabel(/^How much\?/).fill('3 units');
    await page.getByRole('button', { name: /Into a vein$/ }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Example: medicine C, 3 units, into a vein')).toBeVisible();

    await page.goto('/centre/sleep');
    await row('at the shoulder').click();
    await page.getByRole('button', { name: 'Begin the look' }).click();
    await page.getByRole('button', { name: 'Sign with my name' }).click();
    await expect(page.getByText('Write what you plan.')).toBeVisible();
    await looksRight(page, 'sleep-look');

    await page.goto('/centre/sleep/rules');
    await expect(page.getByRole('heading', { name: 'Both count' })).toBeVisible();
    await page.getByRole('button', { name: 'Change the score' }).click();
    await page.getByLabel(/^Enough to leave/).fill('99');
    await page.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(page.getByText('Nobody can reach this', { exact: false })).toBeVisible();
    await looksRight(page, 'sleep-rules');
});
