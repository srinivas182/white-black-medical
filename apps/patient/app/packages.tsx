import { say as sayIt, t } from '@bwm/domain/words';
import { areas } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import { packagePoints, packageStates, type MyOffer, type MyPackage } from '@bwm/domain/package';
import { Button, Card, Chips, Panel, Screen, T, useLoad } from '@bwm/mobile';
import { CreditCard, Package, Undo2 } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { Linking, View } from 'react-native';
import { rands } from '../rands';
import { useStep, type Api } from '../step';

const day = (iso: string) => new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' });

/** One dot per visit: full means still there. */
function Dots({ left, visits }: { left: number; visits: number }) {
    const c = areas.money;
    return <View accessible accessibilityRole="image" accessibilityLabel={t`${left} of ${visits} visits left`} style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>{Array.from({ length: visits }, (_, i) => <View key={i} style={{ width: 22, height: 22, borderRadius: 11, borderWidth: 2, borderColor: c.base, backgroundColor: i < left ? c.base : '#fff' }} />)}</View>;
}

/** Visits that I paid ahead, at every centre. */
export default function Packages() {
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.myPackages());
    const { told, working, errors, step, fixed } = useStep();
    const [buying, setBuying] = useState<MyOffer | null>(null);
    const [key, setKey] = useState(newKey);
    const [agree, setAgree] = useState('no');
    const [back, setBack] = useState<string | null>(null);
    const left = (data?.mine ?? []).filter((p) => p.state === 'open').reduce((sum, p) => sum + p.left, 0);
    /** The page of the centre's own payment service opens in the browser. No card number comes into this app. */
    const pay = async (work: (a: Api) => Promise<{ page: string | null }>) => {
        const got = await step(work, { kind: 'done', title: t`It is waiting for you`, text: t`When it is paid, you can use the visits. You can also pay at the desk.` });
        if (!got) return;
        setBuying(null);
        if (got.page) await Linking.openURL(got.page);
        await again();
    };
    const line = (p: MyPackage) => (
        <Card key={p.id} title={p.name} note={t`For ${p.who}, ${p.centre}`}>
            <T look="strong">{sayIt(packageStates[p.state])}</T>
            {['open', 'unpaid'].includes(p.state) && <><Dots left={p.left} visits={p.visits} /><T>{t`${p.left} of ${p.visits} left, ${p.service}`}</T></>}
            {p.uses.map((u) => <T key={u.id} look="mute">{t`Used on ${day(u.day)}, ${u.person}`}</T>)}
            {p.state === 'unpaid' && <Button icon={CreditCard} label={t`Pay ${rands(p.toPay)}`} busy={working} onPress={() => void pay((a) => a.payPackage(p.link, p.id))} />}
            {p.state === 'open' && !!p.asked && <T look="strong">{t`You asked for the rest on ${day(p.asked)}. ${p.centre} gives you ${rands(p.back)} back.`}</T>}
            {p.state === 'open' && !p.asked && (back === p.id ? <>
                <T>{t`You get back ${rands(p.back)}. You do not have to say why.`}</T>
                <Button icon={Undo2} label={t`Yes, ask for it`} busy={working} onPress={() => void step((a) => a.packageBack(p.link, p.id), { kind: 'done', title: t`The centre knows`, text: t`It gives you the money for the visits that are left.` }).then((r) => { if (r) { setData(r); setBack(null); } })} />
                <Button quiet label={t`Keep it`} onPress={() => setBack(null)} />
            </> : <Button quiet icon={Undo2} label={t`I want the rest back`} onPress={() => setBack(p.id)} />)}
        </Card>
    );
    return (
        <Screen under={t`Use them when you need them`} title={t`Visits paid ahead`} message={told ?? message} busy={busy} again={again}>
            {data && <Panel area="money"><T look="title">{left === 0 ? t`No visits paid ahead` : t`${left} ${left === 1 ? t`visit is` : t`visits are`} paid`}</T><T>{t`They do not run out. What you do not use, you get back.`}</T></Panel>}
            {buying && (
                <Card title={t`${buying.name} for ${buying.who}`} note={t`${buying.centre}. ${buying.visits} times ${buying.service}, ${rands(buying.price)} each.`}>
                    {packagePoints.map((p) => <View key={p.title} accessible><T look="strong">{sayIt(p.title)}</T><T>{sayIt(p.text)}</T></View>)}
                    <T look="strong">{t`You pay ${buying.centre} ${rands(buying.total)}, not us.`}</T>
                    <Chips name={t`Do you agree?`} options={{ no: t`Not yet`, yes: t`Yes, I have read it` }} value={agree} error={errors.agree} onChange={(a) => { setAgree(a); fixed('agree'); }} />
                    <Button icon={CreditCard} label={t`Buy it`} busy={working} onPress={() => void pay((a) => a.buyPackage(buying.link, buying.id, { expected: buying.total, key, agree: agree === 'yes' }))} />
                    <Button quiet label={t`Back`} onPress={() => setBuying(null)} />
                </Card>
            )}
            {data?.mine.map(line)}
            {!buying && !!data?.offers.length && <T look="head" style={{ fontSize: 21 }}>{t`You can buy`}</T>}
            {!buying && data?.offers.map((o) => <Card key={o.link + o.id} title={o.name} note={t`For ${o.who}, ${o.centre}`}><T look="title">{rands(o.total)}</T><Button quiet icon={Package} label={t`Look at ${o.name}`} onPress={() => { setBuying(o); setKey(newKey()); setAgree('no'); }} /></Card>)}
            {data?.mine.length === 0 && data.offers.length === 0 && <T>{t`Your centres do not offer this. You pay after each visit.`}</T>}
            <Button quiet label={t`My visits`} onPress={() => router.replace('/visits')} />
        </Screen>
    );
}
