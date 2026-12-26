import type { Message } from '@bwm/api';
import type { Errand } from '@bwm/domain/delivery';
import { goodsStates, type GoodsState } from '@bwm/domain/machines';
import { reasonTitle, type ReturnReason } from '@bwm/domain/order';
import { Button, Card, Chips, Field, Panel, Screen, T, useSession } from '@bwm/mobile';
import { Check, Navigation, Phone } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { useState } from 'react';
import { errandTitle, useErrands } from '../errand-words';
import { call, openMap } from '../map';
import { CodeField, PhotoField } from '../proof';
import { Scan } from '@bwm/mobile/scan';
import { useStep } from '../step';
import { useSteps } from '../steps';
import { Stop } from '../tag';
import { day } from '../words';
import { useWork } from '../work';

const plain = (t: string) => t.toLowerCase().replace(/[^a-z0-9]/g, '');

export default function ErrandPage() {
    const { id = '' } = useLocalSearchParams<{ id: string }>();
    return <Load key={id} id={id} />;
}

function Load({ id }: { id: string }) {
    const { place } = useWork();
    const { api } = useSession();
    const router = useRouter();
    const { list, data, setData, message, busy, again } = useErrands(() => api.errands(place.id));
    const e = list.find((x) => x.id === id);
    if (!e) return <Screen under={place.branch} title="Fetch and bring" message={message} busy={busy} again={again}>{data && <><Panel><T look="title">This one is finished</T></Panel><Button label="All of them" onPress={() => router.replace('/errands')} /></>}</Screen>;
    return <One e={e} onDone={(errands) => setData({ errands })} message={message} />;
}

function One({ e, onDone, message }: { e: Errand; onDone: (errands: Errand[]) => void; message: Message | null }) {
    const { place, look } = useWork();
    const router = useRouter();
    const { send } = useSteps();
    const { told, setTold, working, errors, step, fixed } = useStep();
    const [serial, setSerial] = useState('');
    const [state, setState] = useState<GoodsState | ''>('');
    const [words, setWords] = useState('');
    const [erased, setErased] = useState<'yes' | 'no' | ''>('');
    const [clean, setClean] = useState<'yes' | 'no' | ''>('');
    const [name, setName] = useState('');
    const [code, setCode] = useState('');
    const [photo, setPhoto] = useState<string | null>(null);
    const loan = e.kind !== 'return';
    const wrong = loan && !!serial.trim() && plain(serial) !== plain(e.serial ?? '');
    const stop = (title: string, text: string) => setTold({ kind: 'stopped', title, text });

    const finish = async () => {
        if (loan && (!serial.trim() || wrong)) return stop('Is it the right machine?', `Scan or type the number on the plate. It has to be ${e.serial}.`);
        if (!state) return stop('In which state is it?', 'Look at it together with the centre.');
        if (e.kind === 'loan_out' && (state === 'broken' || state === 'parts')) return stop('Do not hand it over', 'A machine that is broken or not complete goes back to the branch. Call the office.');
        if (e.kind === 'loan_back' && clean !== 'yes') return stop('It has to be clean', 'Let the centre clean it first. Nobody carries a machine with blood or dirt on it.');
        if (e.data && erased !== 'yes') return stop('Leave it here', 'Names or pictures of patients are inside. The centre has to delete them first.');
        if (!photo && (loan || state !== 'good')) return stop('Take a photo first', 'So nobody has to argue later who broke it.');
        if (!name.trim()) return stop('Who is there?', 'Type the name of the person at the centre.');
        const done = await step(() => send({ crew: place.id, path: `errands/${e.id}/done`, title: `${errandTitle(e)}: ${e.centre}`, photo, said: { kind: e.kind, state, serial: serial.trim() || null, words: words.trim() || null, name: name.trim(), code: code.length === 6 ? code : null, erased: erased === 'yes' ? '1' : '0', clean: clean === 'yes' ? '1' : '0' } }));
        if (!done) return;
        const answer = done.answer as { errands?: Errand[] } | null;
        if (answer?.errands) { onDone(answer.errands); void look(); }
        router.replace('/errands');
    };

    return (
        <Screen under={e.centre} title={errandTitle(e)} message={told ?? message}>
            <Panel>
                <T look="title">{e.title}</T>
                <T style={{ fontSize: 18 }}>{e.address}</T><T look="strong">{`${e.person}${e.note ? `. ${e.note}` : ''}`}</T><T>{day(e.day)}</T>
                <Button quiet icon={Navigation} label="Show the way" onPress={() => openMap(e.address)} />
                <Button quiet icon={Phone} label={`Call ${e.person}`} onPress={() => call(e.phone)} />
            </Panel>
            {e.data && <Stop words="Names or pictures of patients can be inside. Ask the centre to delete them while you are there." />}
            {loan && <Card title="Which machine?" note={`It has number ${e.serial}`}><Scan label="Serial number on the machine" hint="SN" value={serial} error={errors.serial ?? (wrong ? 'This is another machine' : undefined)} onChange={(t) => { setSerial(t); fixed('serial'); }} onCode={(c) => { setSerial(c); fixed('serial'); }} /></Card>}
            <Card title="Look at it together" note={e.why ? `They said: ${reasonTitle(e.why as ReturnReason).toLowerCase()}` : e.before ? `When it came: ${goodsStates.find((s) => s.key === e.before)?.title.toLowerCase()}` : 'With somebody of the centre'}>
                <Chips<GoodsState> name="In which state is it?" options={Object.fromEntries(goodsStates.map((s) => [s.key, s.title])) as Record<GoodsState, string>} value={state} error={errors.state} onChange={(s) => { setState(s); fixed('state'); }} />
                <Field label="What do you see, if anything?" value={words} onChangeText={setWords} error={errors.words} maxLength={300} multiline />
                {e.kind === 'loan_back' && <Chips<'yes' | 'no'> name="Is it clean, without blood or dirt?" options={{ yes: 'Yes, it is clean', no: 'Not yet' }} value={clean} onChange={setClean} />}
                {e.data && <Chips<'yes' | 'no'> name="Has the centre deleted the data of patients?" options={{ yes: 'Yes, I saw it', no: 'No' }} value={erased} onChange={setErased} />}
                <PhotoField value={photo} label="Take a photo" onChange={setPhoto} />
            </Card>
            <Card title="Who is there?" note="The code stands on the page of the centre. Without it the centre signs later">
                <Field label="Name of the person" value={name} onChangeText={(t) => { setName(t); fixed('name'); }} error={errors.name} maxLength={120} autoComplete="off" />
                <CodeField value={code} error={errors.code} onChange={(t) => { setCode(t); fixed('code'); }} />
                <Button icon={Check} label={e.kind === 'loan_out' ? 'It stays here' : 'I take it with me'} busy={working} onPress={() => void finish()} />
            </Card>
        </Screen>
    );
}
