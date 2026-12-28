import { flagWords, rangeWords } from '@bwm/domain/lab-results';
import { newKey } from '@bwm/domain/bill';
import { inboxKinds, readsHere, waits, type InboxLook, type InboxPage, type InboxRow } from '@bwm/domain/inbox';
import { Button, Card, Chips, Field, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { Check, CircleAlert, FlaskConical, MessageCircle, Phone, UserRound } from '@bwm/mobile/icons';
import { useFocusEffect, useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { Linking, View } from 'react-native';
import { box } from '../follow';
import { day } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

type Step = 'answer' | 'called' | 'told';
const steps: Partial<Record<InboxRow['kind'], [Step, string, string, string]>> = {
    question: ['answer', 'Answer', 'Your answer', 'Send it'], unopened: ['called', 'I called', 'What was said?', 'Write it down'], tell: ['told', 'The patient knows it', 'How did the patient hear it?', 'Write it down'],
};

/** The values. They come only after a tap, and the server writes down who looked. */
function Look({ r, x, onDone }: { r: InboxRow; x: InboxLook; onDone: () => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const { step, told, working } = useStep();
    const [words, setWords] = useState('');
    return (
        <View style={{ gap: 9 }}>
            {x.again && <T look="strong">The laboratory looks at it again. Do not decide on it.</T>}
            <T>{`${x.test}, born ${day(x.born)}. Asked because: ${x.reason}`}</T>
            {x.values.map((v) => { const was = x.before?.values.find((b) => b.key === v.key); return <View key={v.key} style={{ ...box, ...(v.flag === 'call' ? { borderColor: '#c81c37', backgroundColor: '#fff5f6' } : v.flag && v.flag !== 'none' ? { borderColor: '#f0a500', backgroundColor: '#fffaf0' } : {}) }}><T look="strong">{v.name}</T><T look="title">{`${v.value} ${v.unit}`}</T><T look="mute">{[rangeWords(v) && `Range ${rangeWords(v)}`, v.flag && flagWords[v.flag], was && `Before ${was.value}`].filter(Boolean).join('. ')}</T></View>; })}
            {!!x.words && <T>{`The laboratory writes: ${x.words}`}</T>}
            {x.signs.filter((s) => s.counts).map((s) => <T key={s.id} look="mute">{`${s.words ? `${s.words} ` : ''}Signed by ${s.name}`}</T>)}
            <Field label="What happens now? If you want" value={words} onChangeText={setWords} maxLength={300} />
            {!x.again && <Button icon={Check} label="I have read it" about={r.patient} busy={working} onPress={async () => { if (await step(() => api.readResult(place.id, r.id, x.version, words.trim()))) onDone(); }} />}
            {told && told.kind !== 'done' && <T look="strong" accessibilityRole="alert">{told.text}</T>}
        </View>
    );
}

function Row({ r, onDone }: { r: InboxRow; onDone: () => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { step, told, working, errors } = useStep();
    const [look, setLook] = useState<InboxLook | null>(null);
    const [open, setOpen] = useState(false);
    const [words, setWords] = useState('');
    const [way, setWay] = useState<'app' | 'phone'>('app');
    const [key] = useState(newKey);
    const does = steps[r.kind];
    const strong = r.kind === 'now' && r.holder === '';
    const send = async () => { if (does && await step(() => api.tellResult(place.id, r.id, does[0], { words: words.trim(), ...(does[0] === 'answer' && { way, key }) }))) onDone(); };
    return (
        <View accessibilityRole={strong ? 'alert' : undefined} style={{ ...box, ...(strong ? { borderColor: '#c81c37', backgroundColor: '#fff5f6' } : r.late ? { borderColor: '#f0a500', backgroundColor: '#fffaf0' } : {}) }}>
            <T look="strong" style={strong ? { color: '#c81c37' } : undefined}>{inboxKinds[r.kind].title}</T><T look="head">{r.patient}</T><T>{`${r.what}, ${waits(r.minutes)}`}</T>
            {!!r.for && <T look="mute">{`For ${r.for}`}</T>}{!!r.holder && <T>{`It stands with ${r.holder} now`}</T>}{!!r.words && r.kind !== 'unopened' && <T>{r.words}</T>}
            {look ? <Look r={r} x={look} onDone={onDone} /> : <>
                {readsHere(r) && <Button label="Read" about={`${r.what} of ${r.patient}`} busy={working} onPress={async () => { const got = await step(() => api.lookResult(place.id, r.id)); if (got) setLook(got.look); }} />}
                {r.picture && <Button quiet label="Read it under Follow-up" about={r.patient} onPress={() => router.push('/follow')} />}
                {does && !open && <Button label={does[1]} about={r.patient} onPress={() => setOpen(true)} />}
                {does && open && <>{does[0] === 'answer' && <Chips name="How?" options={{ app: 'In the app', phone: 'I said it by phone' }} value={way} onChange={(w) => setWay(w as 'app')} />}<Field label={does[2]} value={words} onChangeText={setWords} error={errors.words} maxLength={does[0] === 'answer' ? 1000 : 300} multiline /><Button label={does[3]} busy={working} onPress={() => void send()} /><Button quiet label="Back" onPress={() => setOpen(false)} /></>}
                {!!r.phone && ['now', 'question', 'tell', 'unopened'].includes(r.kind) && <Button quiet icon={Phone} label={`Dial ${r.phone}`} onPress={() => void Linking.openURL(`tel:${r.phone}`).catch(() => undefined)} />}
                {!r.picture && <Button quiet label="Story" about={r.patient} onPress={() => router.push({ pathname: '/story', params: { patient: r.patientId } })} />}
            </>}
            {told && told.kind !== 'done' && !look && !errors.words && <T look="strong" accessibilityRole="alert">{told.text}</T>}
        </View>
    );
}

const head = (p: InboxPage) => (p.numbers.now ? `${p.numbers.now} cannot wait` : p.all ? `${p.all} ${p.all === 1 ? 'waits' : 'wait'} for you` : 'Nothing waits for you');

/** The same list as on the website: results, questions, and patients who do not know yet. */
export default function Results() {
    const { place } = useWork();
    const { data, message, busy, again } = useLoad((a) => a.resultInbox(place.id), useRefused());
    useFocusEffect(useCallback(() => { void again(); }, [])); // eslint-disable-line react-hooks/exhaustive-deps
    const p = data?.page;
    return (
        <Screen under={place.name} title="Results" message={message} busy={busy} again={again}>
            {p && <>
                <Panel area="setup"><T look="title">{head(p)}</T><T>{p.standing.length ? `You read for ${p.standing.join(' and ')} too.` : 'Values come up only after a tap.'}</T></Panel>
                {p.elsewhere.length > 0 && <View style={{ ...box, backgroundColor: '#fff1cf', borderColor: '#f0a500' }}><T look="strong">{`New results of ${p.elsewhere.join(', ')} come from your old system`}</T><T>Look for them there. Older ones stay here.</T></View>}
                <Tiles tiles={[{ area: 'support', icon: CircleAlert, value: String(p.numbers.now), label: 'Cannot wait' }, { area: 'setup', icon: FlaskConical, value: String(p.numbers.fresh), label: 'New' }, { area: 'day', icon: MessageCircle, value: String(p.numbers.questions), label: 'Questions' }, { area: 'centres', icon: UserRound, value: String(p.numbers.tell), label: 'To tell' }]} />
                {p.rows.map((r) => <Row key={`${r.key}${r.version}`} r={r} onDone={() => void again()} />)}
                {p.all > p.rows.length && <Card title="More"><T>{`${p.all - p.rows.length} more come up when these are done.`}</T></Card>}
            </>}
            {!p && message && <Button label="Try again" onPress={() => void again()} />}
        </Screen>
    );
}
