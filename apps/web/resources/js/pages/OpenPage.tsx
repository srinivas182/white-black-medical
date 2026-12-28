import { land } from '@bwm/domain/place';
import { CircleHelp, Download, Mail, Phone, ShieldCheck, Smartphone, Trash2, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Door, OpenLinks } from '@/kit/Door';
import { Card } from '@/kit/ui';

interface Props { page: 'privacy' | 'support' | 'delete' | 'app'; /** Null: not in the stores yet. */ apps: Record<'patient' | 'care', { ios: string; android: string }> | null; contact: { email: string; phone: string }; emergency: { title: string; number: string }[]; days: number }

const List = ({ rows }: { rows: ReactNode[] }) => <ul className="grid list-disc gap-1.5 pl-5">{rows.map((r, i) => <li key={i}>{r}</li>)}</ul>;

/** What we tell people before they sign in. A health lawyer has to read the privacy page before real patients use it. */
function PrivacyText({ days }: { days: number }) {
    return (
        <div className="grid gap-4">
            <Card title="Who is responsible"><p>Your medical centre is responsible for the file it keeps about you. We look after the computers for the centre, and we are responsible for your account in the app: your number, your family, your passport and your answers.</p></Card>
            <Card title="What we keep"><List rows={['Your phone number, and the names and birth dates of the people you add.', 'What you put into the health passport: papers, notes, allergies, medicines.', 'Visits, prescriptions, bills and questions with your centre.', 'When you signed in, on which kind of phone, and who opened your passport.']} /></Card>
            <Card title="What we never do"><List rows={['We sell nothing about you, and we show no advertising.', 'We do not follow you in other apps or websites.', 'We record no call.', 'HQ cannot read your file. Only the centres you go to can, and doctors you say yes to.']} /></Card>
            <Card title="What the app asks your phone"><List rows={['Camera and photos: only when you add a picture.', 'A video visit opens in your browser. It asks for camera and microphone when you join.', 'Notifications: only if you turn them on. They never say anything about health.', 'The care app asks for the place once, when staff tap it at a home visit. It keeps the list of home visits for one day, locked.']} /></Card>
            <Card title="Who helps us"><List rows={['Companies that bring messages: SMS, WhatsApp, and for notifications Expo, Apple and Google. They see that a message goes to your phone, and its few neutral words.', 'The company that runs our computers.', 'Payments go straight to your centre. We never see your card number.']} /></Card>
            <Card title="How long"><List rows={[`Your account: until you delete it. It closes at once and is erased after ${days} days.`, 'Copies for emergencies: erased things leave them after the time a backup is kept.', 'The file at a medical centre stays there. The rules for health workers ask for at least 6 years, and longer for children.']} /></Card>
            <Card title="Your rights"><List rows={['See and download everything: open Privacy after you sign in.', 'Correct what is wrong, and take back a yes at any time.', 'Say no to anything that is not needed for your care.', `Complain to the ${land().offices.privacy}.`]} /></Card>
            <p className="text-mute">Draft of 26 December 2026. A health lawyer checks it before real patients use the app.</p>
        </div>
    );
}

const homes = [['patient', 'For patients', 'Visits, passport, medicine and bills, for the whole family.'], ['care', 'For people who work in a centre', 'My day, patients and notes in your pocket.']] as const;
const store = 'inline-flex min-h-14 flex-1 items-center justify-center gap-2 rounded-2xl bg-k px-5 font-head text-lg font-bold text-white';
function GetApp({ apps }: Pick<Props, 'apps'>) {
    return (
        <div className="grid gap-4">
            {apps ? homes.map(([key, title, note]) => <Card key={key} title={title} note={note}><div className="flex flex-wrap gap-2.5"><a className={store} href={apps[key].android} rel="noreferrer"><Download size={20} aria-hidden />Android</a><a className={store} href={apps[key].ios} rel="noreferrer"><Download size={20} aria-hidden />iPhone</a></div></Card>)
                : <Card title="Put this page on your phone"><ol className="grid list-decimal gap-1.5 pl-5"><li>Open the menu of your browser.</li><li>Tap “Add to home screen”.</li><li>It opens like an app.</li></ol></Card>}
            <Card title="Take care"><p>Our app comes only from the App Store and Google Play. We never send you a file to install, and never ask for your code.</p></Card>
            <a href="/me/book" className={apps ? 'inline-flex min-h-11 items-center font-semibold underline underline-offset-4' : store}>Go on without the app</a>
        </div>
    );
}

export default function OpenPage({ page, contact, emergency, days, apps }: Props) {
    const look: Record<Props['page'], [LucideIcon, string, string]> = {
        privacy: [ShieldCheck, 'Your privacy', 'In simple words. The same for the website and the apps.'],
        support: [CircleHelp, 'Support', 'We help with the app. For your health, ask your centre.'],
        app: apps ? [Smartphone, 'Get the app', 'The website and the app show the same. Take what you like.'] : [Smartphone, 'The app comes soon', 'You need no app. All of it works here, on the phone you have.'],
        delete: [Trash2, 'Delete my account', `It closes at once and is erased after ${days} days.`],
    };
    const [icon, title, text] = look[page];
    return (
        <Door icon={icon} title={title} text={text}>
            {page === 'app' && <GetApp apps={apps} />}
            {page === 'privacy' && <PrivacyText days={days} />}
            {page === 'support' && (
                <div className="grid gap-4">
                    <p className="rounded-2xl bg-[#fde7ea] p-4">Is it an emergency? Call now: {emergency.map((n) => <a key={n.number} href={`tel:${n.number}`} className="mr-4 inline-flex min-h-11 items-center font-bold underline">{n.title} {n.number}</a>)}</p>
                    <Card title="Write or call us">
                        {contact.email || contact.phone ? <div className="grid gap-1">
                            {contact.email && <a href={`mailto:${contact.email}`} className="inline-flex min-h-11 items-center gap-2 font-semibold break-all underline"><Mail size={20} aria-hidden />{contact.email}</a>}
                            {contact.phone && <a href={`tel:${contact.phone.replace(/[^0-9+]/g, '')}`} className="inline-flex min-h-11 items-center gap-2 font-semibold underline"><Phone size={20} aria-hidden />{contact.phone}</a>}
                        </div> : <p>Sign in and open Help. A person answers there.</p>}
                    </Card>
                    <Card title="No code comes"><p>Check the number, wait one minute, and ask for a new code. The code works on the phone with that number only.</p></Card>
                    <Card title="My number was somebody else's"><p>Sign in and tap “I cannot get in”. After 7 days you start with your own empty page.</p></Card>
                    <Card title="My phone is lost"><p>Sign in on another phone or here, open Privacy, and tap “Sign out everywhere else”.</p></Card>
                    <Card title="What this app is not"><p>It does not find an illness and does not replace a doctor. It shows what your centre and you wrote.</p></Card>
                </div>
            )}
            {page === 'delete' && (
                <div className="grid gap-4">
                    <Card title="How"><ol className="grid list-decimal gap-1.5 pl-5"><li>Sign in here or in the app.</li><li>Open Privacy, then Delete my account.</li><li>Type your birth date. That is all.</li></ol></Card>
                    <a href="/me/leave" className="inline-flex min-h-14 items-center justify-center rounded-2xl bg-k px-5 font-head text-lg font-bold text-white">Sign in and delete</a>
                    <Card title="This is erased"><List rows={['Your number, your family, your passport and its papers', 'What you shared, your answers and your sign-ins']} /></Card>
                    <Card title="This stays"><List rows={['Files at medical centres. They have to keep them for years, by the rules for health workers. Ask the centre for a copy.', 'Bills at the centre, for the tax office.', 'Our list of messages that we sent, with your locked number, for 90 days.', 'One line without a name that an account was erased.']} /></Card>
                    <Card title="You changed your mind?"><p>Sign in within {days} days and tap “Keep my account”.</p></Card>
                </div>
            )}
            <OpenLinks not={{ delete: '/delete-account', app: '/get-the-app', privacy: '/privacy', support: '/support' }[page]} />
            <a href="/sign-in" className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">Sign in</a>
        </Door>
    );
}
