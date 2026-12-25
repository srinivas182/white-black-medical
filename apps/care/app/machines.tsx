import { dueWords, jobWords, outWhys, type MachineBoard } from '@bwm/domain/machines';
import { Button, Card, Chips, Field, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { CalendarClock, CircleOff, Wrench } from '@bwm/mobile/icons';
import { useState } from 'react';
import { View } from 'react-native';
import { day } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

const box = { gap: 7, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;

function One({ m, onStop, busy }: { m: MachineBoard['machines'][number]; busy: boolean; onStop: (why: string, words: string) => void }) {
    const [open, setOpen] = useState(false);
    const [why, setWhy] = useState('');
    const [words, setWords] = useState('');
    return (
        <View style={box}>
            <T look="head">{m.name}</T>
            <T look="mute">{[m.serial && `Number ${m.serial}`, m.place, m.lent && 'Loan of a vendor'].filter(Boolean).join(', ') || 'No number'}</T>
            {m.stage !== 'use' && <T look="strong" style={{ backgroundColor: '#fde7ea', borderRadius: 14, padding: 10 }}>{m.stage === 'away' ? 'It is in the workshop' : `Do not use it. ${[m.why, m.whyWords].filter(Boolean).join('. ')}`}</T>}
            {m.next && <T>{`Next service or test: ${day(m.next)}. ${dueWords(m.days)}`}</T>}
            {m.job && <T>{`${m.job.vendor}: ${jobWords[m.job.stage].centre.toLowerCase()}${m.job.day ? `, ${day(m.job.day)}` : ''}`}</T>}
            {m.stage === 'use' && (open ? <>
                <Chips name="Why?" options={Object.fromEntries(outWhys.map((w) => [w.key, w.title]))} value={why} onChange={setWhy} />
                <Field label="What did you see? Never about a patient" value={words} onChangeText={setWords} maxLength={300} />
                <Button icon={CircleOff} label="Nobody may use it" busy={busy} onPress={() => onStop(why, words)} /><Button quiet label="Back" onPress={() => setOpen(false)} />
            </> : <Button quiet icon={CircleOff} label={`Stop ${m.name}`} onPress={() => setOpen(true)} />)}
        </View>
    );
}

/** At the machine: is it good, and stop it with two taps. Asking a vendor is on the website. */
export default function Machines() {
    const { place } = useWork();
    const { api } = useSession();
    const { data, setData, message, busy, again } = useLoad((a) => a.machines(place.id), useRefused());
    const { step, told, working } = useStep();
    const [find, setFind] = useState('');
    const b = data?.board;
    const text = find.trim().toLowerCase();
    const list = b?.machines.filter((m) => !text || `${m.name} ${m.serial} ${m.place}`.toLowerCase().includes(text)) ?? [];
    const stop = async (id: string, why: string, words: string) => { const r = await step(() => api.stopMachine(place.id, id, why, words.trim()), { kind: 'done', title: 'Nobody may use it now', text: 'Put a note on the machine too.' }); if (r) setData(r); };
    return (
        <Screen under={place.name} title="Machines" message={message ?? told} busy={busy} again={again}>
            {b && <>
                <Panel><T look="title">{b.numbers.out > 0 ? `${b.numbers.out} out of use` : 'All machines can work'}</T><T>Broken or strange? Stop it. Everybody sees it at once.</T></Panel>
                <Tiles tiles={[{ area: 'centres', icon: Wrench, value: String(b.numbers.all), label: 'Machines' }, { area: 'support', icon: CircleOff, value: String(b.numbers.out), label: 'Out of use' }, { area: 'store', icon: CalendarClock, value: String(b.numbers.late), label: 'Service is late' }, { area: 'day', icon: CalendarClock, value: String(b.numbers.soon), label: 'In the next 30 days' }]} />
                <Card title="Which one?"><Field label="Name, number or room" value={find} onChangeText={setFind} />{list.slice(0, 40).map((m) => <One key={m.id} m={m} busy={working} onStop={(why, words) => void stop(m.id, why, words)} />)}{list.length === 0 && <T>Nothing like that here. New machines are added on the website.</T>}</Card>
            </>}
        </Screen>
    );
}
