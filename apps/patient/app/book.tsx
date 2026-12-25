import { ApiError, type Message, type MyVisitFile } from '@bwm/api';
import { areas, ink } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import { readIdNumber } from '@bwm/domain/id-number';
import { waitMinutes, type FreeNow } from '@bwm/domain/package';
import { addDays } from '@bwm/domain/visit';
import { Button, Card, CentreLogo, Chips, Choice, DayStrip, Field, idKinds, Panel, Screen, sexes, shortDay, T, useLoad, useSession } from '@bwm/mobile';
import { CalendarCheck, Radio, Stethoscope } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { rands } from '../rands';
import { Emergency } from '../parts';

interface Wish { service?: string; staff?: string; day?: string }

/** Books a visit, or moves one when a link and visit are given. */
export default function Book() {
    const { centre = '', link, visit } = useLocalSearchParams<{ centre: string; link?: string; visit?: string }>();
    return link && visit ? <Moving key={visit} link={link} visit={visit} /> : <Form key={centre} centre={centre} first={{}} />;
}

function Moving({ link, visit }: { link: string; visit: string }) {
    const { data, message, busy, again } = useLoad((a) => a.myVisit(link, visit));
    return data ? <Form centre={data.visit.centreId} old={data.visit} first={{ service: data.visit.serviceId }} /> : <Screen under="Your visit" title="Move a visit" message={message} busy={busy} again={again}>{null}</Screen>;
}

function Form({ centre, old, first }: { centre: string; old?: MyVisitFile; first: Wish }) {
    const { api, signOut } = useSession();
    const router = useRouter();
    const [wish, setWish] = useState(first);
    const { data: f, setData, message, busy, again } = useLoad((a) => a.myBooking(centre, { ...wish, visit: old?.id }));
    const [chosen, setWho] = useState('');
    const [picked, setPicked] = useState('');
    const [atOnce, setAtOnce] = useState<FreeNow | null>(null);
    const [slot, setSlot] = useState<{ time: string; staff: string } | null>(null);
    const [form, setForm] = useState({ key: newKey(), reason: '', id_kind: 'za', id_number: '', sex: '', payer: '', scheme: '', member: '', dependant: '', messages: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const c = areas.centres;
    const title = old ? 'Move a visit' : 'Book a visit';
    if (!f) return <Screen under="One moment" title={title} message={message} busy={busy} again={again}>{!busy && <Button quiet label="Back" onPress={() => router.replace('/places')} />}</Screen>;

    const who = chosen || (f.family.length === 1 ? f.family[0]!.id : '');
    const person = f.family.find((p) => p.id === who);
    const isNew = !old && !!person?.first;
    const day = f.days.some((d) => d.day === picked) ? picked : (f.days.find((d) => d.free > 0)?.day ?? f.days[0]?.day ?? '');
    const open = f.times[day] ?? [];
    const set = (now: Partial<typeof form>) => { setForm((x) => ({ ...x, ...now })); setErrors((e) => Object.fromEntries(Object.entries(e).filter(([k]) => !(k in now)))); };
    const load = async (change: Wish, keep: Message | null = null) => {
        const next = { ...wish, ...change };
        setWish(next); setSlot(null); setAtOnce(null); setTold(keep); setWorking(true);
        try { setData(await api.myBooking(centre, { ...next, visit: old?.id })); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
        } finally { setWorking(false); }
    };
    const save = async () => {
        if ((!atOnce && (!slot || !f.service)) || (!old && !who)) { setTold({ kind: 'stopped', title: 'Check one thing', text: !old && !who ? 'Choose who the visit is for.' : 'Choose a time first.' }); return; }
        setWorking(true); setTold(null); setErrors({});
        try {
            const when = atOnce ? { staff: atOnce.id, now: true } : { staff: slot!.staff, day, time: slot!.time };
            if (old) await api.moveMine(old.link, old.id, when);
            const made = old ?? await api.bookMine(centre, { ...(isNew ? form : { key: form.key, reason: form.reason }), ...when, service: atOnce?.service ?? f.service!, who });
            if (atOnce) { router.replace({ pathname: '/online', params: { link: made.link, id: made.id } }); return; }
            router.replace({ pathname: '/visit', params: { link: made.link, id: made.id, told: old ? 'moved' : 'booked' } });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut();
            // Somebody was faster: show what is free now, and keep the words on the screen.
            else if (e.status === 409) await load({ day: f.days[0]?.day }, e.shown);
            else { setErrors(e.fields); setTold(e.shown); }
        } finally { setWorking(false); }
    };
    return (
        <Screen under={`${f.centre.name}, ${f.centre.town}`} title={title} message={told ?? message}>
            <CentreLogo logo={f.centre.look?.logo} />
            <Emergency numbers={f.emergency} />
            {old ? <T style={{ fontSize: 18 }}>Now: {shortDay(old.day)}, {old.time} for {old.who}, with {old.staff}.</T> : (
                <>
                    <Chips name="Who is it for?" options={Object.fromEntries(f.family.map((p) => [p.id, p.name]))} value={who} onChange={setWho} />
                    {!!f.now?.length && <T look="strong">Free now, from home</T>}
                    {f.now?.map((n) => <Choice key={n.id} title={n.name} note={`${n.serviceName}, ${n.minutes} minutes, ${rands(n.price)}`} icon={Radio} area="money" on={atOnce?.id === n.id} onPress={() => { setTold(null); setSlot(null); setAtOnce(atOnce?.id === n.id ? null : n); }} />)}
                    <T look="strong">What for?</T>
                    {f.services.filter((s) => !f.service || s.id === f.service).map((s) => <Choice key={s.id} title={s.name} note={`${s.minutes} minutes`} icon={Stethoscope} area="centres" on={s.id === f.service} onPress={() => void load({ service: s.id === f.service ? '' : s.id })} />)}
                    {!!f.service && <T look="mute">Tap it again to choose something else.</T>}
                </>
            )}
            {!!f.service && !atOnce && f.people.length > 1 && <Chips name="With whom?" options={{ any: 'Who is free first', ...Object.fromEntries(f.people.map((p) => [p.id, p.name])) }} value={f.staff ?? 'any'} onChange={(k) => void load({ staff: k === 'any' ? '' : k })} />}
            {(!!f.service || !!atOnce) && (
                <>
                    {!atOnce && <><T look="strong">When?</T>
                    <DayStrip area="centres" on={day} days={f.days.map((d) => ({ ...d, off: d.free === 0, label: `${shortDay(d.day)}, ${d.free} free` }))} onDay={(d) => { setPicked(d); setSlot(null); }} onWeek={(by) => { const to = addDays(f.days[0]!.day, by); if (to <= f.last) void load({ day: to }); }} />
                    {open.length === 0 && <T>No free time in these days. Look at later days, or call {f.centre.phone}.</T>}
                    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
                        {open.map((t) => {
                            const on = slot?.time === t.time;
                            return <Pressable key={t.time} accessibilityRole="button" accessibilityLabel={t.time} accessibilityState={{ selected: on }} onPress={() => { setTold(null); setSlot({ time: t.time, staff: t.people[0]! }); }} style={({ pressed }) => [{ flexGrow: 1, flexBasis: '22%', minHeight: 48, borderRadius: 16, borderWidth: 2, borderColor: on ? c.base : ink.line, backgroundColor: on ? c.base : '#fff', alignItems: 'center', justifyContent: 'center' }, pressed && { opacity: 0.6 }]}><T look="head" style={{ color: on ? '#fff' : ink.text }}>{t.time}</T></Pressable>;
                        })}
                    </View></>}
                    {isNew && (
                        <Card title={`${person!.name.split(' ')[0]} is new here`} note="Only this once. The centre needs it for the file.">
                            <Chips name="Kind of ID" options={idKinds} value={form.id_kind} onChange={(k) => set({ id_kind: k, id_number: '' })} />
                            {form.id_kind !== 'none' && <Field big label={form.id_kind === 'za' ? 'ID number' : 'Passport number'} value={form.id_number} onChangeText={(v) => { const found = form.id_kind === 'za' ? readIdNumber(v) : null; set({ id_number: v, ...(found && { sex: found.sex }) }); }} error={errors.id_number} keyboardType={form.id_kind === 'za' ? 'number-pad' : 'default'} autoComplete="off" />}
                            <Chips name="Sex" options={sexes} value={form.sex} onChange={(k) => set({ sex: k })} error={errors.sex} />
                            <Chips name="Who pays?" options={{ cash: 'We pay ourselves', medical_aid: 'Medical aid' }} value={form.payer} onChange={(k) => set({ payer: k })} error={errors.payer} />
                            <Chips name="May the centre send reminders to your phone?" options={{ yes: 'Yes, send', no: 'No, do not' }} value={form.messages} onChange={(k) => set({ messages: k })} />
                            {form.payer === 'medical_aid' && (
                                <>
                                    <Field label="Name of the medical aid" value={form.scheme} onChangeText={(v) => set({ scheme: v })} error={errors.scheme} autoComplete="off" />
                                    <Field label="Member number" value={form.member} onChangeText={(v) => set({ member: v })} error={errors.member} autoComplete="off" />
                                    <Field label="Dependant code on the card" value={form.dependant} onChangeText={(v) => set({ dependant: v })} error={errors.dependant} keyboardType="number-pad" />
                                </>
                            )}
                        </Card>
                    )}
                    {!old && <Field label="Why do you come?" value={form.reason} onChangeText={(v) => set({ reason: v })} placeholder="The desk can read this" autoComplete="off" />}
                    <Panel>
                        <T look="title" accessibilityLiveRegion="polite">{atOnce ? 'Now' : slot ? `${shortDay(day)}, ${slot.time}` : 'Choose a time'}</T>
                        {atOnce && <T style={{ fontSize: 18 }}>{`With ${atOnce.name}, ${rands(atOnce.price)}. If nobody comes in ${waitMinutes} minutes, it ends and costs nothing.`}</T>}
                        {slot && <T style={{ fontSize: 18 }}>With {f.people.find((p) => p.id === slot.staff)?.name}</T>}
                        <Button icon={CalendarCheck} label={old ? 'Move my visit' : atOnce ? 'Go in now' : 'Book this visit'} busy={working} onPress={() => void save()} />
                        {!atOnce && <T>{f.changeHours ? `You can move or cancel until ${f.changeHours} hours before.` : 'You can move or cancel until it starts.'}</T>}
                    </Panel>
                </>
            )}
            <Button quiet label="Back" onPress={() => (old ? router.replace({ pathname: '/visit', params: { link: old.link, id: old.id } }) : router.replace('/places'))} />
        </Screen>
    );
}
