import { ApiError, type Message, type Relation } from '@bwm/api';
import { Button, Choice, Field, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { Check } from '@bwm/mobile/icons';
import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { relations } from '../relations';

/** Day, month and year in three boxes: faster than a calendar for a birth date, and the same on every phone. */
const iso = (d: string, m: string, y: string) => (d && m && y.length === 4 ? `${y}-${m.padStart(2, '0')}-${d.padStart(2, '0')}` : '');

/** A new key per person, so the form never keeps the text of somebody else. */
export default function Add() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    return <PersonForm key={id ?? 'new'} id={id} />;
}

function PersonForm({ id }: { id?: string }) {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data } = useLoad((a) => a.people());
    const first = data ? !data.people.some((p) => p.relation === 'self') : false;
    const [chosen, choose] = useState<Relation | null>(null);
    const person = data?.people.find((p) => p.id === id);
    const relation = chosen ?? person?.relation ?? (first ? 'self' : 'child');
    const [form, setForm] = useState({ first: '', last: '', d: '', m: '', y: '' });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [message, setMessage] = useState<Message | null>(null);
    const [busy, setBusy] = useState(false);
    const set = (key: keyof typeof form) => (v: string) => setForm((f) => ({ ...f, [key]: v }));

    useEffect(() => {
        if (!person) return;
        const [y = '', m = '', d = ''] = person.birth_date.split('-');
        setForm({ first: person.first_name, last: person.last_name, d, m, y });
    }, [person]);

    const save = async () => {
        setBusy(true); setErrors({}); setMessage(null);
        try {
            const body = { relation, first_name: form.first, last_name: form.last, birth_date: iso(form.d, form.m, form.y) };
            if (id) await api.correctPerson(id, body); else await api.addPerson(body);
            router.replace({ pathname: '/', params: id ? { saved: form.first } : { added: form.first } });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut();
            else if (Object.keys(e.fields).length) setErrors(e.fields); else setMessage(e.shown);
        } finally { setBusy(false); }
    };

    return (
        <Screen under="Less than a minute" title={person ? `Correct ${person.first_name}` : first ? 'Tell us who you are' : 'Add a person'} message={message}>
            <T look="strong">Who is it?</T>
            <View style={{ gap: 9 }}>
                {(Object.keys(relations) as Relation[]).filter((r) => first || r !== 'self' || person?.relation === 'self').map((r) => <Choice key={r} title={relations[r].title} icon={relations[r].icon} area={relations[r].area} on={relation === r} onPress={() => choose(r)} />)}
            </View>
            <Field label="First name" value={form.first} onChangeText={set('first')} error={errors.first_name} autoComplete="off" />
            <Field label="Last name" value={form.last} onChangeText={set('last')} error={errors.last_name} autoComplete="off" />
            <T look="strong">Birth date</T>
            <View style={{ flexDirection: 'row', gap: 10 }}>
                <View style={{ flex: 1 }}><Field label="Day" value={form.d} onChangeText={set('d')} keyboardType="number-pad" maxLength={2} placeholder="14" /></View>
                <View style={{ flex: 1 }}><Field label="Month" value={form.m} onChangeText={set('m')} keyboardType="number-pad" maxLength={2} placeholder="03" /></View>
                <View style={{ flex: 1.4 }}><Field label="Year" value={form.y} onChangeText={set('y')} keyboardType="number-pad" maxLength={4} placeholder="1992" /></View>
            </View>
            {errors.birth_date && <T look="strong" accessibilityRole="alert" style={{ color: '#c81c37' }}>{errors.birth_date}</T>}
            <Button icon={Check} label="Save this person" onPress={save} busy={busy} />
        </Screen>
    );
}
