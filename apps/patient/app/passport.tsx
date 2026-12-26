import { say as sayIt, t } from '@bwm/domain/words';
import { ApiError, type Message } from '@bwm/api';
import { areas, ink } from '@bwm/design';
import { byMonth, entryKinds, missingWords, paperKinds, setsOf, type Entry, type EntryKind, type PaperKind, type PassportPage } from '@bwm/domain/passport';
import { numberText, trendFrom, trendOf, trends } from '@bwm/domain/vitals';
import { Button, Card, Chips, AskedBar, Field, Panel, Screen, StoryLine, T, Tiles, Trend, useLoad, useSession } from '@bwm/mobile';
import { Camera, Check, FileText, KeyRound, ScrollText, Pill, Plus, ShieldAlert, Stethoscope, Trash2 } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Image, View } from 'react-native';
import { DateBoxes, dmy, iso } from '../parts';
import { addPhoto, takePhoto, type Photo } from '../photo';

const day = (at: string) => new Date(`${at.slice(0, 10)}T12:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const today = () => new Date().toLocaleDateString('en-CA');
/** Null: it worked. */
type Send = (work: () => Promise<PassportPage>, done: Message) => Promise<Record<string, string> | null>;

export default function Passport() {
    const [who, setWho] = useState<string | undefined>();
    return <Story key={who ?? ''} who={who} choose={setWho} />;
}

function MedicineForm({ who, send, busy, onBack }: { who: string; send: Send; busy: boolean; onBack: () => void }) {
    const { api } = useSession();
    const [f, setF] = useState({ name: '', how: '', from: '', d: '', m: '', y: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (change: Partial<typeof f>) => { setF((o) => ({ ...o, ...change })); setErrors({}); };
    const save = async () => { const wrong = await send(() => api.addRecord({ who, kind: 'medicine', name: f.name, how: f.how, from: f.from, since: iso(f) }), { kind: 'done', title: t`Written down`, text: t`Only you see it. Show it to your doctor.` }); if (wrong) setErrors(wrong); else onBack(); };
    return (
        <Card title={t`Add a medicine`}>
            <Field label={t`Name on the box`} value={f.name} onChangeText={(name) => set({ name })} error={errors.name} maxLength={80} placeholder={t`Metformin 500 mg`} autoComplete="off" />
            <Field label={t`How much, and when?`} value={f.how} onChangeText={(how) => set({ how })} error={errors.how} maxLength={120} placeholder={t`1 in the morning`} autoComplete="off" />
            <Field label={t`Who gave it?`} value={f.from} onChangeText={(from) => set({ from })} error={errors.from} maxLength={80} placeholder={t`Doctor, pharmacy, healer`} autoComplete="off" />
            <DateBoxes label={t`Since when? You can leave this empty`} value={f} onChange={set} error={errors.since} />
            <Button icon={Check} label={t`Save this medicine`} busy={busy} onPress={() => void save()} />
            <Button quiet label={t`Back`} onPress={onBack} />
        </Card>
    );
}

function AllergyForm({ who, send, busy, onBack }: { who: string; send: Send; busy: boolean; onBack: () => void }) {
    const { api } = useSession();
    const [f, setF] = useState({ name: '', what: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const save = async () => { const wrong = await send(() => api.addRecord({ who, kind: 'allergy', ...f }), { kind: 'done', title: t`Written down`, text: t`Only you see it. Tell every doctor.` }); if (wrong) setErrors(wrong); else onBack(); };
    return (
        <Card title={t`Add an allergy`}>
            <Field label={t`What must you not get?`} value={f.name} onChangeText={(name) => { setF((o) => ({ ...o, name })); setErrors({}); }} error={errors.name} maxLength={80} placeholder={t`Penicillin, nuts`} autoComplete="off" />
            <Field label={t`What happens then?`} value={f.what} onChangeText={(what) => setF((o) => ({ ...o, what }))} error={errors.what} maxLength={200} placeholder={t`Red skin, hard to breathe`} autoComplete="off" />
            <Button icon={Check} label={t`Save this allergy`} busy={busy} onPress={() => void save()} />
            <Button quiet label={t`Back`} onPress={onBack} />
        </Card>
    );
}

function PaperForm({ who, send, busy, onBack }: { who: string; send: Send; busy: boolean; onBack: () => void }) {
    const { api } = useSession();
    const [photo, setPhoto] = useState<Photo | null>(null);
    const [f, setF] = useState({ title: '', kind: 'result' as PaperKind, ...dmy(today()) });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const take = async (from: 'camera' | 'album') => {
        setErrors({});
        try {
            const found = await takePhoto(from);
            if (found === 'no') setErrors({ picture: t`The camera is closed for this app. Open it in the settings of your phone, or choose a photo.` }); else if (found) setPhoto(found);
        } catch { setErrors({ picture: t`This photo cannot be opened. Take it again.` }); }
    };
    const save = async () => {
        if (!photo) { setErrors({ picture: t`Take or choose a photo first.` }); return; }
        const wrong = await send(async () => {
            const form = new FormData();
            for (const [k, v] of Object.entries({ who, kind: f.kind, title: f.title, day: iso(f) })) form.append(k, v);
            await addPhoto(form, photo);
            return api.addPaper(form);
        }, { kind: 'done', title: t`Your paper is safe`, text: t`Locked, and only for you. Keep the real paper too.` });
        if (wrong) setErrors(wrong); else onBack();
    };
    return (
        <Card title={t`Add a paper`} note={t`A photo of a result, letter, prescription or card.`}>
            {photo && <Image source={{ uri: photo.uri }} accessibilityLabel={t`Your photo`} style={{ width: '100%', aspectRatio: photo.wide / photo.high, maxHeight: 340, borderRadius: 18 }} resizeMode="contain" />}
            <Button quiet={!!photo} icon={Camera} label={photo ? t`Take another photo` : t`Take a photo`} onPress={() => void take('camera')} />
            <Button quiet label={t`Choose from my photos`} onPress={() => void take('album')} />
            {errors.picture && <T look="strong" accessibilityRole="alert" style={{ color: '#c81c37' }}>{errors.picture}</T>}
            <Chips name={t`What is it?`} options={Object.fromEntries(Object.entries(paperKinds).map(([k, v]) => [k, sayIt(v)])) as Record<PaperKind, string>} value={f.kind} onChange={(kind) => setF((o) => ({ ...o, kind }))} />
            <Field label={t`Short name`} value={f.title} onChangeText={(title) => { setF((o) => ({ ...o, title })); setErrors({}); }} error={errors.title} maxLength={80} placeholder={t`Blood test`} autoComplete="off" />
            <DateBoxes label={t`Day on the paper`} value={f} onChange={(c) => setF((o) => ({ ...o, ...c }))} error={errors.day} />
            <T look="mute">{t`Locked, and only you can open it. We take out the place where the photo was taken.`}</T>
            <Button icon={Check} label={t`Save this paper`} busy={busy} onPress={() => void save()} />
            <Button quiet label={t`Back`} onPress={onBack} />
        </Card>
    );
}

/** Two taps for what cannot be undone. */
function Remove({ name, busy, onYes }: { name: string; busy: boolean; onYes: () => void }) {
    const [sure, setSure] = useState(false);
    if (!sure) return <Button quiet icon={Trash2} label={t`Delete ${name}`} onPress={() => setSure(true)} />;
    return <><Button icon={Trash2} label={t`Yes, delete ${name}`} busy={busy} onPress={onYes} /><Button quiet label={t`Keep it`} onPress={() => setSure(false)} /></>;
}

function Line({ e, who, send, busy }: { e: Entry; who: string; send: Send; busy: boolean }) {
    const { api } = useSession();
    const router = useRouter();
    return (
        <StoryLine e={e} mine paper={() => api.paper(e.id)}>
            {e.visit && <Button quiet label={t`Open the visit of ${day(e.at)}`} onPress={() => router.push({ pathname: '/visit', params: { link: e.visit!.link, id: e.visit!.id } })} />}
            {e.kind === 'paper' && <Remove name={e.title} busy={busy} onYes={() => void send(() => api.removePaper(e.id, who), { kind: 'done', title: t`Deleted`, text: t`The photo is gone for good.` })} />}
        </StoryLine>
    );
}

function Story({ who, choose }: { who?: string; choose: (who: string) => void }) {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data: page, setData, message, busy, again } = useLoad((a) => a.passport(who));
    const [form, setForm] = useState<'none' | 'medicine' | 'allergy' | 'paper'>('none');
    const [only, setOnly] = useState<EntryKind | 'all'>('all');
    const [picked, setPicked] = useState('pressure');
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const send: Send = async (work, done) => {
        setWorking(true); setTold(null);
        try { setData(await work()); setTold(done); return null; } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
            return Object.keys(e.fields).length ? e.fields : { other: e.shown.text };
        } finally { setWorking(false); }
    };
    if (!page) return <Screen under={t`Your story, in one place`} title={t`Health passport`} message={message} busy={busy} again={again}>{!busy && <Button label={t`Try again`} onPress={() => void again()} />}</Screen>;
    const p = page.person;
    if (!p) return <Screen under={t`First step`} title={t`Health passport`}><Panel><T look="title">{t`First tell us who you are`}</T><T>{t`Name and birth date. It takes less than a minute.`}</T><Button icon={Plus} label={t`Start`} onPress={() => router.navigate('/add')} /></Panel></Screen>;
    const { entries, medicines, allergies } = page;
    const now = medicines.filter((m) => !m.ended);
    const sets = setsOf(entries);
    const drawable = Object.entries(trends).filter(([, t]) => trendOf(sets, t.keys).labels.length > 1);
    const shown = drawable.find(([k]) => k === picked) ?? drawable[0];
    const trend = shown && trendOf(sets, shown[1].keys);
    const kinds = (Object.keys(entryKinds) as EntryKind[]).filter((k) => entries.some((e) => e.kind === k));
    const back = () => setForm('none');
    const open = (next: typeof form) => { setTold(null); setForm(next); };
    return (
        <Screen under={t`Your story, in one place`} title={t`Health passport`} message={told ?? message} busy={busy} again={again}>
            {!!page.asked && <AskedBar n={page.asked} />}
            {page.family.length > 1 && <Chips name={t`Whose passport?`} options={Object.fromEntries(page.family.map((f) => [f.id, f.name]))} value={p.id} onChange={choose} />}
            <Panel>
                <T look="title">{p.name}</T>
                <T style={{ fontSize: 18 }}>{entries.length === 0 ? t`Nothing here yet. Start with your medicines.` : t`${entries.length} ${entries.length === 1 ? t`line` : t`lines`}, with who wrote each one.`}</T>
                {form === 'none' && <Button icon={Camera} label={t`Add a paper`} onPress={() => open('paper')} />}
                {form === 'none' && <Button quiet icon={ScrollText} label={t`My prescriptions`} onPress={() => router.push('/scripts')} />}
                {form === 'none' && <Button quiet icon={KeyRound} label={t`Share with a doctor`} onPress={() => router.push('/share')} />}
            </Panel>
            {form === 'paper' && <PaperForm who={p.id} send={send} busy={working} onBack={back} />}
            {form === 'medicine' && <MedicineForm who={p.id} send={send} busy={working} onBack={back} />}
            {form === 'allergy' && <AllergyForm who={p.id} send={send} busy={working} onBack={back} />}
            <Tiles tiles={[
                { area: 'money', icon: Pill, value: String(now.length), label: t`Medicines`, note: now.length ? t`Taken now` : t`None written` },
                { area: 'store', icon: ShieldAlert, value: String(allergies.length), label: t`Allergies`, note: allergies.length ? t`Tell every doctor` : t`None written` },
                { area: 'centres', icon: Stethoscope, value: String(entries.filter((e) => e.kind === 'visit').length), label: t`Visits`, note: `${page.centres.length} ${page.centres.length === 1 ? t`centre` : t`centres`}` },
                { area: 'control', icon: FileText, value: String(page.papers), label: t`Papers`, note: t`Up to ${page.room} fit` },
            ]} />
            <Card title={t`Allergies`} note={t`What you must not get`}>
                {allergies.length === 0 && <T>{t`Nothing written down. That does not mean that there are none.`}</T>}
                {allergies.map((a) => <View key={a.id} style={{ gap: 8, borderRadius: 18, backgroundColor: '#fde7ea', padding: 13 }}><T look="head">{a.name}</T>{!!a.what && <T>{a.what}</T>}<Remove name={a.name} busy={working} onYes={() => void send(() => api.removeRecord(a.id, p.id), { kind: 'done', title: t`Deleted`, text: t`It is gone for good.` })} /></View>)}
                {form === 'none' && <Button quiet icon={Plus} label={t`Add an allergy`} onPress={() => open('allergy')} />}
            </Card>
            <Card title={t`Medicines`} note={t`From all doctors, in your words`}>
                {medicines.length === 0 && <T>{t`Nothing written down. Look at the boxes at home and type them here.`}</T>}
                {[...now, ...medicines.filter((m) => m.ended)].map((m) => (
                    <View key={m.id} style={{ gap: 8, borderRadius: 18, borderWidth: 1.5, borderColor: ink.line, backgroundColor: m.ended ? '#f1f4fa' : '#fff', padding: 13 }}>
                        <T look="head">{m.name}</T><T>{[m.how, m.since && t`since ${day(m.since)}`, m.from && t`from ${m.from}`].filter(Boolean).join(', ')}</T>{m.ended && <T look="mute">{t`Stopped on ${day(m.ended)}`}</T>}
                        <Button quiet label={m.ended ? t`I take ${m.name} again` : t`I stopped ${m.name}`} busy={working} onPress={() => void send(() => api.stopMedicine(m.id, p.id, !m.ended), m.ended ? { kind: 'done', title: t`Back on the list`, text: t`It counts as taken now.` } : { kind: 'done', title: t`Marked as stopped`, text: t`Did no doctor tell you to stop? Ask one, or a pharmacist.` })} />
                        <Remove name={m.name} busy={working} onYes={() => void send(() => api.removeRecord(m.id, p.id), { kind: 'done', title: t`Deleted`, text: t`It is gone for good.` })} />
                    </View>
                ))}
                {form === 'none' && <Button quiet icon={Plus} label={t`Add a medicine`} onPress={() => open('medicine')} />}
                {medicines.length > 0 && <T look="mute">{t`We do not check if medicines fit together. Show this list to your doctor or pharmacist.`}</T>}
            </Card>
            {shown && trend && (
                <Card title={t`Over time`} note={t`${shown[1].unit}, from all your centres. Ask your doctor what it means for you.`}>
                    <Chips name={t`What to draw`} options={Object.fromEntries(drawable.map(([k, t]) => [k, t.title]))} value={shown[0]} onChange={setPicked} />
                    <Trend key={shown[0] + trend.labels.length} labels={trend.labels} lines={trend.lines} names={shown[1].keys.length > 1 ? [t`Upper`, t`Lower`] : [shown[1].title]} from={trendFrom(trend.lines)} format={numberText} />
                </Card>
            )}
            <T look="head" style={{ fontSize: 21 }}>{t`Your story`}</T>
            {kinds.length > 1 && <Chips name={t`Show`} options={{ all: t`All`, ...Object.fromEntries(kinds.map((k) => [k, sayIt(entryKinds[k])])) }} value={only} onChange={(k) => setOnly(k as EntryKind | 'all')} />}
            {byMonth(entries.filter((e) => only === 'all' || e.kind === only)).map((m) => <View key={m.month} style={{ gap: 10 }}><T look="strong">{m.month}</T>{m.entries.map((e) => <Line key={e.id} e={e} who={p.id} send={send} busy={working} />)}</View>)}
            <View style={{ backgroundColor: areas.centres.tint, borderRadius: 20, padding: 15 }}><T>{t`${missingWords(page)} A centre sees something of it only when you share it.`}</T></View>
            {!p.private && <Button quiet icon={KeyRound} label={t`I have a code from my centre`} onPress={() => router.navigate({ pathname: '/visits', params: { code: '1' } })} />}
        </Screen>
    );
}
