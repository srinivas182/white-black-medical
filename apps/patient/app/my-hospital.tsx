import { askOrder, askState, hospitalHead, hospitalTimes, nextPart, partLinks, partWords, timeWords, type HospitalPart, type PartLine } from '@bwm/domain/hospital-app';
import { say, t } from '@bwm/domain/words';
import { areas } from '@bwm/design';
import { Button, Card, IconBox, Panel, Screen, T, shortDay, useLoad } from '@bwm/mobile';
import { CalendarDays, FileText, HeartPulse, ListChecks, Luggage, Pill, ReceiptText, UserPlus, UtensilsCrossed, type LucideIcon } from '@bwm/mobile/icons';
import { useFocusEffect, useRouter, type Href } from 'expo-router';
import { useCallback, useState } from 'react';
import { Linking, Pressable, View } from 'react-native';

const icons: Record<HospitalPart, LucideIcon> = { stay: Luggage, operation: UtensilsCrossed, family: UserPlus, day: CalendarDays, medicines: Pill, costs: ReceiptText, home: HeartPulse, says: ListChecks, money: FileText };
const few = 3;

function Part({ p, first, open }: { p: PartLine; first: boolean; open: () => void }) {
    const w = partWords(p);
    const area = partLinks[p.key].area;
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={`${w.title}. ${w.text}`} onPress={open} style={{ flexDirection: 'row', alignItems: 'center', gap: 14, minHeight: 64, padding: 12, borderRadius: 20, borderWidth: first ? 2 : 0, borderColor: areas[area].base, backgroundColor: areas[area].tint }}>
            <IconBox icon={icons[p.key]} area={area} /><View style={{ flex: 1 }}><T look="head">{w.title}</T><T>{w.text}</T></View>
        </Pressable>
    );
}

/** Before, in and after the hospital: one page, and the one thing to do now on top. */
export default function MyHospital() {
    const { data, message, busy, again } = useLoad((a) => a.myHospital());
    const [all, setAll] = useState(false);
    const router = useRouter();
    useFocusEffect(useCallback(() => { void again(); }, [again]));
    const go = (p: PartLine) => router.navigate(partLinks[p.key].app as Href);
    const next = data && nextPart(data);
    const head = data && hospitalHead(data, shortDay);
    const place = data?.now === 'inside' ? data.here : data?.now === 'before' ? data.next : null;
    const asks = askOrder(data?.asks ?? []);
    return (
        <Screen under={t`Before, in and after`} title={t`My hospital`} message={message} busy={busy && !data} again={again}>
            {data && head && <Panel>
                {place && <T look="strong">{place.who ? t`For ${place.who}` : ''}{place.who ? '. ' : ''}{place.centre}</T>}
                <T look="title">{head.title}</T><T style={{ fontSize: 18 }}>{head.text}</T>
                {next && <Button icon={icons[next.key]} label={partWords(next).title} onPress={() => go(next)} />}
            </Panel>}
            {data && hospitalTimes.filter((w) => data.parts.some((p) => p.when === w)).map((w) => (
                <Card key={w} title={timeWords(w)} note={w === data.now ? t`You are here now` : undefined}><View style={{ gap: 10 }}>{data.parts.filter((p) => p.when === w).map((p) => <Part key={p.key} p={p} first={p === next} open={() => go(p)} />)}</View></Card>
            ))}
            {data && <Card title={t`My questions`} note={t`Everything that you asked, with the answers`}>
                {asks.length === 0 && <T>{t`You have not asked anything yet. In every part above there is a place for your question.`}</T>}
                {(all ? asks : asks.slice(0, few)).map((a) => <View key={a.id} style={{ gap: 6, borderWidth: 1.5, borderColor: '#dbe1ec', borderRadius: 18, padding: 14 }}>
                    <T look="strong">{askState(a)}</T><T look="head">{a.words}</T><T look="mute">{a.who ? `${t`For ${a.who}`}. ` : ''}{a.centre}, {shortDay(a.at.slice(0, 10))}</T>
                    {a.answer && <View style={{ gap: 4, borderRadius: 14, padding: 12, backgroundColor: areas.money.tint }}><T>{a.answer.words ?? t`You talked about it with a person.`}</T><T look="mute">{a.answer.by ? `${a.answer.by}, ` : ''}{shortDay(a.answer.at.slice(0, 10))}</T></View>}
                </View>)}
                {asks.length > few && !all && <Button quiet label={t`Show all ${asks.length} questions`} onPress={() => setAll(true)} />}
            </Card>}
            {data && data.emergency.length > 0 && data.now !== 'inside' && <Card title={t`Can it not wait?`} note={t`Do not write. Call now`}>{data.emergency.map((n) => <Button key={n.number} quiet label={`${say(n.title)} ${n.number}`} onPress={() => void Linking.openURL(`tel:${n.number}`)} />)}</Card>}
            {!data && message && <Button label={t`Try again`} onPress={() => void again()} />}
        </Screen>
    );
}
