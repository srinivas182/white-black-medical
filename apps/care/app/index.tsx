import { BarList, Button, Card, CentreLogo, Columns, Flower, Panel, Screen, T, Tiles, useLoad } from '@bwm/mobile';
import { Pill, Stethoscope, FlaskConical, Siren, MapPinned, UserRound, Boxes, CalendarHeart, ListChecks, MessageCircle, ArrowLeftRight, CalendarDays, HeartPulse, MailOpen, NotebookPen, ScrollText, Package, ReceiptText, ShieldAlert, ShieldCheck, Video, Store, TrendingUp, Users, Wallet, Wrench, TestTubes, ClipboardCheck, ClipboardList, ScanLine } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useWork } from '../work';

export default function MyDay() {
    const { place, home: first, leave, askAgain } = useWork();
    const { data, message, busy, again } = useLoad((api) => api.home(place.id), (e) => { if (e.needsSecondStep) askAgain(); else if (e.status === 404) leave(); else return false; return true; });
    const home = data ?? first;
    const router = useRouter();
    const steps = [
        { icon: ShieldCheck, area: 'money', label: 'Safe sign-in', done: true },
        { icon: Users, area: 'support', label: 'Team', done: home.team.active + home.team.invited > 1 },
        { icon: Wallet, area: 'store', label: 'Prices', done: home.hasPrices },
        { icon: ReceiptText, area: 'control', label: 'Bills', done: home.hasAddress },
        { icon: HeartPulse, area: 'centres', label: 'First patient', done: home.patients > 0 },
    ] as const;
    return (
        <Screen under={home.centre.name} title="My day" message={message} busy={busy} again={again}>
            <CentreLogo logo={home.look?.logo} />
            <Panel>
                <T look="title">Good to see you, {home.me.name.replace(/^Dr /, '').split(' ')[0]}</T>
                <T style={{ fontSize: 18 }}>You work here as {home.me.roles.join(' and ')}.</T>
                <Flower petals={[...steps]} value={`${steps.filter((s) => s.done).length} of 5`} caption="set-up steps done" />
            </Panel>
            <Tiles tiles={[
                { area: 'support', icon: Users, value: String(home.team.active), label: 'People working', note: 'With access now' },
                home.can.patients
                    ? { area: 'store', icon: HeartPulse, value: String(home.patients), label: 'Patients', note: 'In your files' }
                    : { area: 'store', icon: MailOpen, value: String(home.team.invited), label: 'Invited', note: 'Not signed in yet' },
                { area: 'control', icon: ShieldCheck, value: 'On', label: 'Second step', note: 'Asked again each shift' },
                home.visitsToday === null
                    ? { area: 'money', icon: Package, value: home.centre.package, label: 'Package' }
                    : { area: 'money', icon: CalendarDays, value: String(home.visitsToday), label: 'Visits today', note: 'In the diary' },
            ]} />
            {home.can.diary && home.new?.includes('own-steps') && <Button quiet icon={ListChecks} label="Whose turn is it?" onPress={() => router.push('/on-the-way')} />}
            {home.can.online && (home.online ? <Card title={home.online === 1 ? 'One patient waits online' : `${home.online} patients wait online`}><Button icon={Video} label="Open online visits" onPress={() => router.push('/online')} /></Card> : <Button quiet icon={Video} label="Online visits" onPress={() => router.push('/online')} />)}
            {!!home.repeats && <Card title={home.repeats === 1 ? 'A patient asks for the next one' : `${home.repeats} patients ask for the next one`}><Button icon={ScrollText} label="Answer the patients" onPress={() => router.push('/scripts')} /></Card>}
            {home.can.scripts && (home.asks ? <Card title={home.asks === 1 ? 'A pharmacy asks something' : `${home.asks} questions of pharmacies`}><Button icon={ScrollText} label="Open the questions" onPress={() => router.push('/scripts')} /></Card> : <Button quiet icon={ScrollText} label="Prescriptions" onPress={() => router.push('/scripts')} />)}
            {home.talks != null && (home.talks > 0 ? <Card title={home.talks === 1 ? 'One question or answer waits for you' : `${home.talks} questions and answers wait for you`}><Button icon={MessageCircle} label="Open the questions" onPress={() => router.push('/talks')} /></Card> : <Button quiet icon={MessageCircle} label="Ask others" onPress={() => router.push('/talks')} />)}
            {home.shelf != null && (home.shelf > 0 ? <Card title={home.shelf === 1 ? 'One thing waits on the shelf' : `${home.shelf} things wait on the shelf`}><Button icon={Boxes} label="Open the shelf" onPress={() => router.push('/shelf')} /></Card> : <Button quiet icon={Boxes} label="Shelf" onPress={() => router.push('/shelf')} />)}
            {home.special?.trips != null && <Button area="store" quiet={!home.special.trips} icon={Siren} label={home.special.trips ? `Emergencies, ${home.special.trips} on now` : 'Emergency trip'} onPress={() => router.push('/trip')} />}
            {home.special?.rounds != null && <Button quiet={!home.special.rounds} icon={MapPinned} label={home.special.rounds ? `Home visits, ${home.special.rounds} open` : 'Home visits'} onPress={() => router.push('/round')} />}
            {home.new?.includes('checks') && home.quality != null && <Button quiet={home.quality === 0} icon={ClipboardList} label={home.quality > 0 ? `Walks and policies, ${home.quality} for you` : 'Walks and policies'} onPress={() => router.push('/walks')} />}
            {home.can.round && home.new?.includes('ward-round') && <Button quiet={!home.wardCalls} icon={Stethoscope} label={home.wardCalls ? `Round and calls, ${home.wardCalls} for you` : 'Round and calls'} onPress={() => router.push('/ward')} />}
            {home.can.wardShift && home.new?.includes('ward-nurse') && <Button quiet={!home.wardLate} icon={HeartPulse} label={home.wardLate ? `Tasks by the hour, ${home.wardLate} late` : 'Tasks by the hour'} onPress={() => router.push('/ward-shift')} />}
            {home.can.stayMedicines && home.new?.includes('stay-medicines') && <Button quiet={!home.medicinesWait} icon={Pill} label={home.medicinesWait ? `Medicines of the wards, ${home.medicinesWait} for you` : 'Medicines of the wards'} onPress={() => router.push('/medicines')} />}
            {home.can.medicineRound && home.new?.includes('medicine-round') && <Button quiet={!home.roundWaits} icon={Pill} label={home.roundWaits ? `Medicine round, ${home.roundWaits} now` : 'Medicine round'} onPress={() => router.push('/medicine-round')} />}
            {home.can.wardScan && home.new?.includes('ward-scans') && <Button icon={ScanLine} label="Scan band and medicine" onPress={() => router.push('/scan')} />}
            {home.can.cupboards && home.new?.includes('ward-stock') && <Button quiet={!home.cupboardsWait} icon={Boxes} label={home.cupboardsWait ? `Cupboards of the wards, ${home.cupboardsWait} for you` : 'Cupboards of the wards'} onPress={() => router.push('/cupboards')} />}
            {home.can.patientDay && home.new?.includes('hospital-day') && <Button quiet icon={MessageCircle} label="Wishes of patients" onPress={() => router.push('/patient-day')} />}
            {home.results != null && <Button quiet={home.results === 0} icon={FlaskConical} label={home.results > 0 ? `Results, ${home.results} for you` : 'Results'} onPress={() => router.push('/results')} />}
            {home.follow != null && <Button quiet={home.follow === 0} icon={ClipboardCheck} label={home.follow > 0 ? `Follow-up, ${home.follow} today` : 'Follow-up'} onPress={() => router.push('/follow')} />}
            {home.lab != null && home.can.samples && <Button quiet icon={TestTubes} label={home.lab > 0 ? `Samples, ${home.lab} ${home.lab === 1 ? 'needs' : 'need'} somebody` : 'Samples'} onPress={() => router.push('/samples')} />}
            {home.overdue != null && <Button quiet icon={CalendarHeart} label={home.overdue > 0 ? `Programmes, ${home.overdue} to call` : 'Care programmes'} onPress={() => router.push('/programmes')} />}
            {home.machines != null && <Button quiet icon={Wrench} label={home.machines > 0 ? `Machines, ${home.machines} ${home.machines === 1 ? 'needs' : 'need'} you` : 'Machines'} onPress={() => router.push('/machines')} />}
            {!!home.safety && <Card title={home.safety === 1 ? 'One thing waits under Safety' : `${home.safety} things wait under Safety`}><Button icon={ShieldAlert} label="Open Safety" onPress={() => router.push('/safety')} /></Card>}
            {!!home.checks?.length && <Card title={home.checks[0]!.kind === 'sign' ? (home.checks.length === 1 ? 'One note waits for your signature' : `${home.checks.length} notes wait for your signature`) : 'A doctor asks for a change'}>{home.checks.map((c) => <Button key={c.patient + c.at} icon={NotebookPen} label={`${c.urgent ? 'Cannot wait: ' : ''}${c.name}, ${c.who}`} onPress={() => router.push({ pathname: '/story', params: { patient: c.patient } })} />)}</Card>}
            {!!home.drafts?.length && <Card title={home.drafts.length === 1 ? 'One note is not signed' : `${home.drafts.length} notes are not signed`} note="Only you see them.">{home.drafts.map((d) => <Button key={d.patient} quiet icon={NotebookPen} label={`${d.name}, ${d.at}`} onPress={() => router.push({ pathname: '/story', params: { patient: d.patient } })} />)}</Card>}
            {home.week && <Card title="Steps per day" note="Sign-ins and changes, last 7 days"><Columns labels={home.week.labels} values={home.week.values} name="steps" /></Card>}
            <Card title="People per role"><BarList rows={home.roles} /></Card>
            {home.can.income && <Button icon={TrendingUp} label="Income" onPress={() => router.push('/income')} />}
            {home.can.queue && <Button quiet icon={Wallet} label="Prices" onPress={() => router.push('/prices')} />}
            {home.can.store && <Button quiet icon={Store} label="Store" onPress={() => router.push('/store')} />}
            {!home.safety && <Button quiet icon={ShieldAlert} label="Safety" onPress={() => router.push('/safety')} />}
            <Button quiet icon={UserRound} label="Notifications and my account" onPress={() => router.push('/account')} />
            <Button quiet icon={ArrowLeftRight} label="Change workplace" onPress={leave} />
        </Screen>
    );
}
