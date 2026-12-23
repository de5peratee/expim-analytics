<?php

namespace App\Support;

use InvalidArgumentException;

final class Money
{
    /** Рубли из формы («900», «1250.50») переводятся в целые копейки без float-арифметики. */
    public static function toKopecks(int|float|string|null $rubles): int
    {
        if (is_int($rubles)) {
            return $rubles * 100;
        }

        $text = is_float($rubles) ? number_format($rubles, 2, '.', '') : trim((string) $rubles);
        if ($text === '') {
            return 0;
        }
        if (! preg_match('/^\d+(?:\.\d{1,2})?$/', $text)) {
            throw new InvalidArgumentException('Сумма должна быть числом с точностью до копеек.');
        }

        [$rub, $kop] = array_pad(explode('.', $text, 2), 2, '');

        return (int) $rub * 100 + (int) str_pad($kop, 2, '0');
    }
}
