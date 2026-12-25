import { endWords, moveWords, signed, type ShelfGive } from '@bwm/domain/shelf';
import { Button, Card, Field, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { Boxes, CalendarDays, CheckCheck, PackageX, ShieldAlert } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { day } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

const when = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
const box = { gap: 7, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;

/** The second look on the own phone: what can be wrong stands on one card. */
function Give({ g, licence, busy, onOut, onStop }: { g: ShelfGive; licence: boolean; busy: boolean; onOut: (alone: string) => void; onStop: () => void }) {
    const [sure, setSure] = useState(false);
    const [alone, setAlone] = useState('');
    return (
        <View style={box}>
            <T look="head">{`${g.amount} ${g.unit} of ${g.item}`}</T>
            {!!g.allergies && <T look="strong" style={{ backgroundColor: '#fde7ea', borderRadius: 14, padding: 10 }}>{`Allergies: ${g.allergies}`}</T>}
            <T look="strong">{`${g.patient}, born ${day(g.born)}`}</T>
            {g.wrote !== g.item && <T look="strong">{`The doctor wrote ${g.wrote}`}</T>}
            <T>{g.how}</T>
            {g.batches.map((b) => <T key={b.batch + b.place}>{`${b.amount} of batch ${b.batch}, ${b.place}${b.ends ? `, ends ${day(b.ends)}` : ''}`}</T>)}
            <T look="mute">{`Prepared by ${g.by}, ${when(g.at)}`}</T>
            {g.mustWait ? <T>Controlled medicine. Somebody else has to look at it and hand it out.</T> : !licence ? <T>Only who has an own licence hands it out. Write yours under Safety.</T>
                : !sure ? <Button quiet icon={CheckCheck} label="I looked at each point again" onPress={() => setSure(true)} />
                    : <>{g.alone && <Field label="Why did nobody else look?" value={alone} onChangeText={setAlone} maxLength={200} />}<Button icon={CheckCheck} label="Hand it out" busy={busy} onPress={() => onOut(alone)} /></>}
            <Button quiet label="Stop it" busy={busy} onPress={onStop} />
        </View>
    );
}

/** What waits on the shelf of the centre. Goods in and counting are on the website. */
export default function Shelf() {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.shelf(place.id), useRefused());
    const { step, told, working } = useStep();
    const [find, setFind] = useState('');
    const go = async (path: string, said: Record<string, unknown> = {}) => { const r = await step(() => api.shelfStep(place.id, path, said)); if (r) setData(r); };
    const b = data?.board;
    const low = b?.items.filter((i) => i.low && !i.off) ?? [];
    const jobs = b ? b.names.length + b.gives.length + b.pulls.filter((p) => p.reached < p.people).length : 0;
    const found = find.trim().length > 1 ? (b?.items.filter((i) => i.title.toLowerCase().includes(find.trim().toLowerCase())).slice(0, 10) ?? []) : [];
    return (
        <Screen under={place.name} title="Shelf" message={message ?? told} busy={busy} again={again}>
            {b && <>
                <Panel><T look="title">{jobs > 0 ? `${jobs} ${jobs === 1 ? 'thing waits' : 'things wait'} for you` : 'Nothing waits for you'}</T><T>Goods in and counting are on the website.</T></Panel>
                <Tiles tiles={[{ area: 'support', icon: CheckCheck, value: String(b.numbers.ready), label: 'Ready to hand out' }, { area: 'day', icon: PackageX, value: String(b.numbers.low), label: 'Too little' }, { area: 'store', icon: CalendarDays, value: String(b.numbers.soon), label: 'End in 60 days' }, { area: 'control', icon: Boxes, value: String(b.names.length), label: 'Wait for a second name' }]} />
                {b.pulls.length > 0 && <Card title="Pulled back" note="Do not give these.">{b.pulls.map((p) => <View key={p.id} style={box}><T look="head">{p.item}</T><T>{`${p.batch ? `Batch ${p.batch}` : 'All batches'}. ${p.people === 0 ? 'Nobody got it' : `${p.reached} of ${p.people} reached`}`}</T><Button quiet icon={ShieldAlert} label={`Who got ${p.item}?`} onPress={() => router.push({ pathname: '/pull', params: { id: p.id } })} /></View>)}</Card>}
                {b.gives.length > 0 && <Card title="Look again and hand out">{b.gives.map((g) => <Give key={g.id} g={g} licence={data.licence} busy={working} onOut={(alone) => void go(`ready/${g.id}/out`, { looked: true, alone })} onStop={() => void go(`ready/${g.id}/stop`)} />)}</Card>}
                {b.names.length > 0 && <Card title="Second name" note="Controlled medicines need two people for each line.">{b.names.map((m) => <View key={m.id} style={box}><T look="head">{`${m.name}, ${signed(m.amount)} ${m.unit}`}</T><T>{`${moveWords[m.kind]}${m.words ? `, ${m.words}` : ''}. Batch ${m.batch}. Now there must be ${m.balance}.`}</T><T look="mute">{`${m.by}, ${when(m.at)}`}</T><Button quiet icon={CheckCheck} label={`I have seen it too: ${m.name}`} busy={working} onPress={() => void go(`book/${m.id}/second`)} /></View>)}</Card>}
                <Card title="Is it here?"><Field label="Name" value={find} onChangeText={setFind} />{found.map((i) => <View key={i.id} accessible><T look="strong">{i.title}</T><T look="mute">{`${i.left} ${i.unit}${i.ends ? `, first ones end ${day(i.ends)}` : ''}`}</T></View>)}{find.trim().length > 1 && found.length === 0 && <T>Not on your list.</T>}</Card>
                {low.length > 0 && <Card title="Too little">{low.slice(0, 10).map((i) => <View key={i.id} accessible><T look="strong">{i.title}</T><T look="mute">{`${i.left} of at least ${i.least} ${i.unit}`}</T></View>)}</Card>}
                {b.ends.length > 0 && <Card title="Ends soon, or has ended">{b.ends.slice(0, 10).map((r) => <View key={r.id} accessible><T look="strong">{`${r.name}: ${endWords(r.days)}`}</T><T look="mute">{`${r.count} ${r.unit}, batch ${r.batch}, ${r.place}`}</T></View>)}</Card>}
            </>}
        </Screen>
    );
}
