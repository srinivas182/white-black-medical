import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...of: string[]) => execFileSync('php', ['artisan', ...of], { timeout: 120_000 });
const enter = async (who: Page, phone: string, place: RegExp) => {
    await signIn(who, phone);
    await who.getByRole('button', { name: place }).click();
    await setUpSecondStep(who);
    await who.getByRole('button', { name: place }).click();
};

test('somebody becomes an agent, and a practice comes through the link', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [first, second] = [number(), number()];
    artisan('demo:agent', first, first.slice(5));
    await enter(page, first, /^Agents/);
    await expect(page.getByText('Jacaranda Practice').filter({ visible: true })).toBeVisible();
    await looksRight(page, 'agent-home');
    await page.goto('/agent/money');
    await expect(page.getByText('Made-up Bank, account ending in 1234')).toBeVisible();
    await looksRight(page, 'agent-money');
    await page.goto('/agent/team');
    await looksRight(page, 'agent-team');
    const invite = await page.getByText(/\/agents\?by=/).innerText();

    const friend = await someone(browser);
    await friend.goto(invite);
    await expect(friend.getByRole('heading', { level: 1 })).toBeVisible();
    await looksRight(friend, 'agent-site');
    await friend.getByRole('link', { name: 'Become an agent' }).filter({ visible: true }).first().click();
    await signIn(friend, second);
    await expect(friend.getByText('Thabiso invited you')).toBeVisible();
    await friend.getByLabel('Your name').fill('Zanele Mthembu');
    await friend.getByLabel('Town or suburb').fill('Tembisa');
    await friend.getByRole('button', { name: 'Get my link' }).click();
    await expect(friend.getByText('Read the rules and say yes to them.')).toBeVisible();
    await looksRight(friend, 'agent-begin');
    await friend.getByLabel('I have read the rules and say yes').check();
    await friend.getByRole('button', { name: 'Get my link' }).click();
    await setUpSecondStep(friend);
    await friend.goto('/agent');
    await expect(friend.getByText('Send your link to one practice that you know')).toBeVisible();
    const link = await friend.getByText(/\/a\/[A-Z0-9]+\?w=link/).innerText();

    const doctor = await someone(browser);
    await doctor.goto(link);
    await expect(doctor).toHaveURL(/\/$/);
    await doctor.goto('/join');
    await expect(doctor.getByText('Zanele Mthembu told you about us')).toBeVisible();
    await looksRight(doctor, 'agent-join');
    await friend.reload();
    await expect(friend.getByText('Copied link')).toBeVisible();
});

test('HQ writes a plan, a second person agrees, and the papers are paid', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [agent, sales, books, boss] = [number(), number(), number(), number()];
    artisan('demo:agent', agent, agent.slice(5));
    artisan('hq:add', sales, 'Naledi Mokoena', 'hq-sales');
    artisan('hq:add', books, 'Pieter Botha', 'hq-finance');
    artisan('hq:add', boss, 'Zola Khumalo', 'hq-finance');
    await enter(page, sales, /^HQ/);
    await page.goto('/hq/agents');
    await page.getByRole('button', { name: 'Write a plan' }).click();
    await page.getByLabel('Level 1', { exact: true }).fill('60');
    await page.getByLabel('Level 2', { exact: true }).fill('41');
    await expect(page.getByText('All levels together cannot be more than 100%.')).toBeVisible();
    await page.getByLabel('Level 1', { exact: true }).fill('12,5');
    await page.getByLabel('Level 2', { exact: true }).fill('5');
    await page.getByLabel('For how many months of a centre?').fill('12');
    await page.getByLabel('What was discussed, and with whom?').fill('Made up for this test. Nobody has agreed to these numbers.');
    await looksRight(page, 'agents-plan');
    await page.getByRole('button', { name: 'Write the plan' }).click();
    await expect(done(page)).toContainText('The plan is written');
    await page.getByLabel('Find by phone number, code or town').fill(agent);
    await page.getByRole('button', { name: 'Find', exact: true }).click();
    await expect(page).toHaveURL(/find=/);
    await expect(page.getByRole('button', { name: 'Open Thabiso Maseko' }).filter({ visible: true })).toHaveCount(1);
    await page.getByRole('button', { name: 'Open Thabiso Maseko' }).filter({ visible: true }).click();
    await expect(page.getByText('through this agent')).toBeVisible();
    await looksRight(page, 'agent-hq');
    const own = new URL(page.url()).pathname;

    const money = await someone(browser);
    await enter(money, books, /^HQ/);
    await money.goto(own);
    await money.getByRole('button', { name: 'Write the paper' }).click();
    await expect(done(money)).toContainText('The paper is written');

    const other = await someone(browser);
    await enter(other, boss, /^HQ/);
    await other.goto('/hq/agents');
    await other.getByTestId('unpaid').filter({ hasText: `T Maseko ${agent.slice(5)}` }).getByRole('checkbox').check();
    await looksRight(other, 'agents-hq');
    await other.getByRole('button', { name: /is paid$/ }).click();
    await expect(done(other)).toContainText('One paper is written down as paid');
});
