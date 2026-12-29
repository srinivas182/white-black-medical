import { leaves, lineWords, listHead, takes, type MyMedicineRow, type PatientLine } from '@bwm/domain/stay-medicines';
import { t } from '@bwm/domain/words';
import { Button, Card, Panel, Screen, T, shortDay, useLoad } from '@bwm/mobile';
import { useRouter } from 'expo-router';
import { View } from 'react-native';

const box = { gap: 8, borderWidth: 1.5, borderColor: '#dbe1ec', borderRadius: 18, padding: 14 } as const;
const Line = ({ l }: { l: PatientLine }) => <View style={{ ...box, ...(l.state === 'stopped' && { borderColor: '#c81c37' }) }}><T look="head">{l.name}</T><T look="strong">{lineWords(l.state)}</T>{!!l.how && <T style={{ fontSize: 18 }}>{l.how}</T>}<T>{l.state === 'stopped' ? t`Why not:` : t`What it is for:`} {l.for}</T></View>;

function One({ r }: { r: MyMedicineRow }) {
    const l = r.list;
    const head = listHead(l);
    return (
        <>
            <Panel>{!r.self && <T look="strong">{t`For ${r.who}`}</T>}<T look="title">{head.title}</T><T>{head.text}</T><T look="mute">{r.centre}. {t`Released by ${l.by}, ${shortDay(l.at.slice(0, 10))}, ${l.at.slice(11)}`}</T></Panel>
            {l.old && <Card title={t`The ward has changed something since.`}><T accessibilityRole="alert">{t`Ask your nurse which list counts now.`}</T></Card>}
            {takes(l).length > 0 && <Card title={l.kind === 'home' ? t`Take these` : t`What you get now`}>{takes(l).map((x) => <Line key={x.name} l={x} />)}</Card>}
            {leaves(l).length > 0 && <Card title={t`Do not take these any more`} note={t`Also when some are left at home`}>{leaves(l).map((x) => <Line key={x.name} l={x} />)}</Card>}
            <Card title={t`Something does not fit?`}><T>{l.kind === 'home' ? t`Ask before you leave, or call the hospital. Do not stop or change a medicine alone.` : t`Ask your nurse or the pharmacist. Tell them also what you take from a shop or a healer.`}</T><T>{t`This list is not a prescription.`}</T></Card>
        </>
    );
}

/** The medicines of a stay, as a person of the hospital has written them: the same rules and words as on the website. */
export default function StayMedicines() {
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.myStayMedicines());
    return (
        <Screen under={t`Your stay`} title={t`My medicines from the hospital`} message={message} busy={busy && !data} again={again}>
            {!data && !busy && <Button label={t`Try again`} onPress={() => void again()} />}
            {data?.rows.map((r) => <One key={r.id} r={r} />)}
            {data?.rows.length === 0 && <Card title={t`No list yet`}><T>{t`When you are in a hospital that works with us, the ward or the pharmacist can write here what you get, and what you take at home. For that you need a code from the hospital once.`}</T></Card>}
            {data && <Button quiet label={t`Your stay`} onPress={() => router.navigate('/stay')} />}
        </Screen>
    );
}
