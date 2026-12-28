import { newKey } from '@bwm/domain/bill';
import { addLine, orderLine, pickTests, resultSays, type StoryOrders } from '@bwm/domain/follow';
import { hasSet, tapSet } from '@bwm/domain/inbox';
import { tubes } from '@bwm/domain/lab';
import type { Entry } from '@bwm/domain/passport';
import { Button, Card, Chips, Field, T, useSession } from '@bwm/mobile';
import { Check, ClipboardCheck, ScanLine, TestTubes } from '@bwm/mobile/icons';
import { useRef, useState } from 'react';
import { Pressable, View } from 'react-native';
import { box, days } from './follow';
import { day } from './patient-words';
import { useStep } from './step';
import { useWork } from './work';

type Tab = '' | 'tests' | 'picture' | 'later';
const blank = { tests: [] as string[], find: '', exam: '', side: '', reason: '', urgent: false, by: '', who: '', talked: false, title: '', due: '' };

function Tap({ on, label, onPress }: { on: boolean; label: string; onPress: () => void }) {
    return <Pressable accessibilityRole="checkbox" accessibilityLabel={label} accessibilityState={{ checked: on }} aria-checked={on} onPress={onPress} style={{ minHeight: 46, justifyContent: 'center', borderRadius: 23, borderWidth: 2, paddingHorizontal: 15, borderColor: on ? '#0b6e82' : '#dfe3ee', backgroundColor: on ? '#0b6e82' : '#fff' }}><T look="strong" style={on ? { color: '#fff' } : undefined}>{label}</T></Pressable>;
}

/** Tests, pictures and what has to be done later, while the note is open. Each one counts at once and becomes a line in the note. */
export function OrderHere({ patient, o, reason, plan, onPlan, today }: { patient: string; o: StoryOrders; reason: string; plan: string; onPlan: (text: string) => void; today: string }) {
    const { place } = useWork();
    const { api } = useSession();
    const { step, told, working, errors } = useStep();
    const [tab, setTab] = useState<Tab>('');
    const [d, setD] = useState(blank);
    const [person, setPerson] = useState(o.me);
    const [doubts, setDoubts] = useState<string[]>([]);
    const [made, setMade] = useState<string[]>([]);
    const key = useRef(newKey());
    const set = (x: Partial<typeof blank>) => { setD((v) => ({ ...v, ...x })); setDoubts([]); };
    const go = (t: Tab) => { setTab(t); setDoubts([]); setD({ ...blank, reason: reason.replace(/\s+/g, ' ').trim().slice(0, 300) }); };
    const add = (line: string) => { onPlan(addLine(plan, line)); setMade((m) => [...m, line]); key.current = newKey(); setTab(''); };
    const list = o.tests?.tests ?? [];
    const picked = list.filter((t) => d.tests.includes(t.id));
    const out = [...new Set(picked.map((t) => o.tests!.labs.find((l) => l.id === t.labId)).filter((l) => l && !l.own).map((l) => l!.name))];
    const careful = picked.filter((t) => t.careful);
    const quick = o.tests?.quick;
    // One tap for tests that belong together. The questions under it stay.
    const one = (id: string, title: string, names: string[], ids: string[], why: string, partly: boolean) => <Tap key={id} on={hasSet(d.tests, ids)} label={`${title}: ${names.join(', ')}${partly ? '. Not all: choose the rest by hand' : ''}`} onPress={() => set({ tests: tapSet(d.tests, ids), reason: d.reason.trim() === '' ? why : d.reason })} />;
    const exam = o.exams?.find((e) => e.id === d.exam);
    const tests = async (sure: boolean) => { const r = await step(() => api.orderTests(place.id, patient, { key: key.current, tests: d.tests, reason: d.reason.trim(), urgent: d.urgent, by: d.by || null, who: d.who.trim(), sure, talked: d.talked })); if (r?.doubts) setDoubts(r.doubts); else if (r?.order) add(orderLine('tests', picked.map((t) => (t.careful ? 'a test with rules of its own' : t.name)), r.order.number)); };
    const picture = async (sure: boolean) => { const r = await step(() => api.orderPicture(place.id, patient, { key: key.current, exam: d.exam, side: d.side || null, reason: d.reason.trim(), urgent: d.urgent, sure })); if (r?.doubts) setDoubts(r.doubts); else if (r?.order) add(orderLine('picture', [[exam?.name, d.side].filter(Boolean).join(', ')], r.order.number)); };
    const later = async () => { if (await step(() => api.remember(place.id, patient, { title: d.title.trim(), due: d.due, who: person, key: key.current }))) add(`To do until ${day(d.due)}, ${o.people.find((p) => p.id === person)?.name ?? ''}: ${d.title.trim()}`); };
    const wrong = told && told.kind !== 'done' ? <T look="strong" accessibilityRole="alert" style={{ color: '#c81c37' }}>{Object.values(errors)[0] ?? told.text}</T> : null;
    const again = (send: () => void) => doubts.length > 0 && <View accessibilityRole="alert" style={{ backgroundColor: '#fff1cf', borderRadius: 18, padding: 13, gap: 9 }}>{doubts.map((x) => <T key={x}>{x}</T>)}<Button label="It is needed again" busy={working} onPress={send} /></View>;
    const same = <><Field label="Why?" value={d.reason} onChangeText={(x) => set({ reason: x })} maxLength={300} /><Tap on={d.urgent} label="Urgent. Also call them" onPress={() => set({ urgent: !d.urgent })} /></>;
    return (
        <View style={{ gap: 9 }}>
            {made.map((m) => <View key={m} style={{ flexDirection: 'row', gap: 8 }}><Check size={20} /><T look="strong" style={{ flex: 1 }}>{m}</T></View>)}
            {tab === '' && <>{o.tests && <Button quiet icon={TestTubes} label="Order tests" onPress={() => go('tests')} />}{o.exams && <Button quiet icon={ScanLine} label="Order a picture" onPress={() => go('picture')} />}<Button quiet icon={ClipboardCheck} label="Do not forget" onPress={() => go('later')} /></>}
            {tab === 'tests' && <Card title="Order tests">
                {quick?.last && one('last', `Same as on ${day(quick.last.at)}`, quick.last.names, quick.last.tests, '', quick.last.partly)}{quick?.sets.map((s) => one(s.id, s.name, s.names, s.tests, s.reason, s.partly))}
                {list.length > 12 && <Field label="Find a test" value={d.find} onChangeText={(find) => setD((v) => ({ ...v, find }))} maxLength={40} autoComplete="off" />}
                {list.length === 0 && <T>The list of tests is empty. Somebody fills it in on the website.</T>}
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{pickTests(list, o.tests?.often ?? [], d.find, d.tests).slice(0, 40).map((t) => <Tap key={t.id} on={d.tests.includes(t.id)} label={t.name} onPress={() => set({ tests: d.tests.includes(t.id) ? d.tests.filter((x) => x !== t.id) : [...d.tests, t.id] })} />)}</View>
                {picked.length > 0 && <T look="mute">{[...new Set(picked.map((t) => tubes[t.tube]))].join(', ')}</T>}
                {[...new Set(picked.map((t) => t.prepare).filter(Boolean))].map((x) => <T key={x}>{`Tell the patient: ${x}`}</T>)}
                {same}
                {out.length > 0 && <><T>{`Name, birth date and sample go to ${out.join(' and ')}. Ask first.`}</T><Chips name="Who said yes?" options={{ patient: 'The patient', parent: 'A parent or guardian', carer: 'Somebody else who may' }} value={d.by} onChange={(by) => set({ by })} />{d.by !== '' && d.by !== 'patient' && <Field label="Name of who said yes" value={d.who} onChangeText={(who) => set({ who })} maxLength={80} />}</>}
                {careful.length > 0 && <><T look="strong">{`${careful.map((t) => t.name).join(', ')} has rules of its own. Talk alone first.`}</T><Tap on={d.talked} label="We have talked alone, and the patient said yes" onPress={() => set({ talked: !d.talked })} /></>}
                {again(() => void tests(true))}{wrong}
                <Button label="Order, and write it into the note" busy={working} onPress={() => void tests(false)} /><Button quiet label="Back" onPress={() => setTab('')} />
            </Card>}
            {tab === 'picture' && <Card title="Order a picture">
                {(o.exams ?? []).length === 0 && <T>The list of pictures is empty. Somebody fills it in on the website.</T>}
                <Chips name="What?" options={Object.fromEntries((o.exams ?? []).map((e) => [e.id, e.name]))} value={d.exam} onChange={(x) => set({ exam: x, side: '' })} />
                {exam?.sided && <Chips name="Which side?" options={{ left: 'Left', right: 'Right', both: 'Both' }} value={d.side} onChange={(side) => set({ side })} />}
                {!!exam?.prepare && <T>{`Tell the patient: ${exam.prepare}`}</T>}
                {same}{again(() => void picture(true))}{wrong}
                <Button label="Order, and write it into the note" busy={working} onPress={() => void picture(false)} /><Button quiet label="Back" onPress={() => setTab('')} />
            </Card>}
            {tab === 'later' && <Card title="Do not forget">
                <Field label="What has to be done?" value={d.title} onChangeText={(title) => set({ title })} maxLength={200} />
                <Chips name="Until which day?" options={days(today)} value={d.due} onChange={(due) => set({ due })} />
                {o.people.length > 1 && <Chips name="Who does it?" options={Object.fromEntries(o.people.map((p) => [p.id, p.id === o.me ? `${p.name} (you)` : p.name]))} value={person} onChange={setPerson} />}
                {wrong}
                <Button label="Put it on the list" busy={working} onPress={() => void later()} /><Button quiet label="Back" onPress={() => setTab('')} />
            </Card>}
        </View>
    );
}

/** A result in the story. Reading it here counts, also for one that cannot wait. */
export function UnderResult({ e, onDone }: { e: Entry; onDone: () => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const { step, told, working } = useStep();
    const [words, setWords] = useState('');
    const r = e.result!;
    // What has rules of its own shows no value here, so nobody can say that it was read.
    const hidden = e.text === 'Open it to read it';
    return (
        <View style={box}>
            <T look="strong" style={r.call ? { color: '#c81c37' } : undefined}>{resultSays(r).words}</T>
            {hidden ? <T look="mute">Open it on the website.</T> : (r.call || !r.seen) && !r.again && <><Field label="What happens now? If you want" value={words} onChangeText={setWords} maxLength={300} /><Button icon={Check} label="I have read it" about={e.title} busy={working} onPress={async () => { if (await step(() => api.readResult(place.id, e.id, r.version, words.trim()))) onDone(); }} /></>}
            {told && told.kind !== 'done' && <T look="strong" accessibilityRole="alert">{told.text}</T>}
        </View>
    );
}
