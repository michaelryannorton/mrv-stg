import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Inset, Panel } from '@/components/layout/panel';
import { SafetyTabs } from '@/components/safety/safety-tabs';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

type Tier = 'new' | 'established' | 'trusted';
type Kind = 'topic' | 'reply' | 'photo';
type LimitName = 'burst' | 'refill_seconds' | 'per_hour' | 'per_day';
type Limit = Record<LimitName, number>;

interface Limits {
    tiers: Record<Tier, Record<Kind, Limit>>;
    thresholds: Record<string, number>;
    longest_wait_seconds: number;
    duplicate_minutes: number;
    duplicate_min_length: number;
}

interface Rule {
    key: string;
    label: string;
    enabled: boolean;
    pattern: string;
    must: string[];
    must_not: string[];
}

interface SettingsProps {
    limits: Limits;
    join: { per_address_hour: number; per_email_hour: number };
    contact: {
        new_account_hours: number;
        new_account_posts: number;
        allowed_hosts: string;
        language_on: boolean;
        language_words: string;
        rules: Rule[];
        surfaces: { key: string; label: string; on: boolean }[];
    };
    defaults: { limits: Limits; join: { per_address_hour: number; per_email_hour: number } };
    bounds: { limit: Record<LimitName, [number, number]>; threshold: Record<string, [number, number]> };
    changed: { limits: boolean; contact: boolean };
    ownHosts: string[];
    testResult: { tidied: string; hits: string[]; draft: { error: string | null; matched: boolean } | null } | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Safety', href: '/admin/safety/queue' },
    { title: 'Settings', href: '/admin/safety/settings' },
];

const TIERS: { key: Tier; title: string; help: string }[] = [
    { key: 'new', title: 'New accounts', help: 'Until the account is old enough and has enough posts kept.' },
    { key: 'established', title: 'Established accounts', help: 'Past the first thresholds below.' },
    {
        key: 'trusted',
        title: 'Trusted accounts',
        help: 'Past the second thresholds below. Those who run or moderate a group start here. Administrators have no limit.',
    },
];

const KINDS: { key: Kind; title: string }[] = [
    { key: 'topic', title: 'Topics' },
    { key: 'reply', title: 'Replies' },
    { key: 'photo', title: 'Photos' },
];

const FIELDS: { key: LimitName; label: string; help: string }[] = [
    { key: 'burst', label: 'At once', help: 'The most that can be posted in a row, and the most that can ever be saved up.' },
    { key: 'refill_seconds', label: 'One more every (seconds)', help: 'How fast the allowance comes back after it is used.' },
    { key: 'per_hour', label: 'Most in an hour', help: 'Counted from the posts themselves.' },
    { key: 'per_day', label: 'Most in a day', help: 'Counted from the posts themselves.' },
];

const THRESHOLDS: { key: string; label: string }[] = [
    { key: 'established_days', label: 'Established after (days)' },
    { key: 'established_posts', label: 'and posts kept' },
    { key: 'trusted_days', label: 'Trusted after (days)' },
    { key: 'trusted_posts', label: 'and posts kept' },
    { key: 'strike_days', label: 'An action against the account lowers it for (days)' },
];

/** What a person at this limit can post at most, from the numbers on the screen. */
function most(limit: Limit) {
    const within = (seconds: number, cap: number) => Math.min(cap, limit.burst + Math.floor(seconds / Math.max(1, limit.refill_seconds)));

    return { minute: within(60, limit.per_hour), hour: within(3600, limit.per_hour), day: within(86400, limit.per_day) };
}

function NumberField({
    label,
    value,
    onChange,
    error,
    help,
    bounds,
}: {
    label: string;
    value: number;
    onChange: (value: number) => void;
    error?: string;
    help?: string;
    bounds?: [number, number];
}) {
    return (
        <label className="grid gap-1 text-xs">
            <span>{label}</span>
            <Input
                type="number"
                inputMode="numeric"
                min={bounds?.[0]}
                max={bounds?.[1]}
                value={Number.isNaN(value) ? '' : value}
                onChange={(e) => onChange(e.target.value === '' ? NaN : Number(e.target.value))}
            />
            {help && <span className="text-muted-foreground">{help}</span>}
            <InputError message={error} />
        </label>
    );
}

/** The forms are made again when the saved values change, so that a reset or a restore shows what it set. */
export default function Settings(props: SettingsProps) {
    return <SettingsScreen key={JSON.stringify([props.limits, props.join, props.contact])} {...props} />;
}

function SettingsScreen({ limits, join, contact, defaults, bounds, changed, ownHosts, testResult }: SettingsProps) {
    const limitForm = useForm({ ...limits, join });
    const contactForm = useForm({
        new_account_hours: contact.new_account_hours,
        new_account_posts: contact.new_account_posts,
        allowed_hosts: contact.allowed_hosts,
        language_on: contact.language_on,
        language_words: contact.language_words,
        surfaces: Object.fromEntries(contact.surfaces.map((s) => [s.key, s.on])) as Record<string, boolean>,
        rules: contact.rules.map((rule) => ({ ...rule, must: rule.must.join('\n'), must_not: rule.must_not.join('\n') })),
    });
    const testForm = useForm({ text: '', pattern: '' });
    const errors = { ...limitForm.errors, ...contactForm.errors } as Record<string, string>;

    const setLimit = (tier: Tier, kind: Kind, name: LimitName, value: number) =>
        limitForm.setData('tiers', {
            ...limitForm.data.tiers,
            [tier]: { ...limitForm.data.tiers[tier], [kind]: { ...limitForm.data.tiers[tier][kind], [name]: value } },
        });
    const saveLimits = (e: FormEvent) => {
        e.preventDefault();
        limitForm.put(route('admin.safety.settings.limits'), { preserveScroll: true });
    };
    const setRule = (index: number, patch: Partial<(typeof contactForm.data.rules)[number]>) =>
        contactForm.setData(
            'rules',
            contactForm.data.rules.map((rule, i) => (i === index ? { ...rule, ...patch } : rule)),
        );
    const saveContact = (e: FormEvent) => {
        e.preventDefault();
        contactForm.transform((data) => ({
            ...data,
            rules: data.rules.map((rule) => ({
                ...rule,
                must: rule.must
                    .split('\n')
                    .map((line) => line.trim())
                    .filter(Boolean),
                must_not: rule.must_not
                    .split('\n')
                    .map((line) => line.trim())
                    .filter(Boolean),
            })),
        }));
        contactForm.put(route('admin.safety.settings.contact'), { preserveScroll: true });
    };
    const reset = (part: 'limits' | 'contact') => router.post(route('admin.safety.settings.reset', part), {}, { preserveScroll: true });
    const runTest = (e: FormEvent) => {
        e.preventDefault();
        testForm.post(route('admin.safety.settings.test'), { preserveScroll: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Safety settings" />
            <PageBody width="wide">
                <PageHeader title="Safety" />
                <SafetyTabs current="settings" canConfigure />
                <p className="text-muted-foreground text-sm">
                    Nothing on this screen is shown to members. A member who meets a limit is told only that they are doing that too often and when to
                    try again. Each change is written to the{' '}
                    <Link href={route('admin.safety.history')} className="underline">
                        history
                    </Link>{' '}
                    with the values before and after, and can be put back from there.
                </p>

                <form onSubmit={saveLimits} className="flex flex-col gap-4">
                    <Panel
                        title="Posting limits"
                        description="How fast one person may post, for all their groups together. A person has a small allowance that comes back at a steady rate and can never be saved up beyond “At once”. The ceilings for an hour and a day are counted from the posts, so they cannot be saved up or reset."
                        actions={changed.limits ? <span className="text-xs">Changed from the starting values</span> : undefined}
                    >
                        <div className="flex flex-col gap-5">
                            {TIERS.map((tier) => (
                                <section key={tier.key} aria-labelledby={`tier-${tier.key}`} className="flex flex-col gap-3">
                                    <div>
                                        <h3 id={`tier-${tier.key}`} className="text-sm font-semibold">
                                            {tier.title}
                                        </h3>
                                        <p className="text-muted-foreground text-xs">{tier.help}</p>
                                    </div>
                                    {KINDS.map((kind) => {
                                        const current = limitForm.data.tiers[tier.key][kind.key];
                                        const reach = most(current);
                                        return (
                                            <Inset key={kind.key}>
                                                <p className="mb-2 text-sm font-medium">{kind.title}</p>
                                                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                                    {FIELDS.map((field) => (
                                                        <NumberField
                                                            key={field.key}
                                                            label={`${field.label}`}
                                                            value={current[field.key]}
                                                            bounds={bounds.limit[field.key]}
                                                            onChange={(value) => setLimit(tier.key, kind.key, field.key, value)}
                                                            error={errors[`tiers.${tier.key}.${kind.key}.${field.key}`]}
                                                        />
                                                    ))}
                                                </div>
                                                <p className="text-muted-foreground mt-2 text-xs" data-reach={`${tier.key}-${kind.key}`}>
                                                    The most one person could post: {reach.minute} in the first minute, {reach.hour} in an hour,{' '}
                                                    {reach.day} in a day.
                                                </p>
                                            </Inset>
                                        );
                                    })}
                                </section>
                            ))}
                        </div>
                    </Panel>

                    <Panel title="When an account moves up a tier">
                        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            {THRESHOLDS.map((threshold, i) => (
                                <NumberField
                                    key={`${threshold.key}-${i}`}
                                    label={threshold.label}
                                    value={limitForm.data.thresholds[threshold.key]}
                                    bounds={bounds.threshold[threshold.key]}
                                    onChange={(value) => limitForm.setData('thresholds', { ...limitForm.data.thresholds, [threshold.key]: value })}
                                    error={errors[`thresholds.${threshold.key}`]}
                                />
                            ))}
                            <NumberField
                                label="Longest wait asked for after repeated refusals (seconds)"
                                value={limitForm.data.longest_wait_seconds}
                                bounds={[60, 3600]}
                                onChange={(value) => limitForm.setData('longest_wait_seconds', value)}
                                error={errors.longest_wait_seconds}
                            />
                            <NumberField
                                label="The same words twice within (minutes)"
                                value={limitForm.data.duplicate_minutes}
                                bounds={[1, 1440]}
                                onChange={(value) => limitForm.setData('duplicate_minutes', value)}
                                error={errors.duplicate_minutes}
                            />
                            <NumberField
                                label="for texts of at least (characters)"
                                value={limitForm.data.duplicate_min_length}
                                bounds={[5, 500]}
                                onChange={(value) => limitForm.setData('duplicate_min_length', value)}
                                error={errors.duplicate_min_length}
                            />
                        </div>
                        <p className="text-muted-foreground mt-2 text-xs">
                            A tier that has earned more trust cannot be allowed less than the tier below it.
                        </p>
                    </Panel>

                    <Panel
                        title="Joining with a code"
                        description="The form people use to join a group by code, before they have an account. Many people at one meeting share one internet address."
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <NumberField
                                label="Most from one internet address in an hour"
                                value={limitForm.data.join.per_address_hour}
                                bounds={[1, 1000]}
                                onChange={(value) => limitForm.setData('join', { ...limitForm.data.join, per_address_hour: value })}
                                error={errors['join.per_address_hour']}
                            />
                            <NumberField
                                label="Most for one email address in an hour"
                                help="This is the limit that stops the form being used to send mail to someone else."
                                value={limitForm.data.join.per_email_hour}
                                bounds={[1, 50]}
                                onChange={(value) => limitForm.setData('join', { ...limitForm.data.join, per_email_hour: value })}
                                error={errors['join.per_email_hour']}
                            />
                        </div>
                        <p className="text-muted-foreground mt-2 text-xs">
                            Starting values: {defaults.join.per_address_hour} and {defaults.join.per_email_hour}. They apply from the next request.
                        </p>
                    </Panel>

                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={limitForm.processing}>
                            Save the limits
                        </Button>
                        {changed.limits && (
                            <Button type="button" variant="outline" onClick={() => reset('limits')}>
                                Put back the starting values
                            </Button>
                        )}
                    </div>
                </form>

                <form onSubmit={saveContact} className="flex flex-col gap-4">
                    <Panel
                        title="Contact details in new accounts’ posts"
                        description="A topic or reply from a new account that holds an email address, a web address or a phone number is held. It looks posted to its author and is seen by no one else until a reviewer approves it."
                        actions={changed.contact ? <span className="text-xs">Changed from the starting values</span> : undefined}
                    >
                        <div className="grid gap-3 sm:grid-cols-2">
                            <NumberField
                                label="An account is new for its first (hours)"
                                value={contactForm.data.new_account_hours}
                                bounds={[0, 720]}
                                onChange={(value) => contactForm.setData('new_account_hours', value)}
                                error={errors.new_account_hours}
                            />
                            <NumberField
                                label="and until it has this many posts kept"
                                value={contactForm.data.new_account_posts}
                                bounds={[0, 100]}
                                onChange={(value) => contactForm.setData('new_account_posts', value)}
                                error={errors.new_account_posts}
                            />
                        </div>
                        <p className="text-muted-foreground mt-2 text-xs">
                            Not held: administrators, reviewers, and anyone who runs or moderates a group.
                        </p>
                        <label className="mt-3 grid gap-1 text-xs">
                            <span>Web addresses that are allowed (one host a line, such as library.example.gov)</span>
                            <Textarea
                                rows={3}
                                value={contactForm.data.allowed_hosts}
                                onChange={(e) => contactForm.setData('allowed_hosts', e.target.value)}
                            />
                            <span className="text-muted-foreground">Always allowed: {ownHosts.join(', ')}.</span>
                            <InputError message={errors.allowed_hosts} />
                        </label>
                    </Panel>

                    <Panel
                        title="Where it applies"
                        description="Contact details (from a new account) and offensive words (from anyone but a reviewer) are looked for in these kinds of text. A kind that is switched off is not checked. A profile introduction or an introduction in a group that is held leaves the old text live until a reviewer approves the new one; its writer is shown the new text."
                    >
                        <div className="grid gap-2 sm:grid-cols-2">
                            {contact.surfaces.map((surface) => (
                                <label key={surface.key} className="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        checked={contactForm.data.surfaces[surface.key] ?? true}
                                        onCheckedChange={(on) =>
                                            contactForm.setData('surfaces', { ...contactForm.data.surfaces, [surface.key]: on === true })
                                        }
                                    />
                                    <span>{surface.label}</span>
                                </label>
                            ))}
                        </div>
                    </Panel>

                    <Panel
                        title="Offensive words"
                        description="A text that holds one of these words is held for review in the same way, from any account except a reviewer. The writer is told nothing."
                    >
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={contactForm.data.language_on}
                                onCheckedChange={(on) => contactForm.setData('language_on', on === true)}
                            />
                            <span>Hold text that holds one of these words</span>
                        </label>
                        <label className="mt-3 grid gap-1 text-xs">
                            <span>Words and phrases, one a line</span>
                            <Textarea
                                rows={8}
                                value={contactForm.data.language_words}
                                onChange={(e) => contactForm.setData('language_words', e.target.value)}
                            />
                            <span className="text-muted-foreground">
                                Whole words are matched, so “ass” is not found in “class”. End a word with * to match longer words too: “fuck*” finds
                                “fucking”. Capitals, repeated letters, dots or dashes between letters, and digits used for letters (“sh1t”) are read
                                through. Use 3 to 40 letters or digits a line, up to 300 lines. Words that are slurs are not in the starting list; add
                                the ones you want held.
                            </span>
                            <InputError message={errors.language_words} />
                        </label>
                    </Panel>

                    <Panel
                        title="Patterns"
                        description="Regular expressions, matched without regard to capitals after the text has been tidied (hidden characters removed, “(at)” and “(dot)” read as @ and a dot). A pattern is saved only if it matches every line under “Must match”, none under “Must not match”, and is quick on long text."
                    >
                        <div className="flex flex-col gap-4">
                            {contactForm.data.rules.map((rule, index) => (
                                <Inset key={`${rule.key}-${index}`}>
                                    <div className="flex flex-wrap items-center gap-3">
                                        <label className="flex items-center gap-2 text-sm">
                                            <Checkbox checked={rule.enabled} onCheckedChange={(on) => setRule(index, { enabled: on === true })} />
                                            <span className="font-medium">{rule.enabled ? 'On' : 'Off'}</span>
                                        </label>
                                        <label className="grid min-w-48 flex-1 gap-1 text-xs">
                                            <span>Name</span>
                                            <Input value={rule.label} maxLength={80} onChange={(e) => setRule(index, { label: e.target.value })} />
                                            <InputError message={errors[`rules.${index}.label`]} />
                                        </label>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() =>
                                                contactForm.setData(
                                                    'rules',
                                                    contactForm.data.rules.filter((_, i) => i !== index),
                                                )
                                            }
                                        >
                                            Remove
                                        </Button>
                                    </div>
                                    <label className="mt-2 grid gap-1 text-xs">
                                        <span>Pattern</span>
                                        <Textarea
                                            className="font-mono text-xs"
                                            rows={2}
                                            value={rule.pattern}
                                            onChange={(e) => setRule(index, { pattern: e.target.value })}
                                        />
                                        <InputError message={errors[`rules.${index}.pattern`]} />
                                    </label>
                                    <div className="mt-2 grid gap-3 sm:grid-cols-2">
                                        <label className="grid gap-1 text-xs">
                                            <span>Must match (one example a line)</span>
                                            <Textarea rows={3} value={rule.must} onChange={(e) => setRule(index, { must: e.target.value })} />
                                        </label>
                                        <label className="grid gap-1 text-xs">
                                            <span>Must not match (one example a line)</span>
                                            <Textarea rows={3} value={rule.must_not} onChange={(e) => setRule(index, { must_not: e.target.value })} />
                                        </label>
                                    </div>
                                </Inset>
                            ))}
                            <div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        contactForm.setData('rules', [
                                            ...contactForm.data.rules,
                                            {
                                                key: `custom_${contactForm.data.rules.length + 1}`,
                                                label: 'New pattern',
                                                enabled: false,
                                                pattern: '',
                                                must: '',
                                                must_not: '',
                                            },
                                        ])
                                    }
                                >
                                    Add a pattern
                                </Button>
                            </div>
                            <InputError message={errors.rules} />
                        </div>
                    </Panel>

                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={contactForm.processing}>
                            Save the contact-detail settings
                        </Button>
                        {changed.contact && (
                            <Button type="button" variant="outline" onClick={() => reset('contact')}>
                                Put back the starting values
                            </Button>
                        )}
                    </div>
                </form>

                <Panel
                    title="Try some text"
                    description="Shows what the saved patterns find in it, and the text as the patterns read it. Nothing is posted or saved."
                >
                    <form onSubmit={runTest} className="flex flex-col gap-3">
                        <label className="grid gap-1 text-xs">
                            <span>Text</span>
                            <Textarea rows={3} value={testForm.data.text} onChange={(e) => testForm.setData('text', e.target.value)} />
                            <InputError message={testForm.errors.text} />
                        </label>
                        <label className="grid gap-1 text-xs">
                            <span>A pattern that is not saved yet (optional)</span>
                            <Input
                                className="font-mono text-xs"
                                value={testForm.data.pattern}
                                onChange={(e) => testForm.setData('pattern', e.target.value)}
                            />
                        </label>
                        <div>
                            <Button type="submit" variant="outline" disabled={testForm.processing}>
                                Try it
                            </Button>
                        </div>
                    </form>
                    {testResult && (
                        <div className="mt-3 flex flex-col gap-2 text-sm" data-test-result>
                            <p>
                                <strong>
                                    {testResult.hits.length === 0
                                        ? 'The saved patterns find nothing; this would not be held.'
                                        : `This would be held: ${testResult.hits.join(', ')}.`}
                                </strong>
                            </p>
                            {testResult.draft && (
                                <p>
                                    {testResult.draft.error
                                        ? `The pattern cannot be used: ${testResult.draft.error}`
                                        : testResult.draft.matched
                                          ? 'The pattern you typed matches this text.'
                                          : 'The pattern you typed does not match this text.'}
                                </p>
                            )}
                            <p className="text-muted-foreground text-xs">As the patterns read it:</p>
                            <pre className="bg-muted overflow-x-auto rounded-lg px-3 py-2 font-sans text-xs break-words whitespace-pre-wrap">
                                {testResult.tidied}
                            </pre>
                        </div>
                    )}
                </Panel>
            </PageBody>
        </AppLayout>
    );
}
