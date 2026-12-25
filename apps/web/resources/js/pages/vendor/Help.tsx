import type { HelpPage } from '@bwm/domain/help';
import { HelpDesk } from '@/kit/help';
import { VendorShell, type VendorFrame } from '@/kit/VendorShell';

export default function Help(page: VendorFrame & HelpPage) {
    return <VendorShell at="help" title="Help" frame={page}><HelpDesk key={page.thread?.id} {...page} at="/vendor/help" /></VendorShell>;
}
