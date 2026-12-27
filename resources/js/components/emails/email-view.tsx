import { Button } from '@/components/ui/button';
import { useState } from 'react';

type View = 'computer' | 'phone' | 'text';

const VIEWS: { id: View; label: string }[] = [
    { id: 'computer', label: 'Computer' },
    { id: 'phone', label: 'Phone' },
    { id: 'text', label: 'Plain text' },
];

/** An email as it arrives: at the width of a computer or a phone, or its plain-text version. `children` stand before the choice. */
export function EmailView({
    title,
    subject,
    html,
    text,
    children,
}: {
    title: string;
    subject: string;
    html: string;
    text: string;
    children?: React.ReactNode;
}) {
    const [view, setView] = useState<View>('computer');

    return (
        <>
            <div className="mb-4 flex flex-wrap items-end gap-4">
                {children}
                <div role="group" aria-label="Show as" className="flex flex-wrap gap-2">
                    {VIEWS.map((option) => (
                        <Button
                            key={option.id}
                            type="button"
                            variant={view === option.id ? 'default' : 'outline'}
                            aria-pressed={view === option.id}
                            onClick={() => setView(option.id)}
                        >
                            {option.label}
                        </Button>
                    ))}
                </div>
            </div>
            <p className="mb-3 text-sm break-words">
                <span className="font-medium">Subject:</span> {subject}
            </p>
            {view === 'text' ? (
                <pre className="bg-muted max-h-160 overflow-auto rounded-lg p-4 text-sm break-words whitespace-pre-wrap">{text}</pre>
            ) : (
                // No permissions: the email cannot run scripts, open a window or reach this page.
                <iframe
                    sandbox=""
                    srcDoc={html}
                    title={`${title}, as it arrives`}
                    className="block h-160 max-w-full rounded-lg border bg-white"
                    style={{ width: view === 'phone' ? 375 : '100%' }}
                />
            )}
        </>
    );
}

/** Which of an email's versions is shown. */
export function VersionSelect({
    value,
    versions,
    onChange,
}: {
    value: string;
    versions: { id: string; label: string }[];
    onChange: (id: string) => void;
}) {
    if (versions.length < 2) return null;

    return (
        <label className="grid max-w-full gap-1 text-sm">
            <span className="font-medium">Version</span>
            <select
                value={value}
                onChange={(e) => onChange(e.target.value)}
                className="border-input bg-card h-10 max-w-full rounded-md border px-2 text-sm"
            >
                {versions.map((option) => (
                    <option key={option.id} value={option.id}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );
}

/** The parts of an email that are filled in. */
export function ValueTable({ values, required = [] }: { values: { name: string; about: string; sample: string }[]; required?: string[] }) {
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
                <thead className="bg-muted text-xs">
                    <tr>
                        <th scope="col" className="px-3 py-2">
                            Name
                        </th>
                        <th scope="col" className="px-3 py-2">
                            What it is
                        </th>
                        <th scope="col" className="px-3 py-2">
                            Sample
                        </th>
                    </tr>
                </thead>
                <tbody className="divide-border divide-y">
                    {values.map((value) => (
                        <tr key={value.name} className="align-top">
                            <td className="px-3 py-2 font-mono text-xs">{`{${value.name}}`}</td>
                            <td className="px-3 py-2">
                                {value.about}
                                {required.includes(value.name) && <strong className="block font-medium">This has to stay.</strong>}
                            </td>
                            <td className="text-muted-foreground px-3 py-2 break-words">
                                {value.sample === '' ? 'Nothing in this version' : value.sample}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
