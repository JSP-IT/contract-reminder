<?php

namespace App\Support;

use Carbon\CarbonInterface;
use NumberFormatter;

/** Locale-aware formatting of dates, amounts and day counts for the user interface and emails. */
final class Format
{
    public static function date(?CarbonInterface $date): string
    {
        if ($date === null) {
            return '–';
        }

        return app()->getLocale() === 'fi' ? $date->format('j.n.Y') : $date->format('j M Y');
    }

    /** Date and time (24-hour clock) in the application's time zone. */
    public static function dateTime(?CarbonInterface $time): string
    {
        if ($time === null) {
            return '–';
        }
        $local = $time->copy()->setTimezone(config('app.timezone'));

        return self::date($local).' '.$local->format('H:i');
    }

    /** Machine-readable date for <time datetime> and CSV files. */
    public static function iso(?CarbonInterface $date): string
    {
        return $date?->toDateString() ?? '';
    }

    public static function monthYear(CarbonInterface $date): string
    {
        return ucfirst($date->locale(app()->getLocale())->translatedFormat('F Y'));
    }

    public static function weekday(CarbonInterface $date): string
    {
        return $date->locale(app()->getLocale())->translatedFormat('D');
    }

    public static function money(?string $amount, ?string $currency): string
    {
        if ($amount === null || $currency === null) {
            return '–';
        }

        $formatter = new NumberFormatter(self::intlLocale(), NumberFormatter::CURRENCY);
        $formatted = $formatter->formatCurrency((float) $amount, $currency);

        return $formatted === false ? $amount.' '.$currency : $formatted;
    }

    /** A percentage such as a VAT rate: "25,5 %" in Finnish, "25.5%" in English. */
    public static function percent(?string $rate): string
    {
        if ($rate === null) {
            return '–';
        }
        $formatter = new NumberFormatter(self::intlLocale(), NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 2);
        $number = $formatter->format((float) $rate);
        if ($number === false) {
            $number = $rate;
        }

        return app()->getLocale() === 'fi' ? $number."\u{00A0}%" : $number.'%';
    }

    /** "in 5 days", "today", "3 days ago". */
    public static function daysFrom(int $days): string
    {
        return match (true) {
            $days === 0 => __('app.days.today'),
            $days > 0 => trans_choice('app.days.in', $days, ['count' => $days]),
            default => trans_choice('app.days.ago', -$days, ['count' => -$days]),
        };
    }

    /** Escapes Markdown syntax in user-written text placed in Markdown emails, so that it cannot add links or formatting. */
    public static function md(?string $text): string
    {
        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|<>~])/', '\\\\$1', (string) $text);
    }

    public static function intlLocale(): string
    {
        return app()->getLocale() === 'fi' ? 'fi_FI' : 'en_GB';
    }
}
