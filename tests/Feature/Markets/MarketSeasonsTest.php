<?php

namespace Tests\Feature\Markets;

use App\Support\Markets\MarketSeasons;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The season rules at their edges: first and last days, New Year, dated seasons, closed dates and Pacific time. */
class MarketSeasonsTest extends TestCase
{
    /** @return array<string, mixed> */
    private function season(string $kind, ?string $from = null, ?string $to = null, string $day = 'Friday', string $opens = '16:00', string $closes = '19:00'): array
    {
        return ['kind' => $kind, 'label' => '', 'from' => $from, 'to' => $to, 'days' => [['day' => $day, 'opens' => $opens, 'closes' => $closes]]];
    }

    /** @return array<string, array{0: string, 1: ?string}> */
    public static function yearly(): array
    {
        return [
            'the day before' => ['2027-03-31', 'Out of season now. Usually opens April 1.'],
            'the first day' => ['2027-04-01', null],
            'the last day' => ['2027-09-30', null],
            'the day after' => ['2027-10-01', 'Out of season now. Usually opens April 1.'],
        ];
    }

    #[DataProvider('yearly')]
    public function test_a_repeating_season_includes_its_first_and_last_days(string $today, ?string $note): void
    {
        $this->assertSame($note, MarketSeasons::note([$this->season('yearly', '04-01', '09-30')], [], $today));
    }

    public function test_a_season_may_cross_new_year(): void
    {
        $winter = [$this->season('yearly', '11-01', '03-31')];

        foreach (['2026-11-01', '2026-12-31', '2027-01-01', '2027-03-31'] as $today) {
            $this->assertSame('in', MarketSeasons::state($winter, $today), $today);
        }
        $this->assertSame('out', MarketSeasons::state($winter, '2027-04-01'));
        $this->assertSame('Out of season now. Usually opens November 1.', MarketSeasons::note($winter, [], '2027-06-15'));
    }

    public function test_a_dated_season_before_during_and_after(): void
    {
        $dated = [$this->season('dated', '2027-04-02', '2027-10-29')];

        $this->assertSame('Season starts April 2, 2027.', MarketSeasons::note($dated, [], '2026-12-08'));
        $this->assertNull(MarketSeasons::note($dated, [], '2027-04-02'));
        $this->assertNull(MarketSeasons::note($dated, [], '2027-10-29'));
        $this->assertSame('ended', MarketSeasons::state($dated, '2027-10-30'));
        $this->assertSame('The 2027 season ended October 29. Next season’s dates are not listed yet.', MarketSeasons::note($dated, [], '2027-10-30'));
    }

    public function test_closed_dates_are_announced_in_the_two_weeks_before(): void
    {
        $seasons = [$this->season('all_year')];

        $this->assertNull(MarketSeasons::note($seasons, ['2027-07-02'], '2027-06-17'));
        $this->assertSame('Closed Friday, July 2.', MarketSeasons::note($seasons, ['2027-07-02'], '2027-06-18'));
        $this->assertSame('Closed Friday, July 2 and Friday, July 9.', MarketSeasons::note($seasons, ['2027-07-09', '2027-07-02'], '2027-07-02'));
        $this->assertNull(MarketSeasons::note($seasons, ['2027-07-02'], '2027-07-03'));
    }

    public function test_no_set_dates_says_nothing_about_the_season(): void
    {
        $this->assertSame('unknown', MarketSeasons::state([$this->season('open')], '2027-01-01'));
        $this->assertNull(MarketSeasons::note([$this->season('open')], [], '2027-01-01'));
    }

    public function test_today_is_the_pacific_date(): void
    {
        CarbonImmutable::setTestNow('2027-04-01 06:59:00 UTC');
        $this->assertSame('2027-03-31', MarketSeasons::today());
        CarbonImmutable::setTestNow('2027-04-01 07:00:00 UTC');
        $this->assertSame('2027-04-01', MarketSeasons::today());
        CarbonImmutable::setTestNow();
    }

    public function test_the_line_built_from_the_seasons(): void
    {
        $this->assertSame('Thursdays · 8 AM–Noon · Year-round', MarketSeasons::line([$this->season('all_year', day: 'Thursday', opens: '08:00', closes: '12:00')]));
        $this->assertSame('Tuesdays · 8:30 AM–1 PM · April–September', MarketSeasons::line([$this->season('yearly', '04-01', '09-30', 'Tuesday', '08:30', '13:00')]));
        $this->assertSame('Saturdays · 9 AM–1 PM · April 25–November 21, 2026', MarketSeasons::line([$this->season('dated', '2026-04-25', '2026-11-21', 'Saturday', '09:00', '13:00')]));
        $this->assertSame('Fridays · 4–7 PM April–October · 3–6 PM November–March', MarketSeasons::line([
            $this->season('yearly', '04-01', '10-31'),
            $this->season('yearly', '11-01', '03-31', opens: '15:00', closes: '18:00'),
        ]));
        $this->assertSame('Wednesdays · 3–7 PM', MarketSeasons::line([$this->season('open', day: 'Wednesday', opens: '15:00', closes: '19:00')]));
        $this->assertSame('Mondays · 4–7 PM · Year-round; Fridays · Noon–2 PM · Year-round', MarketSeasons::line([
            $this->season('all_year', day: 'Monday'),
            $this->season('all_year', opens: '12:00', closes: '14:00'),
        ]));
    }

    public function test_days_with_different_hours_keep_their_own_hours(): void
    {
        $days = fn (array ...$days) => ['kind' => 'all_year', 'label' => '', 'from' => null, 'to' => null, 'days' => $days];
        $thursday = ['day' => 'Thursday', 'opens' => '08:00', 'closes' => '12:00'];
        $saturday = ['day' => 'Saturday', 'opens' => '09:00', 'closes' => '13:00'];
        $sunday = ['day' => 'Sunday', 'opens' => '08:00', 'closes' => '12:00'];

        $this->assertSame('Thursdays 8 AM–Noon, Saturdays 9 AM–1 PM · Year-round', MarketSeasons::line([$days($thursday, $saturday)]));
        $this->assertSame('Thursdays and Sundays 8 AM–Noon, Saturdays 9 AM–1 PM · Year-round', MarketSeasons::line([$days($thursday, $saturday, $sunday)]));
        // Days with the same hours keep the short form.
        $this->assertSame('Thursdays and Sundays · 8 AM–Noon · Year-round', MarketSeasons::line([$days($thursday, $sunday)]));
        // A second season with the same days as a mixed one is written out in full.
        $this->assertSame(
            'Thursdays 8 AM–Noon, Saturdays 9 AM–1 PM · Year-round; Thursdays and Saturdays · 9 AM–1 PM · April–September',
            MarketSeasons::line([
                $days($thursday, $saturday),
                ['kind' => 'yearly', 'label' => '', 'from' => '04-01', 'to' => '09-30', 'days' => [['day' => 'Thursday', 'opens' => '09:00', 'closes' => '13:00'], $saturday]],
            ]),
        );
    }

    public function test_two_sets_of_hours_for_the_same_dates_are_warned_about(): void
    {
        $this->assertSame(
            ['Seasons 1 and 2 cover some of the same dates on the same day of the week.'],
            MarketSeasons::warnings([$this->season('yearly', '04-01', '11-30'), $this->season('yearly', '11-01', '03-31')]),
        );
        $this->assertSame([], MarketSeasons::warnings([$this->season('yearly', '04-01', '10-31'), $this->season('yearly', '11-01', '03-31')]));
        $this->assertSame([], MarketSeasons::warnings([$this->season('all_year', day: 'Monday'), $this->season('all_year')]));
    }
}
