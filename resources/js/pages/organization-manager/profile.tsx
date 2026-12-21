import { Flash } from '@/components/groups/flash';
import { FormSection, SaveBar } from '@/components/layout/form-section';
import { PageBody, PageHeader } from '@/components/layout/page';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import MemberLayout from '@/layouts/member-layout';
import { Head, Link, useForm } from '@inertiajs/react';
import { FormEventHandler } from 'react';

interface Props {
    organization: { id: number; name: string; description: string | null; website_url: string | null; phone: string | null; email: string | null };
}

export default function OrganizationProfile({ organization }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        description: organization.description ?? '',
        website_url: organization.website_url ?? '',
        phone: organization.phone ?? '',
        email: organization.email ?? '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        put(route('my-organization.profile.update', organization.id));
    };

    return (
        <MemberLayout
            activeId="account"
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'My organization', href: '/my-organization' },
                { title: 'Profile', href: `/my-organization/${organization.id}/profile` },
            ]}
        >
            <Head title={`Profile — ${organization.name}`} />
            <PageBody>
                <PageHeader
                    title={organization.name}
                    facts="The name, the address used on the site and the verified mark stay with administrators. A change is live when you save."
                />
                <Flash />
                <form onSubmit={submit} className="flex flex-col gap-4">
                    <FormSection title="About the organization">
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="description">Description</Label>
                            <Textarea id="description" rows={6} value={data.description} onChange={(e) => setData('description', e.target.value)} />
                            {errors.description && <p className="text-destructive text-sm">{errors.description}</p>}
                        </div>
                        <div className="flex flex-col gap-1.5">
                            <Label htmlFor="website_url">Website</Label>
                            <Input id="website_url" value={data.website_url} onChange={(e) => setData('website_url', e.target.value)} />
                            {errors.website_url && <p className="text-destructive text-sm">{errors.website_url}</p>}
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="phone">Phone</Label>
                                <Input id="phone" value={data.phone} onChange={(e) => setData('phone', e.target.value)} />
                                {errors.phone && <p className="text-destructive text-sm">{errors.phone}</p>}
                            </div>
                            <div className="flex flex-col gap-1.5">
                                <Label htmlFor="email">Email</Label>
                                <Input id="email" value={data.email} onChange={(e) => setData('email', e.target.value)} />
                                {errors.email && <p className="text-destructive text-sm">{errors.email}</p>}
                            </div>
                        </div>
                    </FormSection>
                    <SaveBar problem={Object.keys(errors).length > 0 ? 'Something above was not accepted. Look for the line in red.' : undefined}>
                        <Button variant="outline" asChild>
                            <Link href={route('my-organization.index')}>Back to my organization</Link>
                        </Button>
                        <Button type="submit" disabled={processing}>
                            Save
                        </Button>
                    </SaveBar>
                </form>
            </PageBody>
        </MemberLayout>
    );
}
