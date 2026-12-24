import { Field, Panel, Screen, T, useLoad } from '@bwm/mobile';
import { ink } from '@bwm/design';
import { useState } from 'react';
import { View } from 'react-native';
import { useWork } from '../work';

const money = (cents: number | null) => (cents === null ? 'Not set' : `R${String(Math.floor(cents / 100)).replace(/\B(?=(\d{3})+$)/g, ' ')}${cents % 100 ? `,${String(cents % 100).padStart(2, '0')}` : ''}`);

export default function Prices() {
    const { place, leave, askAgain } = useWork();
    const { data, message, busy, again } = useLoad((api) => api.prices(place.id), (e) => { if (e.needsSecondStep) askAgain(); else if (e.status === 404) leave(); else return false; return true; });
    const [find, setFind] = useState('');
    const found = data?.services.filter((s) => s.name.toLowerCase().includes(find.trim().toLowerCase())) ?? [];
    return (
        <Screen under={place.name} title="Prices" message={message} busy={busy} again={again}>
            {data && (
                <>
                    <Panel><T look="title">What does it cost?</T><T style={{ fontSize: 18 }}>Prices of today, VAT included. The owner changes them on the website.</T></Panel>
                    <Field label="Find a service" value={find} onChangeText={setFind} placeholder="For example: visit" />
                    {found.length === 0 && <T>{data.services.length ? 'Nothing found. Try another word.' : 'No services yet.'}</T>}
                    {found.map((s) => (
                        <View key={s.id} accessible style={{ borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 15, gap: 8 }}>
                            <View><T look="head">{s.name}</T><T look="mute">{s.minutes} minutes</T></View>
                            <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}><T>Cash</T><T look="head">{money(s.cash)}</T></View>
                            <View style={{ flexDirection: 'row', justifyContent: 'space-between' }}><T>Medical aid</T><T look="head">{money(s.medicalAid)}</T></View>
                        </View>
                    ))}
                </>
            )}
        </Screen>
    );
}
