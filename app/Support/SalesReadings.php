<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * "What this tells you" under the two charts on the Overview of the clinic owner's Sales
 * Reports: a few plain sentences about what the numbers show, written by simple rules.
 *
 * Like SalesSuggestions, the rules only read the finished report (SalesReport::build), so
 * they need no queries of their own and any set of numbers can be tested. These sentences
 * say what a chart shows; Smart suggestions say what to do about it.
 */
final class SalesReadings
{
    /** The best day (or month) is called a big share once it brings in this much (%) of the money… */
    public const BEST_SHARE = 30;

    /** …and there are at least this many days (or months) with payments to compare it with. */
    public const BEST_SHARE_MIN = 5;

    /** Services or supplies at this share (%) of the amount billed or more are "most of the money". */
    public const MOST = 50;

    /** Lines the clerk added by hand (Others) are mentioned from this share (%) of the amount billed. */
    public const OTHERS_SHARE = 10;

    /**
     * @param  array<string, mixed>  $report  everything SalesReport::build() worked out
     * @return array{revenue: list<string>, mix: list<string>}
     */
    public static function build(array $report): array
    {
        return [
            'revenue' => self::revenue($report),
            'mix' => self::mix($report),
        ];
    }

    // ─── Revenue over time ──────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $report
     * @return list<string>
     */
    private static function revenue(array $report): array
    {
        // Chart points up to now: the ones still ahead have no paid value.
        $soFar = collect($report['series'])->whereNotNull('paid')->values();
        $total = (float) $soFar->sum('paid');

        if ($total <= 0) {
            return [];
        }

        // hour (Today), day, or month (This year, long custom ranges).
        $unit = $report['unit'];

        return array_values(array_filter([
            // Hours with no payment are normal, so Today only names its best hour.
            $unit === 'hour' ? null : self::howOften($soFar, $total, $unit, $report['ongoing']),
            self::bestOne($soFar, $total, $unit),
            self::periodEnd($report, $total),
        ]));
    }

    /**
     * On how many days money came in, and about how much each of them brought. While the
     * range is still going, its last day is too, so that day counts only once it has a payment.
     *
     * @param  Collection<int, array<string, mixed>>  $soFar
     */
    private static function howOften(Collection $soFar, float $total, string $unit, bool $ongoing): ?string
    {
        $finished = $ongoing ? $soFar->slice(0, -1) : $soFar;
        $withMoney = $soFar->filter(fn (array $point) => $point['paid'] > 0)->count();
        $empty = $finished->filter(fn (array $point) => $point['paid'] <= 0)->count();
        $counted = $withMoney + $empty;

        if ($counted < 2) {
            return null;
        }

        // "on 20 of the 27 days so far", "during 2 of the 11 months"; "so far" only while it runs.
        [$on, $each] = $unit === 'day' ? ['on', 'on'] : ['during', 'in'];
        $soFarWords = $ongoing ? ' so far' : '';
        $average = self::peso($total / $withMoney);

        if ($empty === 0) {
            return "Money came in {$on} ".($counted === 2 ? 'both' : "all {$counted}")." {$unit}s{$soFarWords}, about {$average} a {$unit}.";
        }

        $why = $unit === 'day'
            ? 'the clinic was closed, or bills are not marked as paid yet'
            : 'the clinic was not billing in PawControl yet, or bills are not marked as paid yet';

        return ($withMoney === 1
            ? "Money came in {$on} only 1 of the {$counted} {$unit}s{$soFarWords}."
            : "Money came in {$on} {$withMoney} of the {$counted} {$unit}s{$soFarWords}, about {$average} {$each} each of those {$unit}s.")
            .($empty === 1 ? " The other {$unit} had" : " The other {$empty} {$unit}s had")
            ." no payments: {$why}.";
    }

    /**
     * The highest point of the chart ("The best hour was 10 AM – 11 AM", "The best day was
     * Thu, Nov 5"), and its share of the money when it stands out.
     *
     * @param  Collection<int, array<string, mixed>>  $soFar
     */
    private static function bestOne(Collection $soFar, float $total, string $unit): ?string
    {
        $withMoney = $soFar->filter(fn (array $point) => $point['paid'] > 0);

        if ($withMoney->count() < 2) {
            return null;
        }

        // On a tie, the earlier one.
        $best = $withMoney->reduce(fn (?array $top, array $point) => $top === null || $point['paid'] > $top['paid'] ? $point : $top);
        $share = $best['paid'] / $total * 100;
        $standsOut = $withMoney->count() >= self::BEST_SHARE_MIN && $share >= self::BEST_SHARE;

        return "The best {$unit} was {$best['label']}, with ".self::peso($best['paid']).'.'
            .($standsOut ? " That one {$unit} brought in ".self::percent($share).' of the money.' : '');
    }

    /**
     * Where the period should end if the days ahead go as expected (the dashed line). Only
     * when the forecast has enough history to draw that line.
     *
     * @param  array<string, mixed>  $report
     */
    private static function periodEnd(array $report, float $total): ?string
    {
        $ahead = collect($report['series'])->filter(fn (array $point) => $point['paid'] === null && $point['expected'] !== null);

        if ($ahead->isEmpty()) {
            return null;
        }

        // "About": to the nearest ₱100.
        $end = self::peso(round(($total + $ahead->sum('expected')) / 100) * 100);

        return match ($report['period']) {
            'week' => "If the rest of the week goes like past weeks, the week should end at about {$end}.",
            'year' => "If the rest of the year follows the trend of recent months, the year should end at about {$end}.",
            default => 'If the rest of '.CarbonImmutable::parse($report['today'])->format('F')." goes like past weeks, the month should end at about {$end}.",
        };
    }

    // ─── Where the money came from ──────────────────────────────────────────────

    /**
     * @param  array<string, mixed>  $report
     * @return list<string>
     */
    private static function mix(array $report): array
    {
        $mix = $report['mix'];

        if ($mix['billed'] <= 0) {
            return [];
        }

        return array_values(array_filter([
            self::mainSource($mix),
            self::addedByHand($mix),
            self::discounts($mix),
        ]));
    }

    /**
     * Whether services or supplies brought in most of the money, and what that means. When
     * the lines added by hand are the biggest part, addedByHand() says so instead.
     *
     * @param  array<string, float>  $mix
     */
    private static function mainSource(array $mix): ?string
    {
        // On a tie, services.
        $main = $mix['supplies'] > $mix['services'] ? 'supplies' : 'services';

        if ($mix['others'] > $mix[$main]) {
            return null;
        }

        $share = (int) round($mix[$main] / $mix['billed'] * 100);
        $name = ucfirst($main);

        if ($share < self::MOST) {
            return "{$name} brought in the biggest part, {$share}% of what was billed.";
        }

        $meaning = $main === 'services'
            ? "the vets' work: how many visits they can take matters most"
            : 'selling supplies: keeping the ones that sell in stock matters most';

        return $mix[$main] >= $mix['billed']
            ? "Everything billed was for {$main}, so the money comes from {$meaning}."
            : "{$name} brought in {$share}% of what was billed, so most of the money comes from {$meaning}.";
    }

    /**
     * Lines whose names are on neither list (Others): the clerk typed or renamed them. A big
     * share makes the split less exact, and adding the regular ones to a list fixes that.
     *
     * @param  array<string, float>  $mix
     */
    private static function addedByHand(array $mix): ?string
    {
        $share = (int) round($mix['others'] / $mix['billed'] * 100);

        if ($share < self::OTHERS_SHARE) {
            return null;
        }

        return self::peso($mix['others'])." ({$share}%) is on lines the clerk added by hand. "
            .'If some of them are regular charges, adding them to the Services or Medical Supplies list puts them in the right group.';
    }

    /** @param  array<string, float>  $mix */
    private static function discounts(array $mix): ?string
    {
        if ($mix['discounts'] <= 0) {
            return null;
        }

        return 'Discounts took '.self::peso($mix['discounts']).' off the bills, '
            .self::percent($mix['discounts'] / $mix['billed'] * 100).' of what was billed.';
    }

    // ─── Wording ────────────────────────────────────────────────────────────────

    /** ₱1,500 (whole pesos, like the rest of the report). */
    private static function peso(float|int $amount): string
    {
        return '₱'.number_format($amount);
    }

    /** "35%"; "less than 1%" for a share that rounds to 0. */
    private static function percent(float $share): string
    {
        $rounded = (int) round($share);

        return $rounded === 0 ? 'less than 1%' : "{$rounded}%";
    }
}
