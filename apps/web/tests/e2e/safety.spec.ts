import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const enter = async (page: Page, phone: string, name: string) => {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(name) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(name) }).click();
};
const inDays = (n: number) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);

test('a team reports a breach, follows the steps, asks about a look and keeps its licences', async ({ page }) => {
    test.setTimeout(300_000);
    const owner = number();
    const centre = `Safe ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre]);
    await enter(page, owner, centre);
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Sipho Khumalo' }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'Something went wrong' }).click();
    await expect(page.getByText('About Sipho Khumalo')).toBeVisible();
    await page.getByRole('button', { name: 'Send the report' }).click();
    await expect(page.getByText('Choose what it was about.')).toBeVisible();
    await page.getByRole('button', { name: /^Privacy/ }).click();
    await page.getByRole('button', { name: 'It happened, nobody was harmed' }).click();
    await page.getByLabel('In your own words').fill('A paper with his name was given to another patient.');
    await looksRight(page, 'safety-report');
    await page.getByRole('button', { name: 'Send the report' }).click();
    await expect(done(page)).toContainText('Thank you for telling us');
    await expect(page.getByText('Information Regulator. Every breach', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: /^Done: Stop it/ }).click();
    await page.getByLabel('What did you do?').fill('We got the paper back');
    await page.getByRole('button', { name: 'Done', exact: true }).click();
    await expect(done(page)).toContainText('Done');
    await page.getByRole('button', { name: 'Write the letter to the people' }).click();
    await page.getByLabel('What happened', { exact: true }).fill('A paper with your name was given to another patient.');
    await page.getByLabel('What you do about it').fill('We got it back, and we check the name twice now.');
    await page.getByLabel('Phone for questions').fill('011 555 0100');
    await expect(page.getByText('Dear patient,', { exact: false })).toContainText('we check the name twice now');
    await looksRight(page, 'safety-incident');

    await menu(page, 'Safety');
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await page.getByLabel('Which paper?').selectOption({ label: 'HPCSA registration' });
    await page.getByLabel('Number', { exact: true }).fill('MP 0123456');
    await page.getByLabel('Last day it is good').fill(inDays(20));
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(done(page)).toContainText('Saved');
    await expect(page.getByText(/(19|20) days left/).filter({ visible: true })).toBeVisible();
    // The night reads the log. Naledi opened a file; a visit today is a good reason, so we make a look by hand.
    execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::where('name', '${centre}')->sole(); app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => App\\Safety\\LookFlag::create(['staff_member_id' => App\\Centres\\StaffMember::get()->first(fn ($m) => ! $m->isOwner())->id, 'patient_id' => App\\Patients\\Patient::where('file_number', 1)->sole()->id, 'day' => now()->toDateString(), 'looks' => 2, 'reasons' => ['colleague', 'no_reason']]));`]);
    await page.reload();
    await expect(page.getByRole('heading', { name: 'Ask about these looks' })).toBeVisible();
    await looksRight(page, 'safety-lead');
    await page.getByRole('button', { name: /^There was a reason/ }).click();
    await page.getByLabel('What was the reason?').fill('He called about his next visit');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('There was a reason');
});

test('a vendor calls back a batch, the centre answers, and HQ sees backups and notices', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, seller, hqPhone] = [number(), number(), number()];
    const [centre, shop] = [`Recall ${owner.slice(4)}`, `Ubuntu ${seller.slice(3)}`];
    execFileSync('php', ['artisan', 'demo:shop', seller, shop]);
    execFileSync('php', ['artisan', 'demo:centre', owner, centre]);
    execFileSync('php', ['artisan', 'hq:add', hqPhone, 'Lindiwe Maseko', 'hq-compliance-and-privacy']);
    // An order that has arrived. The steps of buying have their own test.
    execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::where('name', '${centre}')->sole(); $v = App\\Shop\\Vendor::where('name', '${shop}')->sole(); $p = $v->products()->where('name', 'ilike', 'syringe%')->sole(); $to = ['address' => 'x', 'person' => 'x', 'phone' => 'x', 'note' => ''];
        $r = app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => App\\Buying\\BuyRequest::create(['asked_by' => App\\Centres\\StaffMember::first()->id, 'why' => '', 'delivery' => $to, 'lines' => []])->id);
        $o = App\\Buying\\Order::create(['for_centre_id' => $c->id, 'vendor_id' => $v->id, 'request_id' => $r, 'centre_name' => $c->name, 'delivery' => $to, 'total_cents' => 37500, 'pay_way' => 'later', 'return_days' => 14, 'pay_days' => 30, 'store_days' => 2, 'answer_by' => now(), 'stage' => 'received', 'sent_at' => now(), 'received_at' => now()]);
        App\\Buying\\OrderLine::create(['order_id' => $o->id, 'product_id' => $p->id, 'name' => $p->name, 'unit' => 'box of 100', 'price_cents' => 18750, 'amount' => 2, 'sterile' => true, 'warranty' => 0, 'batch' => 'LOT-7']);`]);

    await enter(page, seller, shop);
    await menu(page, 'Products');
    await page.getByRole('button', { name: 'Call back', exact: true }).click();
    await page.getByRole('button', { name: 'Call back a product' }).click();
    await page.getByLabel('Product', { exact: true }).selectOption({ label: 'Syringe 5 ml with needle' });
    await page.getByLabel(/^Batch/).fill('lot 7');
    await page.getByLabel('What is wrong with it?').fill('The needle can break off when it is used.');
    await looksRight(page, 'safety-recall');
    await page.getByRole('button', { name: 'Tell all buyers now' }).click();
    await expect(done(page)).toContainText('1 centre is told');

    const desk = await someone(browser);
    await enter(desk, owner, centre);
    await desk.getByRole('button', { name: 'Open Safety' }).click();
    await desk.getByRole('button', { name: /^Do not use: Syringe/ }).click();
    await expect(desk.getByRole('heading', { name: 'Do this now' })).toBeVisible();
    await expect(desk.getByRole('heading', { name: 'Patients who got this batch' })).toBeVisible();
    await looksRight(desk, 'safety-notice');
    await desk.getByRole('button', { name: 'We have looked everywhere' }).click();
    await expect(desk.getByRole('alert').filter({ hasText: 'how many' })).toBeVisible();
    await desk.getByLabel(/^How many did you put aside/).fill('1');
    await desk.getByRole('button', { name: 'We have looked everywhere' }).click();
    await expect(done(desk)).toContainText('Thank you');
    await page.reload();
    await expect(page.getByText('1 of 1').filter({ visible: true })).toBeVisible();

    const hq = await someone(browser);
    await enter(hq, hqPhone, '^HQ');
    await menu(hq, 'Safety');
    await expect(hq.getByRole('heading', { name: 'Last test' })).toBeVisible();
    await looksRight(hq, 'safety-hq');
    await hq.getByRole('button', { name: 'Tell centres' }).click();
    await hq.getByLabel('Title').fill(`Test for ${centre}`);
    await hq.getByLabel('What happened, and when').fill('A list with names of centres went to a wrong address on Monday.');
    await hq.getByRole('checkbox', { name: /^All / }).uncheck();
    await hq.getByLabel('Find centres').fill(centre);
    await expect(hq.getByRole('checkbox', { name: centre })).toBeVisible();
    await hq.getByRole('checkbox', { name: centre }).check();
    await looksRight(hq, 'safety-hq-tell');
    await hq.getByRole('button', { name: 'Tell 1 centre now' }).click();
    await expect(done(hq)).toContainText('1 centre is told');
});
