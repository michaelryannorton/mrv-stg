import { Flash } from '@/components/groups/flash';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Panel } from '@/components/layout/panel';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface ProfileProps {
    profile: { display_name: string; blurb: string; is_public: boolean };
    blurb_limit: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Public profile', href: '/curate/profile' },
];

export default function CuratorProfile({ profile, blurb_limit }: ProfileProps) {
    const { data, setData, put, processing, errors } = useForm({
        display_name: profile.display_name,
        blurb: profile.blurb,
        is_public: profile.is_public,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('curate.profile.update'), { preserveScroll: true });
    };

    // Line breaks count as one character, as the server counts them.
    const used = data.blurb.replace(/\r\n/g, '\n').trim().length;
    const over = used > blurb_limit;

    return (
        <MemberLayout breadcrumbs={breadcrumbs} activeId="channels">
            <Head title="Public profile" />

            <PageBody>
                <PageHeader
                    title="Public profile"
                    facts="This is the short introduction readers see next to the channels you curate on the website. It is separate from your account settings (name, email, password)."
                />
                <Flash />
                <Panel>
                    <form onSubmit={submit} className="flex flex-col gap-4">
                        <div className="grid gap-2">
                            <Label htmlFor="display_name">Name shown to readers</Label>
                            <Input
                                id="display_name"
                                value={data.display_name}
                                onChange={(e) => setData('display_name', e.target.value)}
                                maxLength={100}
                                required
                            />
                            <InputError message={errors.display_name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="blurb">About you</Label>
                            <Textarea id="blurb" rows={5} value={data.blurb} onChange={(e) => setData('blurb', e.target.value)} />
                            <div className={`text-xs ${over ? 'text-destructive' : 'text-muted-foreground'}`}>
                                {used} of {blurb_limit} characters
                            </div>
                            <InputError message={errors.blurb} />
                        </div>

                        <label className="flex items-start gap-2 text-sm">
                            <Checkbox
                                checked={data.is_public}
                                onCheckedChange={(checked) => setData('is_public', checked === true)}
                                className="mt-0.5"
                            />
                            <span>
                                Show this profile on my channels&apos; public pages
                                <span className="text-muted-foreground block text-xs">
                                    Nothing from this profile is shown publicly unless this box is checked.
                                </span>
                            </span>
                        </label>

                        <div>
                            <Button type="submit" disabled={processing || over}>
                                Save profile
                            </Button>
                        </div>
                    </form>
                </Panel>
            </PageBody>
        </MemberLayout>
    );
}
