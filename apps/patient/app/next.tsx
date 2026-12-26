import { say as sayIt, t } from '@bwm/domain/words';
import { myStateWords } from '@bwm/domain/programmes';
import { Button, Card, Panel, Screen, T, dayText, useLoad } from '@bwm/mobile';
import { CalendarPlus } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { View } from 'react-native';

/** What comes next in a care programme, without a word of blame. */
export default function Next() {
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.myCare());
    const plans = data?.plans ?? [];
    const next = plans.flatMap((p) => p.steps.filter((s) => s.state !== 'done').map((s) => ({ p, s }))).sort((a, b) => a.s.day.localeCompare(b.s.day))[0];
    const book = (centre: string) => router.navigate({ pathname: '/book', params: { centre } });
    return (
        <Screen under={t`Your care, step by step`} title={t`What comes next`} message={message} busy={busy} again={again}>
            {data && <Panel area="support"><T look="title">{next ? `${next.s.title}, ${next.p.who}` : t`Nothing is planned here`}</T><T style={{ fontSize: 18 }}>{next ? (next.p.booked ? t`You have a visit on ${dayText(next.p.booked)}.` : next.s.state === 'ahead' ? t`Around ${dayText(next.s.day)}.` : t`It is time now. Come when it suits you.`) : t`When your centre plans regular visits with you, they stand here.`}</T>{next && !next.p.booked && <Button icon={CalendarPlus} label={t`Book a visit`} onPress={() => book(next.p.centreId)} />}</Panel>}
            {plans.map((p) => (
                <Card key={p.id} title={`${p.title}, ${p.who}`} note={`${p.centre}${p.all === null ? '' : t`. ${p.done} of ${p.all} done`}`}>
                    {p.steps.map((s) => <View key={s.id} accessible style={{ borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 }}><T look="head">{s.title}</T><T look="mute">{s.state === 'done' ? t`Done on ${dayText(s.day)}` : t`${sayIt(myStateWords(s.state))}, around ${dayText(s.day)}`}</T></View>)}
                    {p.booked && <T look="strong">{t`Your visit: ${dayText(p.booked)}`}</T>}
                </Card>
            ))}
            {data && <T look="mute">{t`These days come from your centre. If you feel unwell, do not wait for them: call your doctor.`}</T>}
        </Screen>
    );
}
