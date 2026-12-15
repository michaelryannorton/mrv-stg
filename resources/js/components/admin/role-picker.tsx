import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';

export const ROLE_LABELS: Record<string, string> = {
    administrator: 'Administrator',
    editor: 'Editor',
    curator: 'Curator',
    artist: 'Artist',
    market_manager: 'Market manager',
    organization_manager: 'Organization manager',
    resident: 'Community member',
};

const ROLE_HELP: Record<string, string> = {
    curator: 'Picks events for the channels they are assigned to. Cannot approve or edit events.',
    editor: 'Curates like a curator, edits pages, pictures and the art section (including approving what artists send), and reviews Holiday Lights signups.',
    artist: 'Looks after one artist page. What they send shows only after it is approved.',
    market_manager:
        'Looks after the farmers market pages assigned to them: hours, links and products, live at once. Cannot hide a market or see the editors’ notes.',
    organization_manager:
        'Looks after the events and profile of the organizations assigned to them: changes are live at once, and an event they add by hand waits for review unless the organization’s feed is trusted. Cannot change categories or review other events.',
};

/** The name of a role as people see it, for lists and messages. */
export function roleLabel(role: string): string {
    return ROLE_LABELS[role] ?? role.charAt(0).toUpperCase() + role.slice(1);
}

/** Tick boxes for the roles an administrator can give. With none ticked the person is a community member. */
export function RolePicker({
    roles,
    value,
    onChange,
    error,
}: {
    roles: string[];
    value: string[];
    onChange: (value: string[]) => void;
    error?: string;
}) {
    const toggle = (role: string) => onChange(value.includes(role) ? value.filter((r) => r !== role) : [...value, role]);

    return (
        <fieldset className="grid gap-3">
            <legend className="text-sm font-medium">Roles</legend>
            {roles.map((role) => (
                <div key={role} className="grid gap-0.5">
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox checked={value.includes(role)} onCheckedChange={() => toggle(role)} />
                        {roleLabel(role)}
                    </label>
                    <p className="text-muted-foreground ml-6 text-xs">{ROLE_HELP[role]}</p>
                </div>
            ))}
            <p className="text-muted-foreground text-xs">
                Leave all unticked for a community member, who can use the community groups only: sees them, answers public events and asks organizers
                questions. Not added to any group.
            </p>
            <InputError message={error} />
        </fieldset>
    );
}
