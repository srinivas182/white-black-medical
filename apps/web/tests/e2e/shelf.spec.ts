import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const enter = async (page: Page, name: string) => {
    const phone = number();
    const centre = `${name} ${phone.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', phone, centre, '--scripts', '--shelf']);
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Shelf');
};
/** A day in this year or later, whatever today is. */
const ahead = (days: number) => new Date(Date.now() + days * 86_400_000).toISOString().slice(0, 10);

test('a batch is pulled back, and four patients are told', async ({ page }) => {
    test.setTimeout(180_000);
    await enter(page, 'Shelf');
    await expect(page.getByRole('heading', { name: '1 thing waits for you' })).toBeVisible();
    await looksRight(page, 'shelf-board');
    await page.getByRole('button', { name: 'Pull back a batch' }).click();
    await page.getByRole('button', { name: 'Pull it back now' }).click();
    await expect(page.getByText('Choose what it is about.')).toBeVisible();
    await page.getByLabel('What is it?').selectOption({ label: 'Wound bandage 10 cm' });
    await page.getByLabel('Batch number').fill('B200');
    await page.getByLabel('Why?').fill('Letter of the maker: not sterile');
    await page.getByRole('button', { name: 'Pull it back now' }).click();
    await expect(done(page)).toContainText('Nobody can give it any more');
    await expect(page.getByText('18 pieces still in the building')).toBeVisible();
    await page.getByRole('button', { name: 'Tell 4 patients now' }).click();
    await expect(done(page)).toContainText('4 messages are on the way');
    await page.getByRole('button', { name: 'I spoke with Sipho Khumalo' }).click();
    await page.getByLabel('What did you agree?').fill('Feels well, brings it back today');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Feels well, brings it back today', { exact: false })).toBeVisible();
    await looksRight(page, 'shelf-pull');
    await page.getByRole('button', { name: 'Take them off the shelf' }).click();
    await page.getByRole('button', { name: 'Throw away batch B200 from Treatment room' }).click();
    await expect(page.getByRole('button', { name: 'The batch was pulled back' })).toHaveAttribute('aria-pressed', 'true');
    await page.getByRole('button', { name: 'Take it off the shelf' }).click();
    await expect(done(page)).toContainText('Written down');
    await looksRight(page, 'shelf-item');
});

test('goods in, prepare, look again, hand out, and the label', async ({ page }) => {
    test.setTimeout(180_000);
    await enter(page, 'Give');
    await page.getByRole('button', { name: 'Goods in' }).click();
    await page.getByLabel('Scan the box').fill(`(01)06001234567899(17)${ahead(500).slice(2).replaceAll('-', '')}(10)EX200`);
    await page.getByRole('button', { name: 'Read it' }).click();
    await expect(page.getByLabel('Batch')).toHaveValue('EX200');
    await expect(page.getByLabel('End date')).toHaveValue(ahead(500));
    await expect(page.getByLabel('Where does it lie?')).toHaveValue('Medicine cupboard');
    await page.getByLabel('How many').fill('56');
    await page.getByRole('button', { name: 'Put it on the shelf' }).click();
    await expect(page.getByText('Write from whom it came', { exact: false })).toBeVisible();
    await page.getByLabel('From whom?').fill('Demo Wholesaler');
    await looksRight(page, 'shelf-in');
    await page.getByRole('button', { name: 'Put it on the shelf' }).click();
    await expect(done(page)).toContainText('On the shelf');

    await menu(page, 'Shelf');
    await page.getByRole('button', { name: 'Give out medicine' }).click();
    await looksRight(page, 'shelf-dispensary');
    await page.getByRole('button', { name: 'Prepare number 14 for Sipho Khumalo' }).filter({ visible: true }).click();
    await expect(page.getByText('Penicillin: rash').first()).toBeVisible();
    await page.getByRole('button', { name: 'Prepare it' }).click();
    await expect(done(page)).toContainText('Prepared');
    const card = page.getByRole('listitem').filter({ hasText: 'Exampril 10 mg' }).first();
    // What ends first goes first.
    await expect(card.getByText('Batch EX101')).toBeVisible();
    await card.getByRole('button', { name: 'Hand it out' }).click();
    await expect(page.getByText('Look again at each point, and tick it.')).toBeVisible();
    await looksRight(page, 'shelf-give');
    await card.getByRole('checkbox').check();
    await card.getByRole('button', { name: 'Hand it out' }).click();
    await expect(done(page)).toContainText('Handed out');
    await page.getByRole('button', { name: 'Label for Exampril 10 mg' }).click();
    await expect(page.getByRole('region', { name: 'Label' })).toContainText('1 in the morning');
    await looksRight(page, 'shelf-label');
});

test('count a place, and the book for controlled medicines', async ({ page }) => {
    test.setTimeout(180_000);
    await enter(page, 'Count');
    await page.getByRole('button', { name: 'Count', exact: true }).click();
    await page.getByLabel('Which place?').selectOption('Locked cupboard');
    await expect(page).toHaveURL(/place=Locked/);
    await page.getByLabel(/^Mordemol 10 mg/).fill('19');
    await page.getByLabel(/^Invental 5 mg/).fill('90');
    await page.getByRole('button', { name: 'I have counted' }).click();
    await expect(page.getByText('In the book there are 20.', { exact: false })).toBeVisible();
    await looksRight(page, 'shelf-count');
    await page.getByLabel('Why is it different?').fill('One broke in the hand');
    await page.getByRole('button', { name: 'I have counted' }).click();
    await expect(done(page)).toContainText('2 counted');
    await page.getByRole('button', { name: 'Controlled medicines' }).click();
    await page.getByLabel('Medicine').selectOption({ label: 'Mordemol 10 mg' });
    await expect(page.getByRole('heading', { name: '19 injections must be here' })).toBeVisible();
    await expect(page.getByText('no second name yet', { exact: false }).first()).toBeVisible();
    await looksRight(page, 'shelf-book');
});
