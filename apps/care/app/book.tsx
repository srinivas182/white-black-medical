import { ApiError, type Message } from '@bwm/api';
import { areas, ink } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import { addDays } from '@bwm/domain/visit';
import { Button, Choice, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { CalendarCheck, Stethoscope, UserRound, Users } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { day as dayText } from '../patient-words';
import { DayStrip } from '../visit-parts';
import { useRefused, useWork } from '../work';

interface Wish { service?: string; person?: string; day?: string }

export default function Book() {
    const { patient = '', visit, service } = useLocalSearchParams<{ patient: string; visit?: string; service?: string }>();
    return <Form key={patient + (visit ?? '')} patient={patient} visit={visit} first={{ service }} />;
}

function Form({ patient, visit, first }: { patient: string; visit?: string; first: Wish }) {
    const { place } = useWork();
    const { api, signOut } = useSession();
    const router = useRouter();
    const refused = useRefused();
    const [wish, setWish] = useState(first);
    const { data: f, setData, message, busy, again } = useLoad((a) => a.visitForm(place.id, patient, { ...wish, visit }), refused);
    const [key] = useState(newKey);
    const [picked, setPicked] = useState('');
    const [slot, setSlot] = useState<{ time: string; person: string } | null>(null);
    const [reason, setReason] = useState('');
    const [why, setWhy] = useState('');
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const c = areas.control;

    const load = async (change: Wish, keep: Message | null = null) => {
        const next = { ...wish, ...change };
        setWish(next); setSlot(null); setTold(keep); setWorking(true);
        try { setData(await api.visitForm(place.id, patient, { ...next, visit })); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (!refused(e)) setTold(e.shown);
        } finally { setWorking(false); }
    };
    if (!f) return <Screen under={place.name} title="Book a visit" message={message} busy={busy} again={again}>{null}</Screen>;

    const day = f.days.some((d) => d.day === picked) ? picked : (f.days.find((d) => d.free > 0)?.day ?? f.days[0]?.day ?? '');
    const open = f.times[day] ?? [];
    const save = async () => {
        if (!slot || !f.service) { setTold({ kind: 'stopped', title: 'Check one thing', text: 'Choose a time first.' }); return; }
        setWorking(true); setTold(null);
        try {
            const body = { key, service: f.service, person: slot.person, day, time: slot.time, ...(visit ? { why } : { reason }) };
            const made = visit ? await api.moveVisit(place.id, visit, body) : await api.bookVisit(place.id, patient, body);
            router.replace({ pathname: '/visit', params: { id: made.visit.id, done: visit ? 'moved' : 'booked' } });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut();
            // Somebody was faster: show what is free now, and keep the words on the screen.
            else if (e.status === 409) await load({ day: f.days[0]?.day }, e.shown);
            else if (!refused(e)) setTold(e.shown);
        } finally { setWorking(false); }
    };
    return (
        <Screen under={place.name} title={visit ? 'Move a visit' : 'Book a visit'} message={told ?? message ?? (f.hasHours ? null : { kind: 'stopped', title: 'No working hours yet', text: 'The owner or practice manager sets them on the website: Diary, Hours and rooms.' })}>
            <View><T look="head" style={{ fontSize: 22 }}>{f.patient.name}</T><T look="mute">File {f.patient.number}</T></View>
            <T look="strong">What for?</T>
            {f.services.filter((s) => !f.service || s.id === f.service).map((s) => <Choice key={s.id} title={s.name} note={`${s.minutes} minutes`} icon={Stethoscope} area="control" on={s.id === f.service} onPress={() => void load({ service: s.id === f.service ? '' : s.id })} />)}
            {!!f.service && <T look="mute">Tap it again to choose something else.</T>}
            {!!f.service && f.people.length > 1 && (
                <>
                    <T look="strong">With whom?</T>
                    <Choice title="Who is free first" icon={Users} area="money" on={!f.person} onPress={() => void load({ person: '' })} />
                    {f.people.map((p) => <Choice key={p.id} title={p.name} icon={UserRound} area="centres" on={f.person === p.id} onPress={() => void load({ person: p.id })} />)}
                </>
            )}
            {!!f.service && (
                <>
                    <T look="strong">When?</T>
                    <DayStrip area="control" on={day} days={f.days.map((d) => ({ ...d, off: d.free === 0, label: `${dayText(d.day)}, ${d.free} free` }))} onDay={(d) => { setPicked(d); setSlot(null); }} onWeek={(by) => void load({ day: addDays(f.days[0]!.day, by) })} />
                    {open.length === 0 && <T>No free time in these days. Look at later days.</T>}
                    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                        {open.map((t) => {
                            const on = slot?.time === t.time;
                            return <Pressable key={t.time} accessibilityRole="button" accessibilityLabel={t.time} accessibilityState={{ selected: on }} onPress={() => { setTold(null); setSlot({ time: t.time, person: t.people[0]! }); }} style={({ pressed }) => [{ flexGrow: 1, flexBasis: '22%', minHeight: 48, borderRadius: 16, borderWidth: 2, borderColor: on ? c.base : ink.line, backgroundColor: on ? c.base : '#fff', alignItems: 'center', justifyContent: 'center' }, pressed && { opacity: 0.6 }]}><T look="head" style={{ color: on ? '#fff' : ink.text }}>{t.time}</T></Pressable>;
                        })}
                    </View>
                    {visit ? <Field label="Why is it moved?" value={why} onChangeText={setWhy} autoComplete="off" /> : <Field label="Why does the patient come?" value={reason} onChangeText={setReason} placeholder="You can leave this empty" autoComplete="off" />}
                    <Panel>
                        <T look="title" accessibilityLiveRegion="polite">{slot ? `${dayText(day)}, ${slot.time}` : 'Choose a time'}</T>
                        {slot && <T style={{ fontSize: 18 }}>With {f.people.find((p) => p.id === slot.person)?.name}</T>}
                        <Button icon={CalendarCheck} label={visit ? 'Move the visit' : 'Book this visit'} busy={working} onPress={() => void save()} />
                    </Panel>
                </>
            )}
            <Button quiet label="Back" onPress={() => (visit ? router.replace({ pathname: '/visit', params: { id: visit } }) : router.replace({ pathname: '/patient', params: { id: patient } }))} />
        </Screen>
    );
}
