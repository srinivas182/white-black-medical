import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

test('one ward beside the old system: a difference that could have harmed, the talk, a chart typed blind, and a lead who signs', async ({ page }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', '--quality=', '--ward-pilot']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Beside the old system' }).click();
    await expect(page.getByRole('heading', { name: 'One difference could have harmed' })).toBeVisible();
    await looksRight(page, 'pilot-board');

    // The lead of the doctors looks at it.
    await page.getByRole('button', { name: /^Open the chart of/ }).filter({ visible: true }).first().click();
    await expect(page.getByRole('heading', { name: 'Something could have harmed' })).toBeVisible();
    await page.getByRole('button', { name: /^Say something else: Allergy/ }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Say if it could have harmed.')).toBeVisible();
    await page.getByRole('button', { name: 'Ours was wrong, and it is repaired' }).click();
    await page.getByRole('button', { name: 'No', exact: true }).click();
    await page.getByLabel('What did you find?').fill('The allergy stands here now. No medicine of this kind was given');
    await looksRight(page, 'pilot-chart');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('This line is explained.');
    await expect(page.getByRole('heading', { name: 'Every difference is explained' })).toBeVisible();
    await page.getByRole('button', { name: 'All charts' }).click();

    // A few minutes, standing.
    await expect(page.getByRole('heading', { name: 'Today nobody has talked yet' })).toBeVisible();
    await page.getByRole('button', { name: 'Begin the talk of today' }).click();
    await page.getByRole('button', { name: 'The talk is over' }).click();
    await expect(page.getByText('Choose who was there.')).toBeVisible();
    await page.getByRole('checkbox', { name: 'Sister Grace Moloi' }).click();
    await page.getByLabel('What nearly went wrong?').fill('A tablet stood at the wrong bed');
    await page.getByRole('button', { name: /^It goes on/ }).click();
    await looksRight(page, 'pilot-talk');
    await page.getByRole('button', { name: 'The talk is over' }).click();
    await expect(done(page)).toContainText('Written down');
    await page.getByRole('button', { name: 'Make a task: A tablet stood at the wrong bed' }).click();
    await page.getByLabel('Who does it?').selectOption({ label: 'Sister Grace Moloi' });
    await page.getByLabel('Until').fill('2031-01-15');
    await page.getByRole('button', { name: 'Give the task' }).click();
    await expect(done(page)).toContainText('The task is given');

    // The old chart, typed without seeing ours.
    await page.getByRole('button', { name: /^Compare .*, bed/ }).click();
    await expect(page.getByText('Our chart is not shown here.', { exact: false })).toBeVisible();
    await page.getByLabel(/^Blood pressure, upper/).fill('122');
    await page.getByLabel('Time').nth(0).fill('08:10');
    await page.getByLabel(/^Blood pressure, lower/).fill('78');
    await page.getByLabel('Time').nth(1).fill('08:10');
    await page.getByRole('button', { name: 'Medicine', exact: true }).click();
    await page.getByLabel(/^Medicine/).fill('Trialin 5 mg');
    await page.getByLabel('Time').last().fill('09:05');
    await page.getByRole('button', { name: /^Compare now \(3 lines\)/ }).click();
    await expect(page.getByText('Choose what happened.')).toBeVisible();
    await page.getByLabel('What happened?').selectOption('given');
    await page.getByRole('checkbox', { name: /^Every measurement/ }).click();
    await looksRight(page, 'pilot-type');
    await page.getByRole('button', { name: /^Compare now \(3 lines\)/ }).click();
    await expect(done(page)).toContainText('Both charts stand side by side');
    await expect(page.getByText('You typed this chart.')).toBeVisible();
    await expect(page.getByRole('button', { name: /^Say why/ })).toHaveCount(0);
    await page.getByRole('button', { name: 'All charts' }).click();

    // The other ward is at its end. One lead has signed, the other one looks at it now.
    await page.getByRole('button', { name: /^Ward B/ }).click();
    await expect(page.getByRole('heading', { name: 'The two leads can look at it' })).toBeVisible();
    await page.getByRole('button', { name: 'Put my name under it' }).click();
    await expect(page.getByText('Write in your own words what you looked at, and what you think.')).toBeVisible();
    await page.getByLabel('What did you look at, and what do you think?').fill('I read all charts of the two weeks. From my side the ward may go on');
    await looksRight(page, 'pilot-sign');
    await page.getByRole('button', { name: 'Put my name under it' }).click();
    await expect(done(page)).toContainText('Your name stands under it');
    await expect(page.getByRole('heading', { name: 'Both leads have signed' })).toBeVisible();
    await page.getByRole('button', { name: 'Report' }).click();
    await expect(page.getByText('It does not say that a ward is safe.', { exact: false })).toBeVisible();
    await looksRight(page, 'pilot-paper');
});
