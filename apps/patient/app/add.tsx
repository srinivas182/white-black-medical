import { say, t } from '@bwm/domain/words';
import { ApiError, type Message, type Relation } from '@bwm/api';
import { Button, Choice, Field, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { Check } from '@bwm/mobile/icons';
import { useEffect, useState } from 'react';
import { View } from 'react-native';
import { DateBoxes, iso } from '../parts';
import { relations } from '../relations';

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
            const body = { relation, first_name: form.first, last_name: form.last, birth_date: iso(form) };
            if (id) await api.correctPerson(id, body); else await api.addPerson(body);
            router.replace({ pathname: '/', params: id ? { saved: form.first } : { added: form.first } });
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut();
            else if (Object.keys(e.fields).length) setErrors(e.fields); else setMessage(e.shown);
        } finally { setBusy(false); }
    };

    return (
        <Screen under={t`Less than a minute`} title={person ? t`Correct ${person.first_name}` : first ? t`Tell us who you are` : t`Add a person`} message={message}>
            <T look="strong">{t`Who is it?`}</T>
            <View style={{ gap: 9 }}>
                {(Object.keys(relations) as Relation[]).filter((r) => first || r !== 'self' || person?.relation === 'self').map((r) => <Choice key={r} title={say(relations[r].title)} icon={relations[r].icon} area={relations[r].area} on={relation === r} onPress={() => choose(r)} />)}
            </View>
            <Field label={t`First name`} value={form.first} onChangeText={set('first')} error={errors.first_name} autoComplete="off" />
            <Field label={t`Last name`} value={form.last} onChangeText={set('last')} error={errors.last_name} autoComplete="off" />
            <DateBoxes label={t`Birth date`} value={form} onChange={(change) => setForm((f) => ({ ...f, ...change }))} error={errors.birth_date} />
            <Button icon={Check} label={t`Save this person`} onPress={save} busy={busy} />
        </Screen>
    );
}
