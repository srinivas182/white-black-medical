import { t } from '@bwm/domain/words';
import { router, useForm } from '@inertiajs/react';
import { Building2, CalendarClock, LogOut, ShieldCheck, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { MyShell } from '@/kit/MyShell';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field } from '@/kit/ui';

export default function Leave({ on, why, born, days }: { on: string | null; why: string | null; born: boolean; days: number }) {
    const form = useForm({ born: '', sure: false });
    const save = (e: FormEvent) => { e.preventDefault(); form.post('/me/leave', { preserveScroll: true }); };

    if (on) {
        return (
            <MyShell at="privacy" title={t`Delete my account`} under={t`You decide`}>
                <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{t`Your account is erased on ${on}`}</h2><p className="mt-1 text-lg">{t`Do you want to keep it?`}</p>
                    <div className="mt-5 flex flex-wrap gap-2.5"><Button icon={ShieldCheck} className="max-sm:w-full" onClick={() => router.delete('/me/leave')}>{t`Keep my account`}</Button><Button quiet icon={LogOut} className="max-sm:w-full" onClick={() => router.post('/sign-out')}>{t`No, sign out`}</Button></div>
                </section>
            </MyShell>
        );
    }
    return (
        <MyShell at="privacy" title={t`Delete my account`} under={t`You decide`}>
            <Tiles tiles={[
                { area: 'store', icon: LogOut, value: t`Now`, label: t`It closes`, note: t`Signed out everywhere` },
                { area: 'day', icon: CalendarClock, value: t`${days} days`, label: t`To change your mind`, note: t`Just sign in again` },
                { area: 'control', icon: Trash2, value: t`Then`, label: t`It is erased`, note: t`Nobody can bring it back` },
                { area: 'centres', icon: Building2, value: t`Stays`, label: t`File at your centre`, note: t`It has to keep it` },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <Card title={t`What happens`}>
                    <ul className="grid list-disc gap-2 pl-5"><li>{t`Everybody you added here is erased too, with the whole passport and its papers.`}</li><li>{t`Doctors you shared with can no longer open it.`}</li><li>{t`Visits that are booked stay booked. Call the centre to cancel.`}</li><li>{t`If you work at a centre, you lose the access at once.`}</li></ul>
                    <Button quiet className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/privacy')}>{t`Download my data first`}</Button>
                </Card>
                {why ? <Card title={t`Not possible yet`}><p>{why}</p><Button quiet className="mt-4 max-sm:w-full" onClick={() => router.visit('/me/help')}>{t`Open Help`}</Button></Card> : (
                    <Card title={t`Delete it`}>
                        <form onSubmit={save} noValidate className="grid gap-4">
                            {born && <Field label={t`Your birth date`} htmlFor="born" error={form.errors.born}><input id="born" type="date" value={form.data.born} onChange={(e) => { form.setData('born', e.target.value); form.clearErrors('born'); }} /></Field>}
                            <label className="flex min-h-12 items-center gap-3 font-semibold"><input type="checkbox" checked={form.data.sure} onChange={(e) => { form.setData('sure', e.target.checked); form.clearErrors('sure'); }} className="!size-6 !min-h-0 shrink-0" />{t`I read what happens`}</label>
                            {form.errors.sure && <p role="alert" className="font-semibold text-[#a3122a]">{form.errors.sure}</p>}
                            <div className="flex flex-wrap gap-2.5"><Button quiet onClick={() => router.visit('/me/privacy')}>{t`Back`}</Button><Button type="submit" icon={Trash2} className="flex-1" disabled={form.processing}>{t`Delete my account`}</Button></div>
                        </form>
                    </Card>
                )}
            </div>
        </MyShell>
    );
}
