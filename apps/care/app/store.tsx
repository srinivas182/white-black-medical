import { areas, ink, type Area } from '@bwm/design';
import { groupTitle, shopSorts, stockWords, type ShopLine, type ShopSort } from '@bwm/domain/shop';
import { Button, Chips, Field, Panel, Screen, T, Tiles, useLoad, useSession } from '@bwm/mobile';
import { ClipboardList, Package, PackageCheck, Search, Sparkles, Store as StoreIcon, Truck } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Image, Pressable, View } from 'react-native';
import { money } from '../patient-words';
import { useRefused, useWork } from '../work';

export function ProductRow({ p, go }: { p: ShopLine; go: () => void }) {
    const { api } = useSession();
    const uri = p.photo ? api.picture(p.photo) : undefined;
    return (
        <Pressable accessibilityRole="button" accessibilityLabel={`${p.name}, ${money(p.price)}`} onPress={go} style={({ pressed }) => [{ flexDirection: 'row', gap: 13, borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 11 }, pressed && { opacity: 0.6 }]}>
            {uri ? <Image source={{ uri }} style={{ width: 96, height: 96, borderRadius: 15 }} /> : <View style={{ width: 96, height: 96, borderRadius: 15, backgroundColor: areas.store.tint, alignItems: 'center', justifyContent: 'center' }}><Package size={34} color={areas.store.base} /></View>}
            <View style={{ flex: 1, gap: 2 }}><T look="head">{p.name}</T><T look="mute">{p.vendor.name}</T><T look="strong">{money(p.price)} <T look="mute">{p.unit}</T></T><T style={{ color: areas[(p.stock === 'here' ? 'money' : 'day') as Area].ink }}>{stockWords(p)}</T></View>
        </Pressable>
    );
}

export default function Store() {
    const { place } = useWork();
    const router = useRouter();
    const [typed, setTyped] = useState('');
    const [ask, setAsk] = useState({ find: '', group: '', here: false, sort: 'new' as ShopSort, page: 1 });
    const { data, message, busy, again } = useLoad((api) => api.store(place.id, ask), useRefused());
    const first = useRef(true);
    const change = (c: Partial<typeof ask>) => setAsk((a) => ({ ...a, page: 1, ...c }));
    // The first look is made by useLoad itself.
    // eslint-disable-next-line react-hooks/exhaustive-deps
    useEffect(() => { if (first.current) first.current = false; else void again(); }, [ask]);
    const n = data?.numbers;
    return (
        <Screen under={place.name} title="Store" message={message} busy={busy} again={again}>
            <Panel>
                <T look="title">What do you need?</T>
                <T>Every vendor and product was checked by us. You pay the vendor.</T>
                <Field label="Name, brand or use" value={typed} onChangeText={setTyped} onSubmitEditing={() => change({ find: typed.trim() })} returnKeyType="search" autoCorrect={false} autoComplete="off" placeholder="For example: gloves" />
                <Button icon={Search} label="Find" busy={busy} onPress={() => change({ find: typed.trim() })} />
            </Panel>
            <Button quiet icon={ClipboardList} label="Basket" onPress={() => router.push('/basket')} />
            <Button quiet icon={Truck} label="Orders" onPress={() => router.push('/orders')} />
            {n && !ask.find && !ask.group && <Tiles tiles={[
                { area: 'store', icon: Package, value: String(n.products), label: 'Products' }, { area: 'centres', icon: StoreIcon, value: String(n.vendors), label: 'Vendors', note: 'Checked' },
                { area: 'money', icon: PackageCheck, value: String(n.here), label: 'In stock' }, { area: 'control', icon: Sparkles, value: String(n.newest), label: 'New', note: 'Last 30 days' },
            ]} />}
            {data && data.groups.length > 0 && <Chips name="Group" options={{ '': 'All', ...Object.fromEntries(data.groups.map((g) => [g.key, `${groupTitle(g.key)} ${g.count}`])) }} value={ask.group} onChange={(group) => change({ group })} />}
            {data && <Chips name="Order" options={shopSorts} value={ask.sort} onChange={(sort) => change({ sort })} />}
            {data && <T look="head">{data.found} {data.found === 1 ? 'product' : 'products'}{ask.find ? ` for "${ask.find}"` : ''}</T>}
            {data?.products.map((p) => <ProductRow key={p.id} p={p} go={() => router.push({ pathname: '/product', params: { id: p.id } })} />)}
            {data && data.found === 0 && (ask.find || ask.group) ? <><T>Nothing found. Try a shorter word, or another name for it.</T><Button quiet label="Show everything" onPress={() => { setTyped(''); change({ find: '', group: '', here: false }); }} /></> : null}
            {data && data.pages > 1 && <View style={{ gap: 9 }}><T look="mute">Page {data.page} of {data.pages}</T>{data.page < data.pages && <Button quiet label="Next page" onPress={() => setAsk((a) => ({ ...a, page: a.page + 1 }))} />}{data.page > 1 && <Button quiet label="Page before" onPress={() => setAsk((a) => ({ ...a, page: a.page - 1 }))} />}</View>}
        </Screen>
    );
}
