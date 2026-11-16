<?php

namespace App\Support;

class Money
{
    /** Format an amount stored in paisa as taka, e.g. 10050 becomes "৳100.50" and 10000 becomes "৳100". */
    public static function format(int|float|null $paisa): string
    {
        $paisa = (int) round($paisa ?? 0);

        return ($paisa < 0 ? '−' : '').'৳'.number_format(abs($paisa) / 100, $paisa % 100 === 0 ? 0 : 2);
    }
}
