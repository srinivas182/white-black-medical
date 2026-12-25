import type { Message } from '@bwm/api';
import { deliveryRules, setupChecks, type CheckAnswer, type MachineJob } from '@bwm/domain/delivery';
import { Button, Card, Chips, Field, Panel, Screen, T, useSession } from '@bwm/mobile';
import { BadgeCheck, Navigation, Phone, TriangleAlert } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { call, openMap } from '../map';
import { CodeField, PhotoField } from '../proof';
import { Scan } from '../scan';
import { useStep } from '../step';
import { useSteps } from '../steps';
import { Stop } from '../tag';
import { day } from '../words';
import { useKept, useWork } from '../work';

export default function JobPage() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <Load key={id} id={id} />;
}

function Load({ id }: { id: string }) {
    const { place } = useWork();
    const { api } = useSession();
    const { waiting } = useSteps();
    const router = useRouter();
    const { data, setData, message, busy, again } = useKept<{ jobs: MachineJob[] }>('jobs', () => api.machineJobs(place.id));
    const job = data?.jobs.find((j) => j.id === id);
    if (!job || waiting.some((s) => s.path.startsWith(`jobs/${id}/`))) return <Screen under={place.branch} title="Machine" message={message} busy={busy} again={again}>{data && <><Panel><T look="title">This one is finished</T></Panel><Button label="All machines" onPress={() => router.replace('/jobs')} /></>}</Screen>;
    return <One j={job} onJobs={(jobs) => setData({ jobs })} message={message} />;
}

/** The same day, some months on. Never a day that does not exist. */
const later = (months: number): string => { const d = new Date(); const day = d.getDate(); d.setDate(1); d.setMonth(d.getMonth() + months); d.setDate(Math.min(day, new Date(d.getFullYear(), d.getMonth() + 1, 0).getDate())); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const services = [6, deliveryRules.serviceMonths, 24];

function One({ j, onJobs, message }: { j: MachineJob; onJobs: (jobs: MachineJob[]) => void; message: Message | null }) {
    const { place, look } = useWork();
    const router = useRouter();
    const { send } = useSteps();
    const { told, setTold, working, errors, step, fixed } = useStep();
    const list = setupChecks(j.radiation);
    const [serial, setSerial] = useState('');
    const [checks, setChecks] = useState<Record<string, CheckAnswer>>({});
    const [reading, setReading] = useState('');
    const [words, setWords] = useState('');
    const [next, setNext] = useState(String(deliveryRules.serviceMonths));
    const [name, setName] = useState('');
    const [code, setCode] = useState('');
    const [photo, setPhoto] = useState<string | null>(null);
    const bad = Object.values(checks).includes('no');
    const all = list.every((c) => checks[c.key]);
    const stop = (title: string, text: string) => setTold({ kind: 'stopped', title, text });
    const same = !j.sent || !serial.trim() || serial.toLowerCase().replace(/[^a-z0-9]/g, '') === j.sent.toLowerCase().replace(/[^a-z0-9]/g, '');

    const finish = async () => {
        if (!serial.trim()) return stop('Which machine is it?', 'Scan or type the serial number that stands on it.');
        if (!all) return stop('Answer each check', 'Something on the list has no answer yet.');
        if (checks.measures === 'ok' && !reading.trim()) return stop('Write both numbers down', 'What the machine shows, and what the tested device shows.');
        if (bad && !words.trim()) return stop('What is wrong?', 'So the next person knows.');
        if (!bad && !name.trim()) return stop('Who did you show it to?', 'Type the name.');
        const done = await step(() => send({ crew: place.id, path: `jobs/${j.id}/done`, title: `${j.product}: ${bad ? 'not safe yet' : 'set up'}`, photo, said: { serial: serial.trim(), checks, reading: reading.trim() || null, words: words.trim() || null, next_on: bad ? null : later(Number(next)), name: bad ? null : name.trim(), code: !bad && code.length === 6 ? code : null } }));
        if (!done) return;
        const answer = done.answer as { jobs?: MachineJob[] } | null;
        if (answer?.jobs) { onJobs(answer.jobs); void look(); }
        router.replace('/jobs');
    };

    return (
        <Screen under={j.centre} title={j.product} message={told ?? message}>
            <Panel>
                <T style={{ fontSize: 18 }}>{j.address}</T><T look="strong">{`${j.person}${j.note ? `. ${j.note}` : ''}`}</T>{j.day && <T>{day(j.day)}</T>}
                <Button quiet icon={Navigation} label="Show the way" onPress={() => openMap(j.address)} />
                <Button quiet icon={Phone} label={`Call ${j.person}`} onPress={() => call(j.phone)} />
            </Panel>
            {j.unsafe && j.words && <Stop words={`Last time it was not safe: ${j.words}`} />}
            <Card title="Which machine?" note={j.sent ? `We sent number ${j.sent}` : 'Its serial number stands on the plate'}>
                <Scan label="Serial number on the machine" hint="SN" value={serial} error={errors.serial ?? (same ? undefined : 'This is not the number that we sent. Look again')} onChange={(t) => { setSerial(t); fixed('serial'); }} onCode={(c) => { setSerial(c); fixed('serial'); }} />
            </Card>
            <Card title="Is it safe?" note="Answer after you did it, not before">
                {list.map((c) => <View key={c.key} style={{ gap: 5 }}>
                    <Chips<CheckAnswer> name={c.title} options={(c.must ? { ok: 'Yes', no: 'No' } : { ok: 'Yes', no: 'No', not: 'Not needed here' }) as Record<CheckAnswer, string>} value={checks[c.key] ?? ''} onChange={(a) => setChecks({ ...checks, [c.key]: a })} />
                    <T look="mute">{c.note}</T>
                </View>)}
                {checks.measures === 'ok' && <Field label="The machine shows, the tested device shows" value={reading} onChangeText={setReading} error={errors.reading} maxLength={200} autoComplete="off" placeholder="134 and 134,2 °C" />}
            </Card>
            {bad ? <Card title="It is not safe yet" note="The centre gets a message not to use it. You come again.">
                <Field label="What is wrong?" value={words} onChangeText={setWords} error={errors.words} maxLength={500} multiline />
                <PhotoField value={photo} label="Photo of it, if you want" onChange={setPhoto} />
                <Button icon={TriangleAlert} label="Not safe, nobody may use it" busy={working} onPress={() => void finish()} />
            </Card> : <Card title="The certificate" note="The centre signs with its code">
                <Chips name="Next service in" options={Object.fromEntries(services.map((m) => [String(m), `${m} months`]))} value={next} error={errors.next_on} onChange={setNext} />
                <Field label="Who did you show it to?" value={name} onChangeText={(t) => { setName(t); fixed('name'); }} error={errors.name} maxLength={120} autoComplete="off" />
                <CodeField value={code} error={errors.code} onChange={(t) => { setCode(t); fixed('code'); }} />
                <T look="mute">It stands on the order page of the centre. Without it the centre signs there later.</T>
                <Field label="Note, if you want" value={words} onChangeText={setWords} error={errors.words} maxLength={500} />
                <PhotoField value={photo} label="Photo of the machine, if you want" onChange={setPhoto} />
                <Button icon={BadgeCheck} label="It is safe and works" busy={working} onPress={() => void finish()} />
            </Card>}
        </Screen>
    );
}
