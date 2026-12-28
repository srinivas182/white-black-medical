import { callNow } from '@bwm/domain/place';
import { t } from '@bwm/domain/words';
import type { StoreLinks } from '@bwm/api';
import type { ReactNode } from 'react';
import { Linking, Platform } from 'react-native';
import { Download, Smartphone } from './icons';
import { Button, T } from './parts';
import { useSession } from './session';
import { Door } from './sign-in';

const storeOf = (s: StoreLinks) => (Platform.OS === 'ios' ? s.ios : s.android || s.ios);

/** HQ can say that an old app no longer works. Then this stands in place of everything, with the way to the new one. */
export function UpdateGate({ children }: { children: ReactNode }) {
    const { old } = useSession();
    if (!old) return children;
    const link = storeOf(old);
    return (
        <Door icon={Smartphone} title={t`Get the new app`} text={t`This one is too old and no longer works. Nothing is lost, everything is on our server.`} message={null}>
            {link ? <Button icon={Download} label={t`Open the store`} onPress={() => void Linking.openURL(link)} /> : <T>{t`Open the store on your phone and look for Black and White Medicals.`}</T>}
            <T look="mute">{t`Is it an emergency? Do not wait for the app. Call ${callNow()}.`}</T>
        </Door>
    );
}
