<?php

namespace App\Support;

use DateTimeImmutable;

final class Format
{
    /** Копейки в строку «1 610 ₽» или «1 250,50 ₽». */
    public static function money(int $kopecks): string
    {
        $sign = $kopecks < 0 ? '−' : '';
        $abs = abs($kopecks);
        $rubles = intdiv($abs, 100);
        $cents = $abs % 100;

        $text = number_format($rubles, 0, ',', ' ');
        if ($cents !== 0) {
            $text .= ','.str_pad((string) $cents, 2, '0', STR_PAD_LEFT);
        }

        return $sign.$text.' ₽';
    }

    /** Маржа в процентах: «23,3 %»; при нулевой выручке «нет данных». */
    public static function margin(?float $value): string
    {
        if ($value === null) {
            return 'нет данных';
        }

        $sign = $value < 0 ? '−' : '';

        return $sign.number_format(abs($value), 1, ',', ' ').' %';
    }

    /** «2026-12-07» в «07.12.2026». */
    public static function day(string $ymd): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $ymd);

        return $date ? $date->format('d.m.Y') : $ymd;
    }
}
