import { isOpen, pickupStates, type CollectDay, type PickupRow, type PickupStep } from '@bwm/domain/collect';
import { Button, Card, Field, T, useSession } from '@bwm/mobile';
import { DoorOpen, MapPinned, Phone, Syringe } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useCallback, useState } from 'react';
import { Linking, View } from 'react-native';
import { useStep } from './step';

const box = { gap: 9, borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 18, padding: 13 } as const;

/** My visits of today. Null: this centre plans none, or there is no answer yet. */
export function useVisits(centre: string) {
    const { api } = useSession();
    const { step, told, working, errors } = useStep();
    const [page, setPage] = useState<CollectDay | null>(null);
    const again = useCallback(async () => { try { setPage((await api.collectToday(centre)).page); } catch { setPage(null); } }, [api, centre]);
    const go = async (visit: string, to: PickupStep, why = '') => { const r = await step(() => api.collectStep(centre, visit, to, why)); if (r) setPage(r.page); return r !== null && r !== undefined; };
    return { page, again, go, told, working, errors };
}

function Visit({ v, day, onDone }: { v: PickupRow; day: ReturnType<typeof useVisits>; onDone: () => void }) {
    const router = useRouter();
    const [ask, setAsk] = useState<'' | 'done' | 'cannot'>('');
    const [why, setWhy] = useState('');
    const go = async (to: PickupStep, words = '') => { if (await day.go(v.id, to, words)) { setAsk(''); onDone(); } };
    return (
        <View style={box}>
            <T look="head">{`${v.from} to ${v.until}`}</T><T look="strong">{`${v.patient}. ${isOpen(v) ? `${v.left} ${v.left === 1 ? 'tube' : 'tubes'}` : pickupStates[v.state]}`}</T><T>{v.address}</T>{v.careful !== '' && <T look="strong">{v.careful}</T>}
            {isOpen(v) && <>
                {v.state !== 'door' && <Button quiet icon={MapPinned} label="Show the way" about={`to ${v.patient}`} onPress={() => void Linking.openURL(`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(v.address)}`)} />}
                {v.phone && <Button quiet icon={Phone} label="Call" about={v.patient} onPress={() => void Linking.openURL(`tel:${v.phone}`)} />}
                {v.state === 'plan' && <Button label="I am on my way" about={`to ${v.patient}`} busy={day.working} onPress={() => void go('way')} />}
                {(v.state === 'plan' || v.state === 'way') && <Button quiet={v.state === 'plan'} icon={DoorOpen} label="I am at the door" about={`of ${v.patient}`} busy={day.working} onPress={() => void go('door')} />}
                {v.state === 'door' && ask === '' && <>
                    {v.left > 0 && <Button icon={Syringe} label="Take the samples" about={`of ${v.patient}`} onPress={() => router.push({ pathname: '/take', params: { patient: v.patientId } })} />}
                    <Button quiet={v.left > 0} label={v.left > 0 ? 'Done, some are missing' : 'It is done'} busy={day.working} onPress={() => { if (v.left > 0) setAsk('done'); else void go('done'); }} />
                    {v.left > 0 && <><Button quiet label="Nobody opens" busy={day.working} onPress={() => void go('away')} /><Button quiet label="The person says no" busy={day.working} onPress={() => void go('no')} /><Button quiet label="It does not work" onPress={() => setAsk('cannot')} /></>}
                </>}
                {ask !== '' && <><Field label={ask === 'done' ? 'Why are some tubes missing?' : 'Why does it not work?'} value={why} onChangeText={setWhy} maxLength={200} /><Button label="Write it down" busy={day.working} onPress={() => void go(ask, why.trim())} /><Button quiet label="Back" onPress={() => setAsk('')} /></>}
            </>}
        </View>
    );
}

export function Visits({ day, onDone }: { day: ReturnType<typeof useVisits>; onDone: () => void }) {
    if (!day.page?.visits.length) return null;
    return <Card title="Visits today" note="The patient gets a message when you say that you are on your way">{day.told && <T look="strong" accessibilityRole="alert">{`${day.told.title}. ${day.told.text}`}</T>}{day.page.visits.map((v) => <Visit key={`${v.id}${v.state}`} v={v} day={day} onDone={onDone} />)}</Card>;
}
