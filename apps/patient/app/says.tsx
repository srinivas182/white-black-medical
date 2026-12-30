import { ApiError, type Message } from '@bwm/api';
import { newKey } from '@bwm/domain/bill';
import { aboutWords, hards, hardWords, mySayState, sayLetters, saySubjects, type Hard, type SayAbout } from '@bwm/domain/family-says';
import { t } from '@bwm/domain/words';
import { Button, Card, Field, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check } from '@bwm/mobile/icons';
import { useState } from 'react';
import { View } from 'react-native';

function Pick<K extends string>({ label, options, value, onPick }: { label: string; options: [K, string][]; value: K | ''; onPick: (k: K) => void }) {
    return <View style={{ gap: 8 }} accessibilityLabel={label}><T look="strong">{label}</T>{options.map(([k, w]) => <Button key={k} quiet={value !== k} icon={value === k ? Check : undefined} label={w} onPress={() => onPick(k)} />)}</View>;
}
const spoken = (at: string) => `${Number(at.slice(8, 10))}.${Number(at.slice(5, 7))}.${at.slice(0, 4)}`;
const empty = () => ({ link: '', about: '' as SayAbout | '', hard: null as Hard | null, words: '', named: false, key: newKey() });

/** Tell us how it was: the same rules and words as on the website. */
export default function Says() {
    const { api, signOut } = useSession();
    const { data, setData, message, busy, again } = useLoad((a) => a.says());
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const [d, setD] = useState(empty);
    const places = data?.places ?? [];
    const link = d.link || (places.length === 1 ? places[0]!.link : '');
    const send = async () => {
        if (!link || !d.about || !d.hard || d.words.trim().length < 3) { setTold({ kind: 'stopped', title: t`Something is missing`, text: t`Choose what it was about and how it was, and write a few words.` }); return; }
        setWorking(true); setTold(null);
        try { setData(await api.sayTell({ link, about: d.about, hard: d.hard, words: d.words, named: d.named, key: d.key })); setD(empty()); setTold({ kind: 'done', title: t`Thank you for telling us`, text: t`Somebody at the centre reads it. The answer comes here.` }); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
        } finally { setWorking(false); }
    };
    return (
        <Screen under={t`Somebody at the centre reads it`} title={t`Tell us how it was`} message={told ?? message} busy={busy && !data} again={again}>
            <Panel><T>{t`Do you feel worse, or can it not wait? Do not write here. Call, or go to a person.`}</T></Panel>
            {data && (places.length === 0 ? <Card title={t`No centre asks here yet`}><T>{t`When your centre wants to hear how it was, you can write it here. Until then please tell it to a person there.`}</T></Card> : <Card title={t`How was it?`} note={t`Good or bad. Write as you talk, in any language`}>
                {places.length > 1 && <Pick label={t`Where was it?`} options={places.map((p) => [p.link, p.self ? p.centre : `${p.centre}, ${p.who}`])} value={link} onPick={(v) => setD({ ...d, link: v })} />}
                <Pick label={t`What is it about?`} options={(Object.keys(saySubjects) as SayAbout[]).map((k) => [k, aboutWords(k)])} value={d.about} onPick={(about) => setD({ ...d, about })} />
                <Pick label={t`How was it for you?`} options={hards.map((h) => [String(h), hardWords(h)])} value={d.hard === null ? '' : String(d.hard)} onPick={(h) => setD({ ...d, hard: Number(h) as Hard })} />
                <Field multiline label={t`Tell us in your own words`} value={d.words} onChangeText={(words) => setD({ ...d, words })} maxLength={sayLetters} />
                <Pick label={t`May we see your name?`} options={[['no', t`No, without my name`], ['yes', t`Yes, with my name`]]} value={d.named ? 'yes' : 'no'} onPick={(v) => setD({ ...d, named: v === 'yes' })} />
                <T look="mute">{t`Without a name the people at the centre do not see who wrote it. From your words somebody may still guess it. The answer comes here in both cases. Your care stays the same.`}</T>
                <Button label={t`Send it`} busy={working} onPress={() => void send()} /></Card>)}
            {data?.rows.map((r) => <Card key={r.id} title={aboutWords(r.about)} note={`${r.centre}, ${spoken(r.at)}`}><T look="strong">{mySayState(r.state)}</T><T>{r.words}</T>{r.answer && <><T look="strong">{t`The answer`}</T><T>{r.answer.words}</T></>}</Card>)}
        </Screen>
    );
}
