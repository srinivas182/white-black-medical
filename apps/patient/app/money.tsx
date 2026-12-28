import { moneyHead, moneyStates, planDayWords, planWords, type MyPlan } from '@bwm/domain/patient-money';
import { say, t } from '@bwm/domain/words';
import { areas } from '@bwm/design';
import { Button, IconBox, Panel, Screen, T, Tiles, dayText, useLoad, useSession } from '@bwm/mobile';
import { Check, ChevronRight, Hourglass, MessageCircleQuestion, Wallet } from '@bwm/mobile/icons';
import { ApiError } from '@bwm/api';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import { rands } from '../rands';

/** Paying in parts: say yes, and see what is next. */
function Plan({ p, onDone }: { p: MyPlan; onDone: (plans: MyPlan[]) => void }) {
    const { api } = useSession();
    const [busy, setBusy] = useState(false);
    const [no, setNo] = useState('');
    const w = planWords(p, rands, dayText);
    const answer = async (yes: boolean) => { setBusy(true); setNo(''); try { onDone((await api.answerPayPlan(p.link, p.id, yes)).mine.plans ?? []); } catch (e) { if (!(e instanceof ApiError)) throw e; setNo(e.shown.text); } finally { setBusy(false); } };
    return (
        <Panel area="centres"><T look="title">{w.title}</T><T style={{ fontSize: 18 }}>{w.note}</T><T look="mute">{`${p.centre}, ${p.who}`}</T>
            {p.days.map((d) => <View key={d.due} accessible style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 12, backgroundColor: '#fff', borderRadius: 16, padding: 13 }}><View style={{ flex: 1 }}><T look="strong">{dayText(d.due)}</T><T look="mute">{planDayWords(d)}</T></View><T look="head">{rands(d.cents)}</T></View>)}
            {!!no && <T look="strong" accessibilityRole="alert">{no}</T>}
            {p.state === 'offered' && <><Button icon={Check} label={t`Yes, I pay in parts`} busy={busy} onPress={() => void answer(true)} /><Button quiet label={t`No, thank you`} onPress={() => void answer(false)} /></>}
            {p.state === 'broken' && !!p.phone && <Button label={t`Call ${p.phone}`} onPress={() => void Linking.openURL(`tel:${p.phone!.replace(/[^\d+]/g, '')}`).catch(() => undefined)} />}
        </Panel>
    );
}

/** All bills of the family: what to pay now, and where each claim is. */
export default function Money() {
    const { data, message, busy, again } = useLoad((api) => api.myMoney());
    const router = useRouter();
    const [plans, setPlans] = useState<MyPlan[] | null>(null);
    const rows = data?.mine.rows ?? [];
    const head = moneyHead(rows, rands);
    return (
        <Screen under={t`What you pay, and what the medical aid does`} title={t`My bills`} busy={busy} again={again} message={message}>
            {data && <>
                <Panel area="store"><T look="title">{rows.length ? head.title : t`No bills yet`}</T><T style={{ fontSize: 18 }}>{rows.length ? head.note : t`After a visit you see here what it cost and who pays.`}</T></Panel>
                {rows.length > 0 && <Tiles tiles={[{ area: 'store', icon: Wallet, value: String(rows.filter((r) => r.due > 0).length), label: t`To pay` }, { area: 'centres', icon: Hourglass, value: String(rows.filter((r) => ['prepare', 'back', 'way', 'with', 'rest', 'yes', 'no'].includes(r.state)).length), label: t`At the medical aid` }, { area: 'money', icon: Check, value: String(rows.filter((r) => ['paid', 'done'].includes(r.state)).length), label: t`Settled` }, { area: 'support', icon: MessageCircleQuestion, value: String(rows.filter((r) => r.asked).length), label: t`Questions open` }]} />}
                {(plans ?? data.mine.plans ?? []).map((p) => <Plan key={p.id} p={p} onDone={setPlans} />)}
                {rows.map((r) => { const s = moneyStates[r.state]; const amount = rands(r.due > 0 ? r.due : r.total); const mark = r.decide ? t`Read and decide` : r.answered ? t`Answer` : r.asked ? t`Asked` : ''; return (
                    <Pressable key={`${r.link}${r.id}`} accessibilityRole="button" accessibilityLabel={`${r.centre}, ${r.who}. ${say(s.title)}. ${amount}`} onPress={() => router.navigate({ pathname: '/bill', params: { link: r.link, id: r.id } })} style={{ flexDirection: 'row', alignItems: 'center', gap: 14, padding: 14, borderRadius: 24, backgroundColor: areas[s.area].tint }}>
                        <IconBox icon={r.due > 0 ? Wallet : s.step === 3 ? Check : Hourglass} area={s.area} />
                        <View style={{ flex: 1 }}><T look="head">{amount}</T><T look="strong">{say(s.title)}</T><T>{r.centre}</T>{!!mark && <T look="strong">{mark}</T>}<T look="mute">{`${r.who}, ${dayText(r.day)}`}</T></View>
                        <ChevronRight size={22} color={areas[s.area].base} />
                    </Pressable>); })}
                <T look="mute">{t`Bills of a child from 12 years on do not stand here. A bill says where somebody has been, and that is private.`}</T>
            </>}
            {!data && message && <Button label={t`Try again`} onPress={() => void again()} />}
        </Screen>
    );
}
