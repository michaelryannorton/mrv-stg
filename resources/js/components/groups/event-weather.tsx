import { t } from '@/lib/i18n';
import { AQI_BANDS, bandFor } from '@/lib/mrv/air-quality';

export interface Weather {
    town: string;
    date: string;
    typical: { high: number; low: number; from: number; to: number } | null;
    now: { at: string; temp: number; condition: string | null; wind: number | null; alerts: string | null } | null;
    air: { aqi: number; date: string } | null;
}

/** What is known about the weather for an outdoor event: the record for the date and, close to it, today's readings. */
export function EventWeather({ weather }: { weather: Weather }) {
    const { town, date, typical, now, air } = weather;

    return (
        <section className="flex flex-col gap-1">
            <h2 className="text-lg font-medium">{t('weather.heading', { town })}</h2>
            {typical && <p>{t('weather.typical', { date, high: typical.high, low: typical.low })}</p>}
            {typical && <p className="text-muted-foreground text-sm">{t('weather.record', { from: typical.from, to: typical.to })}</p>}
            {now && (
                <p>
                    {t('weather.now', { time: now.at, temp: now.temp })}
                    {now.condition && `, ${now.condition}`}
                    {now.wind !== null && `, ${t('weather.wind', { speed: now.wind })}`}
                </p>
            )}
            {now?.alerts && <p className="font-medium">{t('weather.alerts', { alerts: now.alerts })}</p>}
            {air && <p>{t('weather.air', { aqi: air.aqi, band: bandFor(AQI_BANDS, air.aqi)?.name ?? '', date: air.date })}</p>}
            <p className="text-muted-foreground text-xs">
                {t('weather.noForecast')}{' '}
                <a href="https://open-meteo.com/" className="underline underline-offset-4" target="_blank" rel="noreferrer">
                    {t('weather.source')}
                </a>
            </p>
        </section>
    );
}
