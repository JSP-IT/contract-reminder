<?php

namespace App\Support;

/** CSV output that spreadsheet programs open safely. */
final class Csv
{
    /**
     * Neutralizes values that a spreadsheet would treat as a formula ("=", "+", "-", "@", tab, carriage return) by
     * prefixing them with an apostrophe (CSV injection).
     */
    public static function cell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }

    /**
     * @param  resource  $handle
     * @param  list<mixed>  $row
     */
    public static function write($handle, array $row, string $delimiter): void
    {
        fputcsv($handle, array_map(self::cell(...), $row), $delimiter, '"', '');
    }

    /** Semicolons for Finnish (spreadsheets use the comma as the decimal separator), commas otherwise. */
    public static function delimiterFor(string $locale): string
    {
        return $locale === 'fi' ? ';' : ',';
    }
}
