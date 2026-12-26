import { t } from '@bwm/domain/words';
import type { HelpPage } from '@bwm/domain/help';
import { EmergencyNumbers } from '@/kit/AskMe';
import { HelpDesk } from '@/kit/help';
import { MyShell } from '@/kit/MyShell';

export default function MyHelp(page: HelpPage) {
    return <MyShell at="help" title={t`Help`} under={t`A person answers`}><div className="mb-4"><EmergencyNumbers /></div><HelpDesk key={page.thread?.id} {...page} at="/me/help" /></MyShell>;
}
