import { execFileSync } from 'node:child_process';
import { createHmac } from 'node:crypto';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
/** Two weeks ahead: on that day the demo has no visits, at any hour of the day. */
const ahead = (n: number) => { const d = new Date(Date.now() + 2 * 3_600_000 + n * 86_400_000); return d.toISOString().slice(0, 10); };

async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

const tinker = (centre: string, code: string) => execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); app(App\\Tenancy\\CentreContext::class)->run($c->id, function () use ($c) { ${code} });`]).toString().trim();

test('somebody is away: the answer, who takes over, training and papers', async ({ page }) => {
    test.setTimeout(180_000);
    const owner = number();
    const centre = `Work ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--work=']);
    // One visit in ten days, so there is something to give away.
    tinker(centre, `$p = App\\Patients\\Patient::query()->orderBy('file_number')->first(); $d = App\\Centres\\StaffMember::query()->get()->first(fn ($m) => $m->name === 'Dr Pieter van Wyk'); $at = Illuminate\\Support\\Carbon::parse('${ahead(46)} 09:00', 'Africa/Johannesburg')->utc(); App\\Diary\\Visit::create(['patient_id' => $p->id, 'staff_member_id' => $d->id, 'service_id' => App\\Prices\\Service::query()->where('kind', '<>', 'video')->first()->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(15), 'key' => (string) str()->uuid()]);`);
    await enter(page, owner, centre);
    await menu(page, 'People');
    await expect(page.getByRole('heading', { name: 'People', exact: true, level: 1 }).or(page.getByText('Away today')).first()).toBeVisible();
    await looksRight(page, 'work-leave');
    await press(page, 'No for Busisiwe Nkosi');
    await press(page, 'Say no');
    await expect(page.getByRole('alert').filter({ hasText: 'Write why not' })).toBeVisible();
    await press(page, 'Back');
    await press(page, 'Yes for Busisiwe Nkosi');
    await press(page, 'Say yes');
    await expect(done(page)).toContainText('Written down');

    await page.goto('/centre/work');
    await page.getByRole('button', { name: 'Who takes over from Dr Pieter van Wyk?' }).last().click();
    await expect(page.getByRole('heading', { name: /nobody yet/ })).toBeVisible();
    await looksRight(page, 'work-cover');
    await page.getByRole('button', { name: /^Dr Naledi Mokoena/ }).click();
    await press(page, 'Give 1 to Dr Naledi Mokoena');
    await expect(done(page)).toContainText('1 line is given');
    await expect(page.getByRole('heading', { name: 'Everything has somebody' })).toBeVisible();

    await press(page, 'People');
    await expect(page.getByRole('button', { name: 'Training', exact: true })).toBeVisible();
    await page.getByRole('group', { name: 'What to look at' }).getByRole('button', { name: 'People' }).click();
    await looksRight(page, 'work-people');
    await page.getByRole('button', { name: 'Days of work of Kabelo Molefe' }).filter({ visible: true }).click();
    await page.getByLabel(/^Last day of work/).fill(ahead(20));
    await looksRight(page, 'work-dates');
    await press(page, 'Save');
    await expect(done(page)).toContainText('access stops by itself');
    await press(page, 'Training');
    await looksRight(page, 'work-training');
    await press(page, 'Somebody did Life support');
    await press(page, 'Write it down');
    await expect(page.getByRole('alert').filter({ hasText: 'Write who gave it' })).toBeVisible();
    await page.getByLabel(/^Proof/).fill('Red Cross, 5512');
    await press(page, 'Write it down');
    await expect(done(page)).toContainText('Written down for 2 people');
    await press(page, 'Papers');
    await press(page, 'Add');
    await page.getByLabel('Whose is it?').selectOption({ label: 'Thandi Radebe' });
    await page.getByLabel('Which paper?').selectOption('bls');
    await page.getByLabel('Number', { exact: true }).fill('A 12');
    await page.getByLabel('Last day it is good').fill(ahead(300));
    await press(page, 'Save the paper');
    await expect(done(page)).toContainText('Saved');
    await press(page, 'Papers');
    await looksRight(page, 'work-papers');
});

test('an agent checks who calls, moves a visit, and hands over what is about health', async ({ page, request }) => {
    test.setTimeout(180_000);
    const [owner, agent] = [number(), number()];
    const centre = `Calls ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--work=${agent}`]);
    const ids = tinker(centre, `$p = App\\Patients\\Patient::query()->orderBy('file_number')->first(); $d = App\\Centres\\StaffMember::query()->get()->first(fn ($m) => $m->name === 'Dr Naledi Mokoena'); App\\Diary\\Visit::query()->where('patient_id', $p->id)->where('state', 'booked')->delete(); $at = Illuminate\\Support\\Carbon::parse('${ahead(12)} 09:00', 'Africa/Johannesburg')->utc(); App\\Diary\\Visit::create(['patient_id' => $p->id, 'staff_member_id' => $d->id, 'service_id' => App\\Prices\\Service::query()->where('name', 'Blood sugar test')->sole()->id, 'starts_at' => $at, 'ends_at' => $at->copy()->addMinutes(10), 'key' => (string) str()->uuid()]); $h = App\\Connections\\CentreConnection::create(['kind' => 'phone', 'service' => 'call_hook', 'keys' => ['secret' => 'a-secret-of-this-test-only'], 'active' => true, 'test_ok' => true, 'tested_at' => now()]); echo $c->id.' '.$h->id;`).split(/\s+/);
    // A missed call comes in from the phone service.
    const body = JSON.stringify({ id: 'x1', kind: 'missed', from: '+27725550999' });
    const sent = await request.post(`/api/hooks/calls/${ids.at(-2)}/${ids.at(-1)}`, { data: body, headers: { 'Content-Type': 'application/json', 'X-Signature': `sha256=${createHmac('sha256', 'a-secret-of-this-test-only').update(body).digest('hex')}` } });
    expect(sent.status()).toBe(200);
    await enter(page, agent, centre);
    await menu(page, 'Calls');
    await expect(page.getByRole('heading', { name: /people wait for your call/ })).toBeVisible();
    await looksRight(page, 'calls-board');
    await expect(page.getByRole('navigation').getByRole('button', { name: 'Patients' })).toHaveCount(0);

    await press(page, 'A call comes in');
    await page.getByLabel('First and last name').fill('Sipho Khumalo');
    await page.getByLabel('Number to call back').fill('072 555 0100');
    await press(page, 'Move or cancel a visit');
    await page.getByLabel(/^A few words/).fill('His diabetes is worse');
    await press(page, 'Go on with the call');
    await expect(page.getByRole('alert').filter({ hasText: 'Leave out' })).toBeVisible();
    await looksRight(page, 'call-new');
    await page.getByLabel(/^A few words/).fill('');
    await press(page, 'Go on with the call');
    await expect(page.getByRole('heading', { name: '1. Who is it?' })).toBeVisible();
    await page.getByLabel('Birth date').fill('1975-03-29');
    await press(page, 'File number');
    await page.getByLabel('File number').last().fill('1');
    await press(page, 'Does it fit?');
    await expect(done(page).or(page.getByRole('alert')).filter({ hasText: 'This does not fit' })).toBeVisible();
    await looksRight(page, 'call-check');
    await page.getByLabel('Birth date').fill('1975-03-30');
    await page.getByLabel('File number').last().fill('1');
    await press(page, 'Does it fit?');
    await expect(done(page)).toContainText('It fits');
    await expect(page.getByRole('heading', { name: 'Visits of Sipho Khumalo' })).toBeVisible();
    await expect(page.getByText('Blood sugar')).toHaveCount(0);
    await looksRight(page, 'call-proven');
    await page.getByRole('button', { name: /^Move the visit of/ }).click();
    await expect(page.getByText('The same as booked')).toBeVisible();
    await expect(page.getByText('Blood sugar')).toHaveCount(0);
    await press(page, 'Later days');
    await page.getByRole('group', { name: 'Free times' }).getByRole('button', { name: '10:00' }).click();
    await looksRight(page, 'call-move');
    await press(page, 'Move the visit');
    await expect(done(page)).toContainText('Moved');
    await press(page, 'Finish the call');
    await expect(page.getByRole('button', { name: 'Visit moved' })).toHaveAttribute('aria-pressed', 'true');
    await page.getByRole('button', { name: 'Finish the call' }).last().click();
    await expect(done(page)).toContainText('Finished');

    // The nurse calls back. The agent never asks why.
    await press(page, 'A call comes in');
    await page.getByLabel('First and last name').fill('Ayesha Patel');
    await page.getByLabel('Number to call back').fill('072 555 0103');
    await press(page, 'A question');
    await press(page, 'Go on with the call');
    await press(page, 'It is about health');
    await page.getByRole('button', { name: 'Thandi Radebe' }).click();
    await press(page, 'Give it to the care team');
    await expect(done(page)).toContainText('Given to the care team');
    await page.goto('/centre/mine');
    await press(page, 'Ask for days off');
    await press(page, 'Sick');
    await expect(page.getByText('Nobody has to say what they have')).toBeVisible();
    await looksRight(page, 'work-mine');
    await press(page, 'Ask for these days');
    await expect(done(page)).toContainText('You have asked');
});
