import { newKey } from '@bwm/domain/bill';
import { type GivingRules, type RoundRule } from '@bwm/domain/medicine-round';
import { scheduleKeys, schedules } from '@bwm/domain/script';
import { router, useForm } from '@inertiajs/react';
import { ArrowLeft, Plus, Signature, X } from 'lucide-react';
import { useState } from 'react';
import { at, Tick } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { RuleLines } from '@/kit/giving';
import type { CentreFrame } from '@/kit/page';
import { small, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

type Minutes = 'early' | 'late' | 'missed';

function Write({ old, onDone }: { old?: RoundRule; onDone: () => void }) {
    const num = (n: number | null | undefined) => (n == null ? '' : String(n));
    const form = useForm<{ source: string; early: string; late: string; missed: string; schedules: string[]; words: string; key: string }>({ source: old?.source ?? '', early: num(old?.early), late: num(old?.late), missed: num(old?.missed), schedules: old?.schedules ?? [], words: old?.words.join(', ') ?? '', key: newKey() });
    const d = form.data;
    const minutes = (k: Minutes, label: string) => <Field label={label} unit="minutes" htmlFor={`rule-${k}`} error={form.errors[k]}><input id={`rule-${k}`} inputMode="numeric" maxLength={4} autoComplete="off" value={d[k]} onChange={(e) => { form.setData(k, e.target.value.replace(/\D/g, '')); form.clearErrors(k); }} /></Field>;
    return (
        <Card area="setup" title="Write the rule" note="Copy it from the paper of your hospital. An empty field means: we say nothing about it" className="mb-4">
            <form noValidate className="grid gap-5" onSubmit={(e) => { e.preventDefault(); form.transform((x) => ({ ...x, early: x.early || null, late: x.late || null, missed: x.missed || null, words: x.words || null }) as never); form.post('/centre/beds/medicine-round/rule', { onSuccess: (p) => { if (taken(p)) onDone(); } }); }}>
                <Field label="Where does it stand?" unit="document, version, day" htmlFor="rule-source" error={form.errors.source}><input id="rule-source" maxLength={300} autoComplete="off" value={d.source} onChange={(e) => { form.setData('source', e.target.value); form.clearErrors('source'); }} /></Field>
                <div className="grid gap-4 sm:grid-cols-3">{minutes('early', 'So long before is fine')}{minutes('late', 'Late after')}{minutes('missed', 'Missed after')}</div>
                <fieldset><legend className="mb-1.5 font-semibold">Which schedules need a second person?</legend><div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">{scheduleKeys.map((k) => <Tick key={k} on={d.schedules.includes(k)} onFlip={() => form.setData('schedules', d.schedules.includes(k) ? d.schedules.filter((x) => x !== k) : [...d.schedules, k])}>{schedules[k].title}</Tick>)}</div></fieldset>
                <Field label="And medicines with one of these words" unit="a comma between, can stay empty" htmlFor="rule-words" error={form.errors.words}><input id="rule-words" maxLength={600} autoComplete="off" value={d.words} onChange={(e) => { form.setData('words', e.target.value); form.clearErrors('words'); }} /></Field>
                <div className="flex flex-wrap gap-2.5"><Button quiet onClick={onDone}>Back</Button><Button type="submit" disabled={form.processing}>Save, then a second person signs</Button></div>
            </form>
        </Card>
    );
}

/** What the hospital calls late, and which medicines need two people. */
export default function MedicineRoundRule({ page: p, ...frame }: CentreFrame & { page: GivingRules }) {
    const [writes, setWrites] = useState(false);
    const now = p.rules.find((r) => r.signed);
    return (
        <CentreShell at="beds" title="Rule for the medicine round" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/beds/medicine-round')}>Medicine round</Button>{p.can.rule && !writes && <Button icon={Plus} onClick={() => setWrites(true)}>{now ? 'New version' : 'Write the rule'}</Button>}</div>
            {writes && <Write old={now} onDone={() => setWrites(false)} />}
            {p.rules.length === 0 && !writes && <Card title="No rule yet"><p>Without it the round works too. It then says how long ago a time was, calls nothing late, and asks for no second person.</p></Card>}
            <div className="grid items-start gap-4 lg:grid-cols-2">{p.rules.map((r) => <Card key={r.id} area={r.signed ? 'money' : 'day'} title={r.signed ? 'Counts now' : 'Waits for a signature'} note={r.source}>
                <div className="grid gap-3"><p>{r.signed ? <Pill area="money">Signed by {r.signed.by}</Pill> : <Pill area="day">Does not count yet</Pill>}</p><RuleLines r={r} /><p className="text-mute">Written by {r.by}, {at(r.at)}</p>
                    <div className="flex flex-wrap gap-2.5">{!r.signed && p.can.sign && r.made !== p.me && <Button icon={Signature} className={small} onClick={() => router.post(`/centre/beds/medicine-round/rule/${r.id}/sign`)}>I have read it, sign</Button>}{!r.signed && r.made === p.me && <p className="font-semibold">Somebody else has to read and sign it.</p>}{p.can.rule && <Button quiet icon={X} className={small} onClick={() => router.post(`/centre/beds/medicine-round/rule/${r.id}/off`)}>Take it away</Button>}</div></div>
            </Card>)}</div>
            <p className="mt-4 text-mute">Ask your pharmacist and the nursing lead which medicines need two people. We name none.</p>
        </CentreShell>
    );
}
