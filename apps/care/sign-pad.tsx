import { signaturePaper } from '@bwm/domain/way';
import { Button, T } from '@bwm/mobile';
import { useRef, useState } from 'react';
import { View, type GestureResponderEvent } from 'react-native';
import Svg, { Path } from 'react-native-svg';

type Lines = [number, number][][];
const { width: W, height: H } = signaturePaper;
const path = (l: [number, number][]) => (l.length === 1 ? `M${l[0]!.join(' ')} l1 1` : `M${l.map((p) => p.join(' ')).join(' L')}`);

/** Drawn from its lines, as on the website. */
export function Signed({ lines, name }: { lines: Lines; name: string }) {
    return <View accessible accessibilityRole="image" accessibilityLabel={`Signature of ${name}`} style={{ aspectRatio: W / H, maxWidth: 300, width: '100%', borderWidth: 1.5, borderColor: '#dfe3ee', borderRadius: 14, backgroundColor: '#fff' }}><Svg width="100%" height="100%" viewBox={`0 0 ${W} ${H}`}>{lines.map((l, i) => <Path key={i} d={path(l)} fill="none" stroke="#151d36" strokeWidth={4} strokeLinecap="round" strokeLinejoin="round" />)}</Svg></View>;
}

export function SignPad({ lines, onChange }: { lines: Lines; onChange: (lines: Lines) => void }) {
    const [size, setSize] = useState({ width: 1, height: 1 });
    const [now, setNow] = useState<[number, number][]>([]);
    const line = useRef<[number, number][]>([]);
    const add = (e: GestureResponderEvent) => {
        const p: [number, number] = [Math.round(Math.max(0, Math.min(W, (e.nativeEvent.locationX / size.width) * W))), Math.round(Math.max(0, Math.min(H, (e.nativeEvent.locationY / size.height) * H)))];
        const last = line.current.at(-1);
        if (line.current.length >= 600 || (last && Math.abs(p[0] - last[0]) + Math.abs(p[1] - last[1]) < 4)) return;
        line.current = [...line.current, p]; setNow(line.current);
    };
    const end = () => { if (line.current.length > 0) onChange([...lines, line.current]); line.current = []; setNow([]); };
    return (
        <View style={{ gap: 9 }}>
            <View testID="sign-here" accessible accessibilityRole="image" accessibilityLabel={lines.length > 0 ? 'Signed' : 'Sign here'} onLayout={(e) => setSize(e.nativeEvent.layout)}
                // The page must not scroll away under the finger.
                onStartShouldSetResponder={() => true} onMoveShouldSetResponder={() => true} onResponderTerminationRequest={() => false} onResponderGrant={add} onResponderMove={add} onResponderRelease={end} onResponderTerminate={end}
                style={{ aspectRatio: W / H, width: '100%', borderWidth: 2, borderStyle: 'dashed', borderColor: '#8b94a8', borderRadius: 18, backgroundColor: '#fff', justifyContent: 'center', touchAction: 'none' } as object}>
                <View style={{ pointerEvents: 'none', position: 'absolute', top: 0, bottom: 0, left: 0, right: 0 }}><Svg width="100%" height="100%" viewBox={`0 0 ${W} ${H}`}>{[...lines, ...(now.length > 0 ? [now] : [])].map((l, i) => <Path key={i} d={path(l)} fill="none" stroke="#151d36" strokeWidth={4} strokeLinecap="round" strokeLinejoin="round" />)}</Svg></View>
                {lines.length === 0 && now.length === 0 && <T look="mute" style={{ textAlign: 'center', pointerEvents: 'none' }}>Sign here</T>}
            </View>
            {lines.length > 0 && <Button quiet label="Sign again" onPress={() => onChange([])} />}
        </View>
    );
}
