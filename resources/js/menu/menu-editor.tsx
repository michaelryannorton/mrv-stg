import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { add, allLeaves, describe, moveTo, newId, placeOf, remove, shift, unusedBuiltIn, update, type Menu, type MenuItem } from '@/menu/model';
import { useState } from 'react';

// The list of items the header menu and the footer's link list are edited with: rows with a label, show or hide, up
// and down, where it sits, and remove; and the controls that add a page, a link or (for the header) a group.

export interface MadePage {
    id: number;
    name: string;
    address: string;
    live: boolean;
}

const selectClass = 'border-input bg-card h-9 rounded-md border px-3 text-sm w-full min-w-0';

/** The rows of a menu, a group's own rows beneath it. */
export function MenuRows({ menu, madePages, onChange, label }: { menu: Menu; madePages: MadePage[]; onChange: (menu: Menu) => void; label: string }) {
    const groups = menu.items.filter((item): item is Extract<MenuItem, { kind: 'group' }> => item.kind === 'group');
    const madeName = (id: number) => madePages.find((page) => page.id === id)?.name;

    return (
        <ul className="border-sidebar-border/70 dark:border-sidebar-border rounded-md border" aria-label={label}>
            {menu.items.map((item) => (
                <li key={item.id} className="border-sidebar-border/70 dark:border-sidebar-border border-b p-3 last:border-b-0">
                    <Row item={item} menu={menu} groups={groups} madePages={madePages} madeName={madeName} onChange={onChange} />
                    {item.kind === 'group' && (
                        <ul className="mt-2 ml-6 border-l pl-3" aria-label={`Items in ${item.label}`}>
                            {item.children.map((child) => (
                                <li key={child.id} className="py-2">
                                    <Row item={child} menu={menu} groups={groups} madePages={madePages} madeName={madeName} onChange={onChange} />
                                </li>
                            ))}
                            {item.children.length === 0 && (
                                <li className="text-muted-foreground py-2 text-sm">Empty. A group with nothing in it is not shown.</li>
                            )}
                        </ul>
                    )}
                </li>
            ))}
        </ul>
    );
}

function Row({
    item,
    menu,
    groups,
    madePages,
    madeName,
    onChange,
}: {
    item: MenuItem;
    menu: Menu;
    groups: Extract<MenuItem, { kind: 'group' }>[];
    madePages: MadePage[];
    madeName: (id: number) => string | undefined;
    onChange: (menu: Menu) => void;
}) {
    const place = placeOf(menu, item.id);
    const made = item.kind === 'made' ? madePages.find((page) => page.id === item.page) : undefined;
    const name = item.label || 'this item';

    return (
        <div className="flex flex-wrap items-end gap-x-3 gap-y-2">
            <div className="grid min-w-40 flex-1 gap-1">
                <Label htmlFor={`label-${item.id}`}>Label</Label>
                <Input
                    id={`label-${item.id}`}
                    value={item.label}
                    maxLength={40}
                    onChange={(event) => onChange(update(menu, item.id, { label: event.target.value }))}
                />
            </div>
            <div className="text-muted-foreground order-last grid basis-full gap-1 text-sm break-words">
                {describe(item, madeName)}
                {item.kind === 'link' && (
                    <>
                        <Label htmlFor={`url-${item.id}`} className="sr-only">
                            Address for {name}
                        </Label>
                        <Input
                            id={`url-${item.id}`}
                            value={item.url}
                            onChange={(event) => onChange(update(menu, item.id, { url: event.target.value }))}
                        />
                    </>
                )}
                {item.kind === 'made' && made && !made.live && <Badge variant="outline"> Not published, so not shown yet</Badge>}
                {item.kind === 'made' && !made && <Badge variant="outline"> The page is gone</Badge>}
            </div>
            <label className="flex items-center gap-2 pb-2 text-sm">
                <input
                    type="checkbox"
                    checked={!item.hidden}
                    onChange={(event) => onChange(update(menu, item.id, { hidden: !event.target.checked }))}
                />
                Show<span className="sr-only"> {name}</span>
            </label>
            <div className="flex gap-1 pb-0.5">
                <Button size="sm" variant="outline" aria-label={`Move ${name} up`} onClick={() => onChange(shift(menu, item.id, -1))}>
                    Up
                </Button>
                <Button size="sm" variant="outline" aria-label={`Move ${name} down`} onClick={() => onChange(shift(menu, item.id, 1))}>
                    Down
                </Button>
            </div>
            {item.kind !== 'group' && groups.length > 0 && (
                <div className="grid max-w-full min-w-0 gap-1">
                    <Label htmlFor={`move-${item.id}`} className="text-xs">
                        In
                    </Label>
                    <select
                        id={`move-${item.id}`}
                        className={selectClass}
                        value={place ?? ''}
                        aria-label={`Where ${name} sits`}
                        onChange={(event) => onChange(moveTo(menu, item.id, event.target.value === '' ? null : event.target.value))}
                    >
                        <option value="">Across the top</option>
                        {groups.map((group) => (
                            <option key={group.id} value={group.id}>
                                In {group.label || 'a group'}
                            </option>
                        ))}
                    </select>
                </div>
            )}
            <Button size="sm" variant="secondary" aria-label={`Remove ${name} from the menu`} onClick={() => onChange(remove(menu, item.id))}>
                Remove
            </Button>
        </div>
    );
}

export function AddItems({
    menu,
    madePages,
    onChange,
    allowGroups = true,
}: {
    menu: Menu;
    madePages: MadePage[];
    onChange: (menu: Menu) => void;
    allowGroups?: boolean;
}) {
    const [choice, setChoice] = useState('');
    const [group, setGroup] = useState('');
    const [linkLabel, setLinkLabel] = useState('');
    const [linkUrl, setLinkUrl] = useState('');

    const unused = unusedBuiltIn(menu);
    const usedMade = new Set(allLeaves(menu).flatMap((item) => (item.kind === 'made' ? [item.page] : [])));
    const freeMade = madePages.filter((page) => !usedMade.has(page.id));

    const addChoice = () => {
        if (choice.startsWith('page:')) {
            const id = choice.slice(5);
            const page = unused.find((p) => p.id === id);
            if (page) onChange(add(menu, { id: newId(menu, id), kind: 'page', page: id, label: page.label, hidden: false }));
        } else if (choice.startsWith('made:')) {
            const id = Number(choice.slice(5));
            const page = freeMade.find((p) => p.id === id);
            if (page) onChange(add(menu, { id: newId(menu, 'made'), kind: 'made', page: id, label: page.name, hidden: false }));
        }
        setChoice('');
    };

    return (
        <div className="border-sidebar-border/70 dark:border-sidebar-border flex flex-col gap-4 rounded-md border p-4">
            <h2 className="font-semibold">Add to the menu</h2>
            <div className="flex flex-wrap items-end gap-2">
                <div className="grid max-w-full min-w-0 gap-1">
                    <Label htmlFor="add-page">A page</Label>
                    <select id="add-page" className={selectClass} value={choice} onChange={(event) => setChoice(event.target.value)}>
                        <option value="">Choose a page</option>
                        {unused.length > 0 && (
                            <optgroup label="Pages of the site">
                                {unused.map((page) => (
                                    <option key={page.id} value={`page:${page.id}`}>
                                        {page.label}
                                    </option>
                                ))}
                            </optgroup>
                        )}
                        {freeMade.length > 0 && (
                            <optgroup label="Pages you made">
                                {freeMade.map((page) => (
                                    <option key={page.id} value={`made:${page.id}`}>
                                        {page.name} ({page.address})
                                    </option>
                                ))}
                            </optgroup>
                        )}
                    </select>
                </div>
                <Button variant="secondary" disabled={choice === ''} onClick={addChoice}>
                    Add the page
                </Button>
            </div>

            <div className="flex flex-wrap items-end gap-2">
                <div className="grid gap-1">
                    <Label htmlFor="add-link-label">A link: label</Label>
                    <Input id="add-link-label" value={linkLabel} maxLength={40} onChange={(event) => setLinkLabel(event.target.value)} />
                </div>
                <div className="grid gap-1">
                    <Label htmlFor="add-link-url">Address (/page or https://…)</Label>
                    <Input id="add-link-url" value={linkUrl} onChange={(event) => setLinkUrl(event.target.value)} />
                </div>
                <Button
                    variant="secondary"
                    disabled={linkLabel.trim() === '' || linkUrl.trim() === ''}
                    onClick={() => {
                        onChange(add(menu, { id: newId(menu, 'link'), kind: 'link', url: linkUrl.trim(), label: linkLabel.trim(), hidden: false }));
                        setLinkLabel('');
                        setLinkUrl('');
                    }}
                >
                    Add the link
                </Button>
            </div>

            {allowGroups && (
                <div className="flex flex-wrap items-end gap-2">
                    <div className="grid gap-1">
                        <Label htmlFor="add-group">A group (a dropdown): label</Label>
                        <Input id="add-group" value={group} maxLength={40} onChange={(event) => setGroup(event.target.value)} />
                    </div>
                    <Button
                        variant="secondary"
                        disabled={group.trim() === ''}
                        onClick={() => {
                            onChange(add(menu, { id: newId(menu, 'group'), kind: 'group', label: group.trim(), hidden: false, children: [] }));
                            setGroup('');
                        }}
                    >
                        Add the group
                    </Button>
                </div>
            )}
        </div>
    );
}
