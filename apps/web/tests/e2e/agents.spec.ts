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
/** Posts and numbers open at once. Only money asks for a second check. */
const enterAgent = async (who: Page, phone: string) => { await signIn(who, phone); await who.getByRole('button', { name: /^Agents/ }).click(); await expect(who).toHaveURL(/\/agent$/); };

test('somebody becomes an agent, and a practice comes through the link', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [first, second] = [number(), number()];
    artisan('demo:agent', first, first.slice(5));
    await enterAgent(page, first);
    await expect(page.getByText('Jacaranda Practice').filter({ visible: true })).toBeVisible();
    await looksRight(page, 'agent-home');
    await page.goto('/agent/money');
    await setUpSecondStep(page);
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
    await expect(friend).toHaveURL(/\/agent$/);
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

test('an agent sends a post, and HQ changes one', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [agent, sales, boss] = [number(), number(), number()];
    artisan('demo:agent', agent, agent.slice(5));
    artisan('hq:add', sales, 'Naledi Mokoena', 'hq-sales');
    artisan('hq:add', boss, 'Zola Khumalo', 'hq-super-admin');
    await enterAgent(page, agent);
    await page.goto('/agent/library');
    const readers = page.getByLabel('Who should read it?').filter({ visible: true });
    await ((await readers.evaluate((e) => e.tagName)) === 'SELECT' ? readers.selectOption({ label: 'Front desk' }) : readers.getByRole('button', { name: 'Front desk' }).click());
    await expect(page.getByTestId('post')).toHaveCount(20);
    await looksRight(page, 'posts');
    await page.getByRole('button', { name: 'Tips', exact: true }).click();
    await expect(page.getByTestId('post')).toHaveCount(6);
    await page.getByRole('button', { name: 'All', exact: true }).click();
    const first = page.getByTestId('post').nth(1);
    await expect.poll(() => first.getByRole('img').evaluate((c) => (c as HTMLCanvasElement).width)).toBeGreaterThan(400);
    await first.getByRole('button', { name: /^Share: / }).click();
    const box = page.getByRole('dialog', { name: /^Send: / });
    const picture = box.getByRole('img', { name: /^Picture with the words/ });
    await expect(box.getByRole('link', { name: 'WhatsApp' })).toHaveAttribute('href', /^https:\/\/wa\.me\/\?text=.*w%3Dwhatsapp%26p%3Dreception-02%26to%3Dcentres/);
    await expect(box.getByRole('link', { name: 'LinkedIn' })).toHaveAttribute('href', /linkedin/);
    await looksRight(page, 'post-open');
    await box.getByRole('button', { name: 'Status or story' }).click();
    await expect.poll(() => picture.evaluate((c) => (c as HTMLCanvasElement).height)).toBe(1920);
    const saved = page.waitForEvent('download');
    await box.getByRole('button', { name: 'Save the picture' }).click();
    expect((await saved).suggestedFilename()).toBe('reception-02-status.png');
    await box.getByRole('button', { name: 'Close' }).click();

    const hq = await someone(browser);
    await enter(hq, sales, /^HQ/);
    await hq.goto('/hq/share-library?for=imaging');
    await hq.getByRole('button', { name: 'Write a post' }).click();
    await hq.getByRole('button', { name: 'Ask for a second look' }).click();
    await expect(hq.getByText(/^Type a headline/)).toBeVisible();
    const title = `Made for a test ${agent.slice(5)}`;
    await hq.getByRole('textbox', { name: 'Headline' }).fill(title);
    await hq.getByRole('textbox', { name: 'Text', exact: true }).fill('Only to see how it works.');
    await hq.getByRole('textbox', { name: 'Question at the end' }).fill('Does it work?');
    await hq.getByRole('textbox', { name: 'Hashtag' }).fill('#OnlyATest');
    await hq.getByRole('button', { name: 'Show all photos' }).click();
    await hq.getByRole('button', { name: 'A nurse in blue scrubs smiles' }).click();
    await expect(hq.getByRole('button', { name: 'A nurse in blue scrubs smiles' })).toHaveAttribute('aria-pressed', 'true');
    await looksRight(hq, 'posts-hq-new');
    await hq.getByRole('button', { name: 'Ask for a second look' }).click();
    await expect(done(hq)).toContainText('It waits for a second person');
    await looksRight(hq, 'posts-hq');

    const other = await someone(browser);
    await enter(other, boss, /^HQ/);
    await other.goto('/hq/share-library?for=imaging');
    await other.getByTestId('waiting').filter({ has: other.getByRole('img', { name: title }) }).getByRole('button', { name: 'I agree' }).click();
    await expect(done(other)).toContainText('It counts now');
    await page.goto('/agent/library?for=imaging');
    await expect(page.getByRole('button', { name: `Share: ${title}` })).toBeVisible();
    // So the next run finds the library as it was.
    await other.getByRole('button', { name: `Take off: ${title}` }).click();
    await expect(done(other)).toContainText('It waits for a second person');
    await hq.goto('/hq/share-library?for=imaging');
    await hq.getByTestId('waiting').filter({ has: hq.getByRole('img', { name: title }) }).getByRole('button', { name: 'I agree' }).click();
    await expect(done(hq)).toContainText('It counts now');
});

test('a nurse shares from work with one yes, and goes back to work', async ({ page }) => {
    test.setTimeout(240_000);
    const nurse = number();
    const centre = `Share Hospital ${nurse.slice(5)}`;
    artisan('demo:centre', number(), centre, '--beds=', `--round=${number()}`, `--nurse=${nurse}`);
    await enter(page, nurse, new RegExp(centre));
    await expect(page).toHaveURL(/\/centre/);
    await looksRight(page, 'share-from-work');
    const share = page.getByRole('link', { name: /^Share( and earn)?$/ });
    const more = page.getByRole('button', { name: 'More', exact: true });
    await expect(share.or(more).filter({ visible: true }).first()).toBeVisible();
    if (!(await share.filter({ visible: true }).count())) await more.click();
    await share.filter({ visible: true }).first().click();
    // The own kind of work is chosen, and the name is known.
    await expect(page.getByRole('list', { name: 'Posts: Nurses' })).toBeVisible();
    await expect(page.getByText(/^Practices read your name:/)).toBeVisible();
    await looksRight(page, 'share-first');
    await page.getByRole('button', { name: 'I say yes to the rules. Give me my link' }).click();
    await expect(done(page)).toContainText('Your link is ready');
    await page.getByRole('button', { name: /^Share: / }).first().click();
    await expect(page.getByRole('dialog').getByRole('link', { name: 'Facebook' })).toHaveAttribute('href', /sharer.*p%3Dnurses-01/);
    await page.getByRole('dialog').getByRole('button', { name: 'Close' }).click();
    await page.getByRole('button', { name: `Back to ${centre}` }).click();
    await expect(page).toHaveURL(/\/centre/);
});
