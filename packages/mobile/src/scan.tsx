import { t } from '@bwm/domain/words';
import { ScanLine } from './icons';
import { Button, Field, T } from './parts';
import { CameraView, useCameraPermissions } from 'expo-camera';
import { useRef, useState } from 'react';
import { Platform, View } from 'react-native';

const kinds = ['datamatrix', 'qr', 'code128', 'ean13', 'ean8', 'code39', 'itf14', 'pdf417'] as const;

/**
 * The camera reads the code on a box or a tube. Only for apps with expo-camera, so it has a path of its own: @bwm/mobile/scan.
 * Typing always works too: a camera breaks, a label gets wet.
 */
export function Scan({ label, hint, value, error, onChange, onCode }: { label: string; hint?: string; value: string; error?: string; onChange: (text: string) => void; onCode: (code: string) => void }) {
    const [may, ask] = useCameraPermissions();
    const [open, setOpen] = useState(false);
    const [no, setNo] = useState(false);
    // The camera sees the same code many times a second.
    const seen = useRef(false);
    const start = async () => { seen.current = false; if (may?.granted || (await ask()).granted) setOpen(true); else setNo(true); };
    return (
        <View style={{ gap: 10 }}>
            {open && <View style={{ height: 240, borderRadius: 24, overflow: 'hidden' }}><CameraView style={{ flex: 1 }} facing="back" barcodeScannerSettings={{ barcodeTypes: [...kinds] }} onBarcodeScanned={({ data }) => { if (seen.current) return; seen.current = true; setOpen(false); onCode(data); }} /></View>}
            {Platform.OS !== 'web' && <Button quiet={open} icon={ScanLine} label={open ? t`Close the camera` : t`Scan with the camera`} onPress={() => (open ? setOpen(false) : void start())} />}
            {no && <T>{t`The camera is not allowed. Open the settings of this phone to change it, or type the number.`}</T>}
            <Field label={label} value={value} onChangeText={onChange} error={error} autoCapitalize="characters" autoCorrect={false} autoComplete="off" placeholder={hint} maxLength={200} returnKeyType="done" onSubmitEditing={() => value.trim() && onCode(value)} />
        </View>
    );
}
