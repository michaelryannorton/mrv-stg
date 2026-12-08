import { selectClass } from '@/components/arts/shared';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    dayOf,
    monthDay,
    monthOf,
    MONTHS,
    newDay,
    newSeason,
    withKind,
    type MarketOptions,
    type Season,
    type SeasonDay,
} from '@/lib/mrv/market-form';

type Errors = Record<string, string>;

/** One end of a season that repeats each year: a month and a day. */
function MonthDay({
    id,
    label,
    value,
    end,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    end: 'from' | 'to';
    onChange: (v: string) => void;
}) {
    return (
        <div className="flex flex-col gap-1">
            <Label htmlFor={`${id}-month`}>{label}</Label>
            <div className="flex gap-2">
                <select
                    id={`${id}-month`}
                    className={selectClass}
                    value={monthOf(value)}
                    onChange={(e) => onChange(monthDay(e.target.value, dayOf(value), end))}
                >
                    <option value="">Month</option>
                    {MONTHS.map((name, i) => (
                        <option key={name} value={String(i + 1).padStart(2, '0')}>
                            {name}
                        </option>
                    ))}
                </select>
                <Input
                    aria-label={`${label}, day of the month`}
                    className="w-20"
                    type="number"
                    min={1}
                    max={31}
                    value={dayOf(value)}
                    onChange={(e) => onChange(monthDay(monthOf(value), e.target.value, end))}
                />
            </div>
        </div>
    );
}

export function SeasonsFields({
    seasons,
    options,
    errors,
    onChange,
}: {
    seasons: Season[];
    options: MarketOptions;
    errors: Errors;
    onChange: (seasons: Season[]) => void;
}) {
    const set = (i: number, season: Season) => onChange(seasons.map((s, n) => (n === i ? season : s)));
    const setDay = (i: number, j: number, day: SeasonDay) => set(i, { ...seasons[i], days: seasons[i].days.map((d, n) => (n === j ? day : d)) });

    return (
        <div className="flex flex-col gap-3">
            <InputError message={errors.seasons} />
            {seasons.map((season, i) => (
                <fieldset key={i} className="flex flex-col gap-3 rounded-md border p-3">
                    <legend className="px-1 text-sm font-medium">Season {i + 1}</legend>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="flex flex-col gap-1">
                            <Label htmlFor={`kind-${i}`}>When</Label>
                            <select
                                id={`kind-${i}`}
                                className={selectClass}
                                value={season.kind}
                                onChange={(e) => set(i, withKind(season, e.target.value as Season['kind']))}
                            >
                                {Object.entries(options.kinds).map(([value, label]) => (
                                    <option key={value} value={value}>
                                        {label}
                                    </option>
                                ))}
                            </select>
                        </div>
                        <div className="flex flex-col gap-1">
                            <Label htmlFor={`label-${i}`}>Name for this season (ours only)</Label>
                            <Input id={`label-${i}`} value={season.label} onChange={(e) => set(i, { ...season, label: e.target.value })} />
                        </div>
                    </div>

                    {season.kind === 'yearly' && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <MonthDay
                                id={`from-${i}`}
                                label="Opens"
                                end="from"
                                value={season.from}
                                onChange={(from) => set(i, { ...season, from })}
                            />
                            <MonthDay id={`to-${i}`} label="Closes" end="to" value={season.to} onChange={(to) => set(i, { ...season, to })} />
                        </div>
                    )}
                    {season.kind === 'dated' && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="flex flex-col gap-1">
                                <Label htmlFor={`first-${i}`}>First date</Label>
                                <Input
                                    id={`first-${i}`}
                                    type="date"
                                    value={season.from}
                                    onChange={(e) => set(i, { ...season, from: e.target.value })}
                                />
                            </div>
                            <div className="flex flex-col gap-1">
                                <Label htmlFor={`last-${i}`}>Last date</Label>
                                <Input id={`last-${i}`} type="date" value={season.to} onChange={(e) => set(i, { ...season, to: e.target.value })} />
                            </div>
                        </div>
                    )}
                    <InputError message={errors[`seasons.${i}.from`] ?? errors[`seasons.${i}.to`]} />

                    {season.days.map((day, j) => (
                        <div key={j} className="flex flex-col gap-1">
                            <div className="flex flex-wrap items-end gap-2">
                                <div className="flex flex-col gap-1">
                                    <Label htmlFor={`day-${i}-${j}`}>Day</Label>
                                    <select
                                        id={`day-${i}-${j}`}
                                        className={selectClass}
                                        value={day.day}
                                        onChange={(e) => setDay(i, j, { ...day, day: e.target.value })}
                                    >
                                        {options.days.map((name) => (
                                            <option key={name}>{name}</option>
                                        ))}
                                    </select>
                                </div>
                                <div className="flex flex-col gap-1">
                                    <Label htmlFor={`opens-${i}-${j}`}>Opens</Label>
                                    <Input
                                        id={`opens-${i}-${j}`}
                                        type="time"
                                        value={day.opens}
                                        onChange={(e) => setDay(i, j, { ...day, opens: e.target.value })}
                                    />
                                </div>
                                <div className="flex flex-col gap-1">
                                    <Label htmlFor={`closes-${i}-${j}`}>Closes</Label>
                                    <Input
                                        id={`closes-${i}-${j}`}
                                        type="time"
                                        value={day.closes}
                                        onChange={(e) => setDay(i, j, { ...day, closes: e.target.value })}
                                    />
                                </div>
                                {season.days.length > 1 && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={() => set(i, { ...season, days: season.days.filter((_, n) => n !== j) })}
                                    >
                                        Remove day
                                    </Button>
                                )}
                            </div>
                            <InputError
                                message={
                                    errors[`seasons.${i}.days.${j}.opens`] ??
                                    errors[`seasons.${i}.days.${j}.closes`] ??
                                    errors[`seasons.${i}.days.${j}.day`]
                                }
                            />
                        </div>
                    ))}
                    <InputError message={errors[`seasons.${i}.days`]} />

                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            onClick={() => set(i, { ...season, days: [...season.days, newDay(options.days)] })}
                        >
                            Add a day
                        </Button>
                        {seasons.length > 1 && (
                            <Button type="button" variant="ghost" size="sm" onClick={() => onChange(seasons.filter((_, n) => n !== i))}>
                                Remove season
                            </Button>
                        )}
                    </div>
                </fieldset>
            ))}
            <div>
                <Button type="button" variant="outline" size="sm" onClick={() => onChange([...seasons, newSeason(options.days)])}>
                    Add a season
                </Button>
            </div>
        </div>
    );
}
