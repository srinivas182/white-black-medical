import { areas, ink, type Area } from '@bwm/design';
import { returnWords, stockWords } from '@bwm/domain/shop';
import { Button, Card, IconBox, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { ClipboardList, RotateCcw, ShieldCheck, Truck, Wrench, type LucideIcon } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { Image, Pressable, ScrollView, View } from 'react-native';
import { Amount } from '../buying';
import { day, money } from '../patient-words';
import { useStep } from '../step';
import { useRefused, useWork } from '../work';
import { ProductRow } from './store';

export default function Product() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <One key={id} id={id} />;
}

function One({ id }: { id: string }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.product(place.id, id), useRefused());
    const [at, setAt] = useState(0);
    const [amount, setAmount] = useState(1);
    const { told, working, step } = useStep();
    const p = data?.product;
    if (!p) return <Screen under={place.name} title="Product" message={message} busy={busy} again={again}><Button quiet label="Back to the store" onPress={() => router.navigate('/store')} /></Screen>;
    const rows: [LucideIcon, Area, string, string][] = [
        [Truck, 'money', stockWords(p), `Sent by ${p.vendor.name}, ${p.town}`], [RotateCcw, 'centres', 'Sending it back', returnWords(p)],
        ...(p.setup ? [[Wrench, 'control', 'Needs to be set up', 'The vendor installs it and shows your staff how it works.'] as [LucideIcon, Area, string, string]] : []),
        ...(p.warranty ? [[ShieldCheck, 'support', `Guarantee of ${p.warranty} months`, 'From the day it is delivered.'] as [LucideIcon, Area, string, string]] : []),
    ];
    return (
        <Screen under={p.vendor.name} title="Product" message={told ?? message} busy={busy} again={again}>
            {p.photos[at] && <Image source={{ uri: api.picture(p.photos[at]) }} accessibilityLabel={`${p.name}, photo ${at + 1}`} style={{ width: '100%', aspectRatio: 1.25, borderRadius: 24 }} />}
            {p.photos.length > 1 && <ScrollView horizontal contentContainerStyle={{ gap: 9 }}>{p.photos.map((src, i) => <Pressable key={src} accessibilityRole="button" accessibilityLabel={`Photo ${i + 1}`} onPress={() => setAt(i)}><Image source={{ uri: api.picture(src) }} style={{ width: 64, height: 64, borderRadius: 14, borderWidth: 2, borderColor: i === at ? ink.text : ink.line }} /></Pressable>)}</ScrollView>}
            <View style={{ gap: 4 }}>
                <T look="title">{p.name}</T>
                <T look="mute">{[p.brand, p.code && `code ${p.code}`, `number ${p.number}`].filter(Boolean).join(', ')}</T>
                <T look="title" style={{ fontSize: 34, lineHeight: 40 }}>{money(p.price)} <T>{p.unit}</T></T>
                <T look="mute">{p.vat === null ? 'This vendor charges no VAT.' : `With ${money(p.vat)} VAT inside. You pay the vendor, not us.`}</T>
            </View>
            <Card><View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 9 }}><Amount value={amount} least={1} name={p.name} onChange={setAmount} /><T look="head">{money(amount * p.price)}</T></View><Button icon={ClipboardList} label="Put in the basket" busy={working} onPress={() => void step(() => api.putInBasket(place.id, p.id, amount), { kind: 'done', title: 'It is in your basket', text: 'Go on looking, or open the basket.' })} /><Button quiet label="Open the basket" onPress={() => router.push('/basket')} /></Card>
            {rows.map(([icon, area, title, text]) => <View key={title} style={{ flexDirection: 'row', gap: 12 }}><IconBox icon={icon} area={area} /><View style={{ flex: 1 }}><T look="strong">{title}</T><T>{text}</T></View></View>)}
            <View style={{ backgroundColor: areas.money.tint, borderRadius: 22, padding: 15, gap: 4 }}><T look="head">{p.kind}</T>{p.licences.length === 0 ? <T>{`We looked at this product on ${day(p.checked)}. It needs no licence.`}</T> : p.licences.map((l) => <T key={l.title}>{`${l.title}, number ${l.number}, good until ${day(l.ends)}.`}</T>)}</View>
            <Card title="What it is"><T>{p.about}</T>{p.facts.map((f, i) => <View key={i} accessible style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', columnGap: 12 }}><T look="mute">{f.title}</T><T look="strong">{f.value}</T></View>)}</Card>
            {p.similar.length > 0 && <T look="head" style={{ fontSize: 21 }}>Similar products</T>}
            {p.similar.map((s) => <ProductRow key={s.id} p={s} go={() => router.push({ pathname: '/product', params: { id: s.id } })} />)}
            <Button quiet label="Back to the store" onPress={() => router.navigate('/store')} />
        </Screen>
    );
}
