import { clock, pickVoice, sentences, type TalkLang } from '@bwm/domain/plain';
import { t } from '@bwm/domain/words';
import { Button, T, useSession } from '@bwm/mobile';
import { CirclePause, CircleStop, Play, Volume2 } from '@bwm/mobile/icons';
import { createAudioPlayer, type AudioPlayer } from 'expo-audio';
import * as Speech from 'expo-speech';
import { useEffect, useRef, useState } from 'react';
import { Platform, View } from 'react-native';

/** Reads words aloud with a voice that lives in the phone. Without one there is no button: health words are never sent to a voice service. */
export function ReadAloud({ text, lang }: { text: string; lang: TalkLang }) {
    const [voice, setVoice] = useState<{ id: string; lang: string } | null>(null);
    const [on, setOn] = useState(false);
    useEffect(() => {
        let here = true;
        // Android names the ones that need a server "...-network".
        void Speech.getAvailableVoicesAsync().then((all) => { const v = pickVoice(all.map((x) => ({ name: x.identifier, lang: x.language, local: 'localService' in x ? x.localService === true : !/network/i.test(x.identifier) })), lang); if (here) setVoice(v && { id: v.name, lang: v.lang }); }).catch(() => undefined);
        return () => { here = false; void Speech.stop(); };
    }, [lang]);
    if (!voice) return null;
    const tap = () => {
        void Speech.stop();
        if (on) { setOn(false); return; }
        const parts = sentences(text);
        parts.forEach((p, i) => Speech.speak(p, { voice: voice.id, language: voice.lang, rate: 0.9, onError: () => setOn(false), ...(i === parts.length - 1 && { onDone: () => setOn(false) }) }));
        setOn(parts.length > 0);
    };
    return <Button quiet icon={on ? CircleStop : Volume2} label={on ? t`Stop` : t`Read it to me`} onPress={tap} />;
}

/** The own voice of the doctor. It comes from the centre each time and we keep no copy. */
export function DoctorVoice({ link, id, seconds, by }: { link: string; id: string; seconds: number; by: string }) {
    const { api } = useSession();
    const player = useRef<AudioPlayer | null>(null);
    const [state, setState] = useState<'off' | 'on' | 'bad'>('off');
    const drop = () => { player.current?.remove(); player.current = null; };
    useEffect(() => drop, []);
    const tap = async () => {
        if (state === 'on') { player.current?.pause(); setState('off'); return; }
        try {
            if (!player.current) {
                const from = api.voiceOf(link, id);
                // A browser cannot send a key along with a sound.
                const source = Platform.OS === 'web' ? { uri: URL.createObjectURL(await fetch(from.uri, { headers: from.headers }).then((r) => (r.ok ? r.blob() : Promise.reject(new Error('no sound'))))) } : from;
                player.current = createAudioPlayer(source);
                player.current.addListener('playbackStatusUpdate', (s) => { if (s.didJustFinish) { setState('off'); void player.current?.seekTo(0); } });
            }
            player.current.play();
            setState('on');
        } catch { drop(); setState('bad'); }
    };
    return <View style={{ gap: 8 }}><Button icon={state === 'on' ? CirclePause : Play} label={state === 'on' ? t`Pause` : t`Hear ${by} (${clock(seconds)})`} onPress={() => void tap()} />{state === 'bad' && <T look="strong">{t`This device cannot play it. The words of your doctor are written here.`}</T>}</View>;
}
