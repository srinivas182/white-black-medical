import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

test('a doctor orders from the note, reads a result in the story, and nothing is forgotten', async ({ page }) => {
    test.setTimeout(240_000);
    const [owner, patient] = [number(), number()];
    const centre = `Follow ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--follow=${patient}`]);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Follow-up');

    // The result that cannot wait stands with one person, by name.
    await expect(page.getByRole('heading', { name: '1 result needs you now' })).toBeVisible();
    await expect(page.getByText('Yours now')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Tests without a result' })).toBeVisible();
    await expect(page.getByText('Given to others')).toBeVisible();
    await looksRight(page, 'follow-board');
    await press(page, /^Done: Call: did he start/);
    await page.getByLabel(/^How did it go/).fill('He takes them since Friday');
    await press(page, 'It is done');
    await expect(done(page)).toBeVisible();
    await expect(page.getByText('did he start with the new tablets')).toHaveCount(0);
    await press(page, /^Another day: Ask about the blood pressure/);
    await page.getByLabel('New day').fill(new Date(Date.now() + 3 * 86_400_000).toISOString().slice(0, 10));
    await press(page, 'Move it');
    await expect(page.getByText('Why?').first()).toBeVisible();
    await page.getByLabel('Why?').fill('Nobody answers');
    await press(page, 'Move it');
    await expect(done(page)).toBeVisible();
    await press(page, /^Give it away: Look at the letter/);
    await page.getByLabel('Who does it now?').selectOption({ label: 'Dr Sizwe Ndlovu' });
    await press(page, 'Give it away');
    await expect(done(page)).toBeVisible();

    // Who is asked, one after the other.
    await press(page, '+ Dr Sizwe Ndlovu');
    await press(page, 'Save this order');
    await expect(done(page)).toBeVisible();
    await expect(page.getByText('1. Dr Sizwe Ndlovu')).toBeVisible();

    // The result: read it, and it is over.
    await press(page, /^Read .* now$/);
    await expect(page.getByRole('heading', { name: 'Who had it' })).toBeVisible();
    await looksRight(page, 'follow-result');

    // The note. Three things are ordered without leaving it.
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Zanele Dube' }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'Story and notes' }).click();
    await expect(page.getByRole('heading', { name: 'The story', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: /^Read Kidney and salts of/ }).first()).toBeVisible();
    await looksRight(page, 'follow-story');
    const write = page.getByRole('button', { name: 'Write a note' });
    if (await write.isVisible()) await write.click();
    await page.getByRole('textbox', { name: 'Why the person came' }).fill('Tired for three weeks');
    await press(page, 'Order tests');
    await expect(page.getByLabel(/^Why\?/).filter({ visible: true }).first()).toHaveValue('Tired for three weeks');
    await page.getByRole('button', { name: 'Blood count', exact: true }).click();
    await looksRight(page, 'follow-order');
    await press(page, 'Order, and write it into the note');
    await expect(page.getByRole('textbox', { name: 'What we do' })).toHaveValue(/Blood count/);
    await press(page, 'Do not forget');
    await page.getByLabel('What has to be done?').fill('Call about the tiredness');
    await press(page, 'In a week');
    await press(page, 'Put it on the list');
    await expect(page.getByRole('textbox', { name: 'What we do' })).toHaveValue(/Call about the tiredness/);
    // Nothing that was typed is gone.
    await expect(page.getByRole('textbox', { name: 'Why the person came' })).toHaveValue('Tired for three weeks');
    await looksRight(page, 'follow-note');
    await page.getByRole('textbox', { name: 'What I think it is' }).fill('Tiredness, cause open');
    await press(page, /^Sign the note/);
    await expect(done(page)).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Do not forget' }).filter({ visible: true }).first()).toBeVisible();
    await expect(page.getByText('Call about the tiredness').filter({ visible: true }).first()).toBeVisible();
});
