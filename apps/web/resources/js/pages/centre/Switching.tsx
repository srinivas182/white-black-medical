import { claimsVerdict, labVerdict, missingWords, testSays, verdictWords, type SwitchingPage, type Verdict } from '@bwm/domain/lab-trial';
import { router } from '@inertiajs/react';
import { CircleAlert, FlaskConical, HandCoins, Printer, Scale } from 'lucide-react';
import { BarList } from '@/kit/charts';
import { CentreShell } from '@/kit/CentreShell';
import { DaysChart } from '@/kit/labTrial';
import { List } from '@/kit/List';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { small } from '@/kit/special';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

/** For the owner, on one page: may an old system be switched off? Numbers only, no patient. */
export default function Switching({ page: p, ...frame }: CentreFrame & { page: SwitchingPage }) {
    const { lab, claims } = p;
    const [l, c] = [labVerdict(lab), claimsVerdict(claims)];
    const running = [l, c].filter((v) => v !== 'none');
    const ready = running.filter((v) => v === 'go' || v === 'done').length;
    const care = lab?.tests.reduce((n, t) => n + t.care, 0) ?? 0;
    const both = lab?.tests.reduce((n, t) => n + t.both, 0) ?? 0;
    const same = lab?.tests.reduce((n, t) => n + t.same + t.round + t.within, 0) ?? 0;
    const schemes = claims?.schemes ?? [];
    const short = schemes.filter((s) => !s.enough);
    const title = running.length === 0 ? 'Nothing runs side by side yet' : ready === running.length ? 'You can leave the old systems' : care ? 'The laboratory has something urgent' : 'Keep the old systems for now';
    const left: { what: string; next: string }[] = [
        ...(lab && l !== 'none' && l !== 'done' ? lab.tests.filter((t) => t.state !== 'signed').map((t) => ({ what: `Laboratory: ${t.name}`, next: t.missing.length ? missingWords(t, lab.trial).join('. ') : testSays[t.state].words })) : []),
        ...(short.length > 3 ? [{ what: `Claims: ${short.length} medical aids`, next: `Fewer than ${claims!.aim} right in a row` }] : short.map((s) => ({ what: `Claims: ${s.name || 'no name'}`, next: `${s.inRow} of ${claims!.aim} in a row are right` }))),
        ...(claims && claims.numbers.open ? [{ what: 'Claims that differ', next: `${claims.numbers.open} to look at` }] : []),
        ...(claims && claims.money.items ? [{ what: 'Money that does not fit', next: `${claims.money.items} to repair` }] : []),
        ...(claims && claims.gone ? [{ what: 'Cancelled, but still at the medical aid', next: `${claims.gone} to take back` }] : []),
    ];
    const say = (v: Verdict) => <Pill area={verdictWords[v].area}>{verdictWords[v].words}</Pill>;
    return (
        <CentreShell at="labTrial" title="Leave the old systems" frame={frame}>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7"><div className="min-w-60 flex-1"><h2 className="text-3xl">{title}</h2><p className="mt-1 text-lg">The laboratory and the claims, beside the systems of before. A signature decides, never a percentage.</p></div><Button quiet icon={Printer} className="print:hidden max-sm:w-full" onClick={() => window.print()}>Print</Button></section>
            <Tiles tiles={[
                { area: 'centres', icon: FlaskConical, value: both ? `${Math.floor(100 * same / both)}%` : 'None yet', label: 'Lab results the same', note: `${same} of ${both}` },
                { area: 'support', icon: CircleAlert, value: String(care), label: 'Could change the care', note: 'In the laboratory' },
                { area: 'money', icon: HandCoins, value: claims && claims.numbers.done ? `${Math.floor(100 * claims.numbers.same / claims.numbers.done)}%` : 'None yet', label: 'Claims the same', note: claims ? `${claims.numbers.same} of ${claims.numbers.done}` : undefined },
                { area: 'day', icon: Scale, value: String(left.length), label: 'Things to do', note: 'Before you leave' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card area="centres" title="Laboratory" action={say(l)}>{lab ? <><p className="break-words">Beside {lab.trial.system}, {day(lab.trial.from)} to {day(lab.trial.to)}. {lab.tests.filter((t) => t.state === 'signed').length} of {lab.tests.length} tests are signed.</p>
                    <div className="mt-3"><List rows={lab.tests} id={(t) => t.id} caption="Tests" empty="No test." columns={[{ title: 'Test', cell: (t) => <b className="break-words">{t.name}</b> }, { title: 'The same', right: true, cell: (t) => t.percent === null ? 'None yet' : `${t.percent}%` }, { title: 'Now', cell: (t) => <Pill area={testSays[t.state].area}>{testSays[t.state].words}</Pill> }]} /></div></> : <p>{p.labOn ? 'Nobody has begun it yet.' : 'It is not switched on for your centre.'}</p>}
                    {p.labOn && <Button quiet className={`${small} mt-3 print:hidden`} onClick={() => router.visit('/centre/lab-trial')}>Open the laboratory</Button>}</Card>
                <Card area="money" title="Claims" action={say(c)}>{claims ? <><p>{claims.numbers.done} of {claims.numbers.many} claims of {claims.days} days are compared. {claims.money.fits && claims.money.items === 0 ? 'The money fits to the cent.' : 'Some money does not fit yet.'}</p>
                    <p className="mt-3 mb-1 font-semibold">Right in a row, of {claims.aim}</p>{schemes.length ? <BarList max={claims.aim} rows={schemes.map((s) => ({ name: s.name || 'No name', value: Math.min(s.inRow, claims.aim), note: `${s.many} claims` }))} /> : <p>No claim has gone out yet.</p>}</> : <p>It is not switched on for your centre.</p>}
                    {claims && <Button quiet className={`${small} mt-3 print:hidden`} onClick={() => router.visit('/centre/claims')}>Open claims</Button>}</Card>
                {lab && <DaysChart days={lab.days} />}
                <Card area="day" title="What is left to do" note="Before the old systems go">{left.length ? <ul className="grid gap-2.5">{left.map((x) => <li key={x.what} className="rounded-2xl border-[1.5px] border-line p-3.5 break-words"><b className="font-head text-lg">{x.what}</b><span className="block text-mute">{x.next}</span></li>)}</ul> : <p>{running.length ? 'Nothing. Keep the old results as long as the law asks.' : 'Begin with the laboratory or with the claims.'}</p>}</Card>
            </div>
        </CentreShell>
    );
}
