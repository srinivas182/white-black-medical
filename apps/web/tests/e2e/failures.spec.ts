import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

async function come(page: Page, phone: string, place: RegExp) {
    await signIn(page, phone);
    await page.getByRole('button', { name: place }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: place }).click();
}

test('a hospital plans a failure, practises it with a clock, calls the support, and repairs what did not work', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, support] = [number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    const naledi = `Naledi ${support.slice(5)}`;
    artisan('hq:add', support, naledi, 'hq-support');
    artisan('demo:centre', owner, centre, '--beds=', '--paper', '--quality=', '--failures');
    await come(page, owner, new RegExp(centre));
    await page.goto('/centre/beds/paper');
    await page.getByRole('button', { name: 'Practise a failure' }).click();
    await expect(page.getByRole('heading', { name: 'A plan waits for a second person' })).toBeVisible();
    await looksRight(page, 'fail-board');
    await page.getByRole('button', { name: 'Yes, it counts: The network is gone' }).click();
    await expect(done(page)).toContainText('The plan counts now');

    // Another plan: the page asks, the hospital answers.
    await page.getByRole('button', { name: 'Change the plan: The program does not answer' }).click();
    await page.getByRole('button', { name: 'How is somebody taken in who comes now?' }).click();
    await page.getByRole('button', { name: 'Send it to a second person' }).click();
    await expect(page.getByText('Write what has to be done, 3 to 200 letters.')).toBeVisible();
    await page.getByLabel('Step 5: How is somebody taken in who comes now?').fill('Write name, birth date and time on the admission paper');
    await page.getByLabel(/^Who\?/).last().fill('Admissions clerk');
    await page.getByLabel('Who decided it?').fill('Nursing lead');
    await looksRight(page, 'fail-plan');
    await page.getByRole('button', { name: 'Send it to a second person' }).click();
    await expect(done(page)).toContainText('A second person has to say yes');
    await expect(page.getByText('Somebody else has to say yes to your own plan.')).toBeVisible();

    // The paper for the wall.
    await page.getByRole('button', { name: 'Print the plan: The program does not answer' }).click();
    await expect(page.getByText('Support of the program, day and night:')).toBeVisible();
    await looksRight(page, 'fail-paper');
    await page.getByRole('button', { name: 'All plans' }).click();

    // The clock.
    await page.getByRole('button', { name: 'Practise: The program does not answer' }).click();
    await page.getByLabel(/^Where\?/).fill('Ward A and Ward B');
    await page.getByRole('checkbox', { name: 'Sister Grace Moloi' }).click();
    await page.getByRole('button', { name: 'Start the clock' }).click();
    await expect(page.getByText('Tick this first. Care goes on while you practise.')).toBeVisible();
    await page.getByRole('checkbox', { name: /^Everybody there knows/ }).click();
    await page.getByRole('button', { name: 'Start the clock' }).click();
    await expect(page.getByRole('heading', { name: 'Practice is running' })).toBeVisible();
    await page.getByRole('button', { name: 'Call the support, as a practice' }).click();
    await page.getByLabel(/^Where do we call back\?/).fill('021 555 0142');
    await page.getByLabel(/^What is gone, and since when\?/).fill('Practice: no page opens');
    await page.getByRole('button', { name: 'Call them, as a practice' }).click();
    await expect(page.getByTestId('night-call')).toContainText('Somebody is being called');

    // Somebody at the support, in another place.
    const there = await browser.newContext({ ...test.info().project.use });
    const hq = await there.newPage();
    await come(hq, support, /^HQ/);
    await hq.goto('/hq/on-call');
    const alarm = hq.getByRole('listitem').filter({ hasText: centre }).filter({ hasText: 'Practice: no page opens' });
    await expect(alarm.getByRole('link', { name: '021 555 0142' })).toBeVisible();
    await alarm.getByRole('button', { name: /^I take it/ }).click();
    await expect(done(hq)).toContainText('You have it');
    await looksRight(hq, 'fail-hq');
    await there.close();

    await expect(page.getByTestId('night-call')).toContainText(`${naledi} has it`, { timeout: 30_000 });
    await page.getByRole('button', { name: 'They have called us' }).click();
    await expect(page.getByTestId('night-call')).toContainText('You have spoken with the support');
    await page.getByRole('button', { name: 'It worked: Call the support' }).click();
    await expect(page.getByTestId('fail-step').first()).toContainText('Worked');
    await page.getByRole('button', { name: 'It did not work: Tell all wards to go to paper' }).click();
    await page.getByLabel(/^What did not work\?/).fill('Ward B heard nothing');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByTestId('fail-step').nth(1)).toContainText('Ward B heard nothing');
    await looksRight(page, 'fail-running');
    await page.getByRole('button', { name: 'End the practice' }).click();
    await page.getByLabel(/2 steps are still open/).fill('One person walks to each ward');
    await page.getByRole('button', { name: 'The practice is over' }).click();
    await expect(done(page)).toContainText('The practice is over');
    await expect(page.getByTestId('fail-point')).toHaveCount(3);
    await page.getByRole('button', { name: 'Give it to somebody: Tell all wards to go to paper' }).click();
    await page.getByLabel('Who does it?').selectOption({ label: 'Sister Grace Moloi' });
    await page.getByLabel('Until').fill('2031-01-15');
    await page.getByRole('button', { name: 'Give the task' }).click();
    await expect(done(page)).toContainText('The task is given');
    await expect(page.getByTestId('fail-point').first()).toContainText('On its way');
    await looksRight(page, 'fail-after');
});
