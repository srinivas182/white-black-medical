import { t } from '@bwm/domain/words';
import type { BookingPlace } from '@bwm/api';
import { Button, CentreLogo, Choice, Field, Panel, Screen, T, useLoad } from '@bwm/mobile';
import { Building2, Search, UserPlus } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';

export default function Places() {
    const [asked, setAsked] = useState('');
    return <Found key={asked} asked={asked} ask={setAsked} />;
}

function Found({ asked, ask }: { asked: string; ask: (text: string) => void }) {
    const router = useRouter();
    const [text, setText] = useState(asked);
    const { data, message, busy, again } = useLoad(async (api) => { const [found, family] = await Promise.all([api.bookingPlaces(asked), api.people()]); return { ...found, family: family.people }; });
    const row = (p: BookingPlace) => <Choice key={p.id} title={p.name} note={p.now ? t`${p.town}. A doctor is free now` : p.town} icon={Building2} picture={p.logo ? <CentreLogo small logo={p.logo} /> : undefined} area="centres" onPress={() => router.push({ pathname: '/book', params: { centre: p.id } })} />;
    return (
        <Screen under={t`Where do you want to go?`} title={t`Book a visit`} message={message} busy={busy} again={again}>
            {data && data.family.length === 0 && <Panel><T look="title">{t`First tell us who you are`}</T><T style={{ fontSize: 18 }}>{t`Name and birth date. It takes less than a minute.`}</T><Button icon={UserPlus} label={t`Start`} onPress={() => router.navigate('/add')} /></Panel>}
            {data && data.family.length > 0 && (
                <>
                    {!asked && data.mine.length > 0 && <><T look="head" style={{ fontSize: 21 }}>{t`Your centres`}</T>{data.mine.map(row)}</>}
                    <Field label={t`Name or town`} value={text} onChangeText={setText} onSubmitEditing={() => ask(text.trim())} returnKeyType="search" placeholder={t`For example: Soweto`} autoComplete="off" />
                    <Button quiet icon={Search} label={t`Find`} onPress={() => ask(text.trim())} />
                    {data.places.map(row)}
                    {data.places.length === 0 && <T>{t`Nothing found. Check the spelling, or try the town. Not every centre takes bookings here: you can always call yours.`}</T>}
                    {data.places.length === 20 && <T look="mute">{t`The first 20 are shown. Type more to find yours.`}</T>}
                </>
            )}
        </Screen>
    );
}
