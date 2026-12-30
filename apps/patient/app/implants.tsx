import { implantCount } from '@bwm/domain/theatre-stock';
import { t } from '@bwm/domain/words';
import { Button, Card, Panel, Screen, shortDay, T, useLoad } from '@bwm/mobile';
import { useRouter } from 'expo-router';
import { View } from 'react-native';

/** What I carry in my body. The same words as on the website. */
export default function Implants() {
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.implants());
    const rows = data?.rows ?? [];
    return (
        <Screen under={t`From an operation`} title={t`What I carry in my body`} message={message} busy={busy && !data} again={again}>
            {!data && !busy && <Button label={t`Try again`} onPress={() => void again()} />}
            {data && <Panel><T look="title">{rows.length === 0 ? t`Nothing is written here` : implantCount(rows.reduce((n, r) => n + r.amount, 0))}</T><T>{rows.length === 0 ? t`When a hospital that works with us puts something into your body, you find it here after the doctor has signed. Older ones are not here: ask the hospital that operated.` : t`Show this page before an operation, before a picture with a magnet, and to every new doctor. Do not decide yourself what is safe with it.`}</T></Panel>}
            {rows.map((r) => <Card key={r.id} title={r.name} note={r.amount > 1 ? `${r.who}, ${t`${r.amount} pieces`}` : r.who}>
                {r.told && <View style={{ borderWidth: 2, borderColor: '#c81c37', backgroundColor: '#fff5f6', borderRadius: 18, padding: 14, gap: 4 }}><T look="strong">{t`The hospital has told you about this one.`}</T><T>{t`Have you not talked with a doctor yet? Then call the hospital today. Do nothing alone.`}</T></View>}
                {([[t`Where`, [r.place, r.side].filter(Boolean).join(', ')], [t`Batch`, r.batch], [t`Serial number`, r.serial], [t`Operation`, r.operation]] as [string, string][]).filter(([, v]) => v).map(([k, v]) => <View key={k}><T look="mute">{k}</T><T look="head">{v}</T></View>)}
                <T>{r.centre}, {r.surgeon}, {shortDay(r.day)} {r.day.slice(0, 4)}</T></Card>)}
            {data && <Button quiet label={t`Your emergency card`} onPress={() => router.navigate('/emergency')} />}
        </Screen>
    );
}
