import { ApiError, type Message } from '@bwm/api';
import { ink } from '@bwm/design';
import { t } from '@bwm/domain/words';
import { useEffect, useState } from 'react';
import { Pressable, View } from 'react-native';
import { Languages } from './icons';
import { Notice, T } from './parts';
import { useSession } from './session';

/** Each language in its own words, so somebody who reads no English finds it. */
export function LanguageChoice() {
    const { words } = useSession();
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(false);
    const ask = words?.ask;
    useEffect(() => { void ask?.(); }, [ask]);
    if (!words?.list || words.list.choices.length < 2) return null;
    const pick = async (lang: string) => {
        setBusy(true); setMessage(null);
        try { await words.choose(lang); } catch (e) { if (!(e instanceof ApiError)) throw e; setMessage(e.shown); } finally { setBusy(false); }
    };
    return (
        <View style={{ gap: 9 }}>
            <Notice message={message} />
            <View accessibilityLabel={t`Language`} style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 8 }}>
                <Languages size={22} color={ink.text} />
                {words.list.choices.map(({ key, title }) => {
                    const on = words.lang === key;
                    return <Pressable key={key} accessibilityRole="button" accessibilityLabel={title} accessibilityLanguage={key} accessibilityState={{ selected: on, disabled: busy }} disabled={busy} onPress={() => void pick(key)} style={{ minHeight: 48, justifyContent: 'center', borderRadius: 24, borderWidth: 2, paddingHorizontal: 17, borderColor: on ? ink.text : ink.line, backgroundColor: on ? ink.text : '#fff' }}><T look="strong" style={{ color: on ? '#fff' : ink.text }}>{title}</T></Pressable>;
                })}
            </View>
            {words.lang !== 'en' && <T look="mute">{words.list.test ? t`These words are a first try. Nobody has checked them yet, so they are only here for tests.` : t`Some words are still in English.`}</T>}
        </View>
    );
}
