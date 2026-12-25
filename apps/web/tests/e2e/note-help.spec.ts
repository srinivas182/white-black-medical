import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

// The browser plays a microphone. What it says does not matter: the test service always answers with the same invented visit.
test.use({ launchOptions: { executablePath: process.env.CHROMIUM_PATH || undefined, args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] } });

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]).toString();
const enter = async (page: Page, phone: string, name: string) => {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(name) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(name) }).click();
};
const story = async (page: Page, patient: string) => {
    await menu(page, 'Patients');
    await page.getByRole('button', { name: `Open the file of ${patient}` }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'Story and notes' }).click();
    await expect(page.getByRole('heading', { name: 'The story', exact: true })).toBeVisible();
};

test('a doctor speaks, checks each line of the draft, and signs', async ({ page }) => {
    test.setTimeout(240_000);
    const phone = number();
    const centre = `Speak ${phone.slice(4)}`;
    artisan('demo:centre', phone, centre, '--helped');
    await enter(page, phone, centre);
    await story(page, 'Sipho Khumalo');
    const write = page.getByRole('button', { name: 'Write a note' });
    if (await write.isVisible()) await write.click();
    await page.getByRole('button', { name: 'General visit' }).click();
    await page.getByRole('button', { name: 'Add Since when' }).click();
    await expect(page.getByRole('textbox', { name: 'What the person tells' })).toHaveValue('Since when: ');
    await page.getByRole('textbox', { name: 'What the person tells' }).fill('Since when: Monday');
    await expect(page.getByText(/^Kept as a draft/)).toBeVisible();
    await looksRight(page, 'help-template');

    await page.getByRole('button', { name: 'Speak, and get a draft' }).click();
    await page.getByRole('button', { name: /^Listen during the visit/ }).click();
    await page.waitForURL(/listen=1/);
    // The page was loaded again for the microphone. The words are still there.
    await expect(page.getByRole('textbox', { name: 'What the person tells' })).toHaveValue('Since when: Monday');
    await page.getByRole('button', { name: 'Start', exact: true }).click();
    await expect(page.getByText('Ask the patient first, and tap who said yes.')).toBeVisible();
    await page.getByRole('button', { name: 'The patient said yes' }).click();
    await looksRight(page, 'help-yes');
    await page.getByRole('button', { name: 'Start', exact: true }).click();
    await expect(page.getByText('It listens.', { exact: false })).toBeVisible();
    await expect(page.getByRole('timer')).toHaveText(/0:0[2-9]/, { timeout: 10_000 });
    await looksRight(page, 'help-listens');
    await page.getByRole('button', { name: 'Stop, and write the draft' }).click();
    await expect(page.getByRole('heading', { name: 'Check the draft' })).toBeVisible({ timeout: 20_000 });
    await expect(page.getByText('I get a rash from Testacillin.')).toBeVisible();
    // The medicine was taken back a moment later, and the page says so.
    await expect(page.getByText('Actually no, leave that. Drink a lot and rest.')).toBeVisible();
    await expect(page.getByRole('checkbox', { name: 'Has a fever.' })).not.toBeChecked();
    await expect(page.getByRole('checkbox', { name: 'Common cold.' })).toBeChecked();
    await page.getByRole('button', { name: 'Where does this come from: Common cold.' }).click();
    await expect(page.getByText('I think this is a common cold.')).toBeVisible();
    await looksRight(page, 'help-check');
    await page.getByRole('button', { name: /^Put \d+ lines into my note/ }).click();
    await expect(page.getByRole('textbox', { name: 'What the person tells' })).toHaveValue(/^Since when: Monday\nThe cough is worse at night/);
    await expect(page.getByRole('textbox', { name: 'What we do' })).not.toHaveValue(/Demozol/);
    await page.getByRole('textbox', { name: 'What we do' }).fill('Drink a lot and rest. No Testacillin: allergy.');
    await page.getByRole('button', { name: 'Sign the note' }).click();
    await expect(done(page)).toContainText('Signed');
    await expect(page.getByText('A computer wrote the first draft. Dr Naledi Mokoena checked and signed it.')).toBeVisible();

    await page.goto('/centre/note-help');
    await expect(page.getByRole('heading', { name: /of 10 notes needed only light changes/ })).toBeVisible();
    await looksRight(page, 'help-numbers');
    // Nothing that was said stays behind.
    expect(artisan('tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); echo app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => 'left '.DB::table('note_helps')->whereNotNull('draft')->count());`)).toContain('left 0');
});

test('a clinical associate asks the doctor, who sends the note back and then signs it too', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [phone, associate] = [number(), number()];
    const centre = `Second ${phone.slice(4)}`;
    artisan('demo:centre', phone, centre, '--helped');
    await enter(page, phone, centre);
    await expect(page.getByRole('heading', { name: 'One note waits for your signature' })).toBeVisible();
    await looksRight(page, 'second-home');
    await menu(page, 'Team');
    await page.getByRole('button', { name: 'Invite someone' }).first().click();
    await page.getByLabel('Name', { exact: true }).fill('Thabo Dube');
    await page.getByLabel('Phone number').fill(associate);
    await page.getByRole('button', { name: 'Clinical associate', exact: true }).click();
    await page.getByRole('button', { name: 'Invite', exact: true }).click();
    await expect(done(page)).toBeVisible();

    const other = await someone(browser);
    await enter(other, associate, centre);
    await story(other, 'Johan Botha');
    const write = other.getByRole('button', { name: 'Write a note' });
    if (await write.isVisible()) await write.click();
    await other.getByRole('textbox', { name: 'Why the person came' }).fill('Knee hurts since a fall');
    // Only one doctor works here now, so nobody has to choose.
    await expect(other.getByLabel('Which doctor works with you today?').locator('option:checked')).toHaveText('Dr Naledi Mokoena');
    await other.getByLabel(/^Your question/).fill('Does he need a picture of the knee?');
    await looksRight(other, 'second-ask');
    await other.getByRole('button', { name: 'Sign the note' }).click();
    await expect(done(other)).toContainText('Signed');
    await expect(other.getByText('Waits for a doctor').first()).toBeVisible();

    await menu(page, 'My day');
    await page.getByRole('button', { name: /^Johan Botha/ }).click();
    await expect(page.getByText('Does he need a picture of the knee?')).toBeVisible();
    await page.getByRole('button', { name: 'Send it back' }).click();
    await expect(page.getByText('Say what has to change.')).toBeVisible();
    await page.getByLabel(/^Your words/).fill('Yes. Write down how the fall happened.');
    await looksRight(page, 'second-answer');
    await page.getByRole('button', { name: 'Send it back' }).click();
    await expect(done(page)).toContainText('Sent back');
    await looksRight(page, 'second-back');

    await menu(other, 'My day');
    await expect(other.getByRole('heading', { name: 'A doctor asks for a change' })).toBeVisible();
    await other.getByRole('button', { name: /^Johan Botha/ }).click();
    await other.getByRole('button', { name: /^Correct the note/ }).first().click();
    await other.getByRole('textbox', { name: 'What the person tells' }).fill('Slipped on wet stairs yesterday');
    await other.getByLabel('What was wrong?').fill('The doctor asked how it happened');
    await other.getByRole('button', { name: 'Sign the new version' }).click();
    await expect(done(other)).toContainText('Corrected and signed');

    await menu(page, 'My day');
    await page.getByRole('button', { name: /^Johan Botha/ }).click();
    await page.getByRole('button', { name: 'Sign it too' }).click();
    await expect(done(page)).toContainText('Signed by you too');
    await expect(page.getByText('Signed by Dr Naledi Mokoena too').first()).toBeVisible();
});
