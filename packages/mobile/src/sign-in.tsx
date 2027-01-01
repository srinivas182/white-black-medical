import { callNow, land } from '@bwm/domain/place';
import { t } from '@bwm/domain/words';
import { ApiError, type Message } from '@bwm/api';
import { Eye, KeyRound, MessageSquareText, Smartphone, type LucideIcon } from './icons';
import { useState, type ReactNode } from 'react';
import { KeyboardAvoidingView, Linking, Platform, Pressable, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Button, Field, IconBox, Notice, Panel, T } from './parts';
import { LanguageChoice } from './language';
import { useSession } from './session';

/** The frame before somebody is inside. */
export function Door({ icon, title, text, message, children }: { icon: LucideIcon; title: string; text: string; message: Message | null; children: ReactNode }) {
    const edge = useSafeAreaInsets();
    return (
        <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1, backgroundColor: '#fff' }}>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ flexGrow: 1, gap: 18, padding: 18, paddingTop: edge.top + 18, paddingBottom: edge.bottom + 18 }}>
                <Panel><IconBox icon={icon} size={56} /><T look="title">{title}</T><T style={{ fontSize: 18 }}>{text}</T></Panel>
                <Notice message={message} />
                {children}
            </ScrollView>
        </KeyboardAvoidingView>
    );
}

/** Only on a test system, so it stays English. */
const testPassword = 'Password of the test system';

/** Phone number, then the code. The same for all apps. */
export function SignIn({ welcome }: { welcome: string }) {
    const { api, signIn, ended, look, words } = useSession();
    const [phone, setPhone] = useState('');
    const [code, setCode] = useState('');
    const [sent, setSent] = useState<{ sentTo: string; minutes: number; testCode: string | null; needsPassword?: boolean } | null>(null);
    const [password, setPassword] = useState('');
    const [message, setMessage] = useState<Message | null>(ended);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    const step = async (work: () => Promise<void>) => {
        setBusy(true); setMessage(null); setErrors({});
        try { await work(); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (Object.keys(e.fields).length) setErrors(e.fields); else setMessage(e.shown);
        } finally { setBusy(false); }
    };
    const send = () => step(async () => { setSent(await api.sendCode(phone, words?.lang)); setCode(''); });
    const check = () => step(async () => { const { token, language } = await api.checkCode(phone, code, { ios: 'an iPhone', android: 'an Android phone' }[Platform.OS as string] ?? 'a browser preview', words && words.lang !== 'en' ? words.lang : undefined, sent?.needsPassword ? password : undefined); await signIn(token, language); });

    if (!sent) {
        return (
            <Door icon={Smartphone} title={welcome} text={t`Type your phone number. We send you a code. No password to remember.`} message={message}>
                <Field big label={t`Phone number`} value={phone} onChangeText={setPhone} error={errors.phone} keyboardType="phone-pad" autoComplete="tel" textContentType="telephoneNumber" placeholder={land().phone.example} onSubmitEditing={send} />
                <Button label={t`Send me a code`} onPress={send} busy={busy} />
                {/* The languages come a moment later. Under the button they push nothing away from the finger. */}
                <LanguageChoice />
                {look && <Button quiet icon={Eye} label={t`Look around with made-up people`} onPress={() => step(look)} busy={busy} />}
                <T look="mute">{t`This app does not find an illness and does not replace a doctor. Is it an emergency? Call ${callNow()}.`}</T>
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>{([['/privacy', t`Privacy`], ['/support', t`Support`]] as const).map(([to, name]) => <Pressable key={to} accessibilityRole="link" accessibilityLabel={name} onPress={() => void Linking.openURL(api.page(to))} style={{ minHeight: 46, minWidth: 90, justifyContent: 'center' }}><T look="strong" style={{ textDecorationLine: 'underline' }}>{name}</T></Pressable>)}</View>
            </Door>
        );
    }
    return (
        <Door icon={MessageSquareText} title={t`Type the code`} text={t`We sent 6 numbers to ${sent.sentTo}. They work for ${sent.minutes} minutes.`} message={message}>
            {sent.testCode && <View style={{ backgroundColor: '#fff1cf', borderRadius: 18, padding: 14 }}><T>{t`Test system, no message is sent. Your code is`}{' '}<T look="head" testID="code">{sent.testCode}</T></T></View>}
            <Field big label={t`Code`} value={code} onChangeText={(t) => setCode(t.replace(/\D/g, ''))} error={errors.code} keyboardType="number-pad" maxLength={6} autoComplete="one-time-code" textContentType="oneTimeCode" onSubmitEditing={check} />
            {sent.needsPassword && <Field big label={testPassword} value={password} onChangeText={setPassword} error={errors.password} secureTextEntry autoCapitalize="none" onSubmitEditing={check} />}
            <Button icon={KeyRound} label={t`Sign in`} onPress={check} busy={busy} />
            <Button quiet label={t`Another number or a new code`} onPress={() => { setSent(null); setMessage(null); setErrors({}); }} />
            <T look="mute">{t`Never tell this code to anyone. We will not call you to ask for it.`}</T>
        </Door>
    );
}
