import { say, t } from '@bwm/domain/words';
import { areas } from '@bwm/design';
import { shownCode, stateWords, type MyScript } from '@bwm/domain/script';
import { Button, Card, CodePicture, Panel, Screen, T, useLoad } from '@bwm/mobile';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

const day = (iso: string) => new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });

function One({ s }: { s: MyScript }) {
    const [open, setOpen] = useState(false);
    return (
        <Card title={s.items.map((i) => i.name).join(', ')} note={t`For ${s.who}, ${day(s.day)}, ${s.by}, ${s.centre}`}>
            <T look="strong">{say(stateWords[s.state])}</T>
            {s.items.map((i) => <View key={i.name} style={{ gap: 2 }}><T look="strong">{i.name}</T><T>{i.how}</T>{!!s.code && <T look="mute">{i.left === 0 ? t`All collected` : t`${i.left} ${i.unit} left, until ${day(i.until)}`}{i.last ? t`. Last time ${day(i.last)}` : ''}</T>}</View>)}
            {s.signed === 'practice' && <T look="strong">{t`Practice only. No pharmacy may use it.`}</T>}
            {!!s.code && (open ? (
                <View style={{ gap: 10, borderRadius: 22, backgroundColor: areas.money.tint, padding: 16 }}>
                    <CodePicture svg={s.picture} />
                    <T look="title" style={{ textAlign: 'center' }}>{shownCode(s.code)}</T>
                    <T style={{ textAlign: 'center' }}>{t`Show this and tell the birth date. ${s.signed === 'paper' ? t`Bring the paper with the signature too.` : t`You need no paper.`}`}</T>
                    {s.state === 'open' && <T style={{ textAlign: 'center' }}>{t`Go before ${day(s.present)}. After that you need a new one.`}</T>}
                    <Button quiet label={t`Hide the code`} onPress={() => setOpen(false)} />
                </View>
            ) : <Button label={t`Show the code`} onPress={() => setOpen(true)} />)}
        </Card>
    );
}

/** The codes for the pharmacy. */
export default function Scripts() {
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.myScripts());
    const now = data?.scripts.filter((s) => s.code) ?? [];
    const old = data?.scripts.filter((s) => !s.code) ?? [];
    return (
        <Screen under={t`For any pharmacy you like`} title={t`My prescriptions`} message={message} busy={busy} again={again}>
            {data && <Panel><T look="title">{now.length === 0 ? t`Nothing to collect` : now.length === 1 ? t`One prescription is open` : t`${now.length} prescriptions are open`}</T><T>{now.length === 0 ? t`A new prescription of your doctor stands here at once.` : t`You choose the pharmacy, also another one for the next time.`}</T></Panel>}
            {now.map((s) => <One key={s.id} s={s} />)}
            {old.length > 0 && <T look="head" style={{ fontSize: 21 }}>{t`Before`}</T>}
            {old.map((s) => <One key={s.id} s={s} />)}
            <View style={{ backgroundColor: areas.centres.tint, borderRadius: 20, padding: 15 }}><T>{t`Whoever has the code and the birth date can collect the medicine. Do not send it to people you do not know. We tell you each time a pharmacy uses it.`}</T></View>
            <Button quiet label={t`Health passport`} onPress={() => router.navigate('/passport')} />
        </Screen>
    );
}
