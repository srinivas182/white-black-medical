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
    return <View accessible accessibilityRole="image" accessibilityLabel={`${left} of ${visits} visits left`} style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>{Array.from({ length: visits }, (_, i) => <View key={i} style={{ width: 22, height: 22, borderRadius: 11, borderWidth: 2, borderColor: c.base, backgroundColor: i < left ? c.base : '#fff' }} />)}</View>;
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
        const got = await step(work, { kind: 'done', title: 'It is waiting for you', text: 'When it is paid, you can use the visits. You can also pay at the desk.' });
        if (!got) return;
        setBuying(null);
        if (got.page) await Linking.openURL(got.page);
        await again();
    };
    const line = (p: MyPackage) => (
        <Card key={p.id} title={p.name} note={`For ${p.who}, ${p.centre}`}>
            <T look="strong">{packageStates[p.state]}</T>
            {['open', 'unpaid'].includes(p.state) && <><Dots left={p.left} visits={p.visits} /><T>{`${p.left} of ${p.visits} left, ${p.service}`}</T></>}
            {p.uses.map((u) => <T key={u.id} look="mute">{`Used on ${day(u.day)}, ${u.person}`}</T>)}
            {p.state === 'unpaid' && <Button icon={CreditCard} label={`Pay ${rands(p.toPay)}`} busy={working} onPress={() => void pay((a) => a.payPackage(p.link, p.id))} />}
            {p.state === 'open' && !!p.asked && <T look="strong">{`You asked for the rest on ${day(p.asked)}. ${p.centre} gives you ${rands(p.back)} back.`}</T>}
            {p.state === 'open' && !p.asked && (back === p.id ? <>
                <T>{`You get back ${rands(p.back)}. You do not have to say why.`}</T>
                <Button icon={Undo2} label="Yes, ask for it" busy={working} onPress={() => void step((a) => a.packageBack(p.link, p.id), { kind: 'done', title: 'The centre knows', text: 'It gives you the money for the visits that are left.' }).then((r) => { if (r) { setData(r); setBack(null); } })} />
                <Button quiet label="Keep it" onPress={() => setBack(null)} />
            </> : <Button quiet icon={Undo2} label="I want the rest back" onPress={() => setBack(p.id)} />)}
        </Card>
    );
    return (
        <Screen under="Use them when you need them" title="Visits paid ahead" message={told ?? message} busy={busy} again={again}>
            {data && <Panel area="money"><T look="title">{left === 0 ? 'No visits paid ahead' : `${left} ${left === 1 ? 'visit is' : 'visits are'} paid`}</T><T>They do not run out. What you do not use, you get back.</T></Panel>}
            {buying && (
                <Card title={`${buying.name} for ${buying.who}`} note={`${buying.centre}. ${buying.visits} times ${buying.service}, ${rands(buying.price)} each.`}>
                    {packagePoints.map((p) => <View key={p.title} accessible><T look="strong">{p.title}</T><T>{p.text}</T></View>)}
                    <T look="strong">{`You pay ${buying.centre} ${rands(buying.total)}, not us.`}</T>
                    <Chips name="Do you agree?" options={{ no: 'Not yet', yes: 'Yes, I have read it' }} value={agree} error={errors.agree} onChange={(a) => { setAgree(a); fixed('agree'); }} />
                    <Button icon={CreditCard} label="Buy it" busy={working} onPress={() => void pay((a) => a.buyPackage(buying.link, buying.id, { expected: buying.total, key, agree: agree === 'yes' }))} />
                    <Button quiet label="Back" onPress={() => setBuying(null)} />
                </Card>
            )}
            {data?.mine.map(line)}
            {!buying && !!data?.offers.length && <T look="head" style={{ fontSize: 21 }}>You can buy</T>}
            {!buying && data?.offers.map((o) => <Card key={o.link + o.id} title={o.name} note={`For ${o.who}, ${o.centre}`}><T look="title">{rands(o.total)}</T><Button quiet icon={Package} label={`Look at ${o.name}`} onPress={() => { setBuying(o); setKey(newKey()); setAgree('no'); }} /></Card>)}
            {data?.mine.length === 0 && data.offers.length === 0 && <T>Your centres do not offer this. You pay after each visit.</T>}
            <Button quiet label="My visits" onPress={() => router.replace('/visits')} />
        </Screen>
    );
}
