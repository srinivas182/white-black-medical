import { newKey } from '@bwm/domain/bill';
import { endsFor, personWords, talkEnds, talkStates, type TalkEnd, type TalkFile } from '@bwm/domain/talk';
import { Button, Card, Chips, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { BadgeCheck, CheckCheck, NotebookPen, Send } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { day } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';

const when = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
export default function Talk() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <One key={id} id={id} />;
}

function One({ id }: { id: string }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.talk(place.id, id), useRefused());
    const { step, told, working, errors } = useStep();
    const [words, setWords] = useState('');
    const [advice, setAdvice] = useState('');
    const [end, setEnd] = useState<{ end: TalkEnd | ''; words: string }>({ end: '', words: '' });
    const [key, setKey] = useState(newKey);
    // Only the field that was sent shows what is wrong.
    const [last, setLast] = useState('');
    const t = data?.talk;
    const go = async (what: 'lines' | 'advice' | 'decline' | 'finish', said: Record<string, unknown>) => {
        setLast(what);
        const r = await step(() => api.talkStep(place.id, id, what, said));
        if (r) { setData(r); setKey(newKey()); setWords(''); setAdvice(''); }
    };
    const bad = (what: string) => (last === what ? errors.words : undefined);
    const ends = t ? endsFor(t.lines.some((l) => l.kind === 'advice')) : [];
    const picked = end.end || (ends.length === 1 ? ends[0]! : '');
    const outside = (f: TalkFile) => f.guests.some((g) => g.outside);
    return (
        <Screen under={place.name} title="Ask others" message={message ?? told} busy={busy} again={again}>
            {t && <>
                <Panel><T look="title">{t.mayAdvise && t.state === 'waits' ? `${t.by} asks you` : talkStates[t.state].title}</T><T>{`About ${t.patient}. Asked by ${t.by}, ${when(t.at)}`}</T></Panel>
                {t.late && <T look="strong" style={{ backgroundColor: '#fff1cf', borderRadius: 20, padding: 15 }}>Nobody has answered yet. Call, or ask one more doctor. Do not let the patient wait for this.</T>}
                <Card title="The question"><T style={{ fontSize: 18 }}>{t.question}</T>
                    {t.lines.map((l) => <View key={l.id} accessible style={{ borderRadius: 18, padding: 13, backgroundColor: l.kind === 'advice' ? '#e2f5ec' : l.mine ? '#e8ecff' : '#f1f4fa', borderWidth: l.kind === 'advice' ? 2 : 0, borderColor: '#0b7450' }}>{l.kind === 'advice' && <T look="head">Signed advice</T>}{!!l.words && <T>{l.words}</T>}{l.kind === 'photo' && <T look="strong">A photo. Open it on the website.</T>}<T look="mute">{`${l.mine ? 'You' : l.by}, ${when(l.at)}`}</T></View>)}
                    {t.mayWrite && <><Field label="Write" value={words} onChangeText={setWords} multiline maxLength={2000} error={bad('lines')} /><Button quiet icon={Send} label="Send" busy={working} onPress={() => void go('lines', { key, words })} /></>}
                </Card>
                {t.mayAdvise && <Card title="Your advice" note="Signed with your name. Nobody can change it afterwards."><Field label="Advice" value={advice} onChangeText={setAdvice} multiline maxLength={4000} error={bad('advice')} /><Button icon={BadgeCheck} label="Sign the advice" busy={working} onPress={() => void go('advice', { key, words: advice })} />{t.guests.some((g) => g.me && g.state === 'asked') && <Button quiet label="I cannot help here" busy={working} onPress={() => void go('decline', {})} />}</Card>}
                {t.mayEnd && <Card title="What do you do now?" note="It is your decision. Then it is finished."><Chips name="Choose" options={Object.fromEntries(ends.map((k) => [k, talkEnds[k].title])) as Record<TalkEnd, string>} value={picked} onChange={(k) => setEnd({ ...end, end: k })} error={last === 'finish' ? errors.end : undefined} /><Field label={picked === 'yes' ? 'In your words, if you want' : 'What you do, and why'} value={end.words} onChangeText={(w) => setEnd({ ...end, words: w })} multiline maxLength={1000} error={bad('finish')} /><Button quiet={ends.length === 1} icon={CheckCheck} label="Finish it" busy={working} onPress={() => void go('finish', { end: picked, words: end.words })} /></Card>}
                {t.end && <Card title={talkEnds[t.end.kind].title}>{!!t.end.words && <T>{t.end.words}</T>}<T look="mute">{`${t.end.by ?? ''}${t.end.at ? `, ${when(t.end.at)}` : ''}`}</T></Card>}
                <Card title="Who is asked">{t.guests.map((g) => <View key={g.id} accessible><T look="strong">{g.name}</T><T look="mute">{`${g.outside ? `${g.field}, ${g.number}. ` : ''}${g.state === 'advised' ? 'Gave advice' : g.state === 'declined' ? 'Cannot help' : g.state === 'stopped' ? 'Stopped' : g.outside && !g.opened ? 'Not opened yet' : 'Asked'}`}</T></View>)}{outside(t) && <T look="mute">{`They can read: ${personWords(t.shown)}${[t.shown.allergies && ', allergies', t.shown.medicines && ', medicines', t.shown.vitals && ', last values'].filter(Boolean).join('')}. Stop or a new link: on the website.`}</T>}</Card>
                <Button quiet icon={NotebookPen} label="Story of the patient" onPress={() => router.push({ pathname: '/story', params: { patient: t.patientId } })} />
            </>}
        </Screen>
    );
}
