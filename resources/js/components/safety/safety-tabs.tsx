import { TabNav } from '@/components/layout/tab-nav';

/** The three screens of Safety. Settings is offered only to those who may change them. */
export function SafetyTabs({ current, held, canConfigure }: { current: 'queue' | 'history' | 'settings'; held?: number; canConfigure: boolean }) {
    return (
        <TabNav
            label="Safety"
            tabs={[
                { label: 'Held posts', href: route('admin.safety.queue'), current: current === 'queue', count: held },
                { label: 'History', href: route('admin.safety.history'), current: current === 'history' },
                ...(canConfigure ? [{ label: 'Settings', href: route('admin.safety.settings'), current: current === 'settings' }] : []),
            ]}
        />
    );
}
