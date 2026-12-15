<?php

namespace App\Domain\Cases;

final class CaseMatters
{
    /** @var array<string, string> */
    public const LABELS = [
        'laborales' => 'Laborales',
        'familiar' => 'Familiar',
        'administrativos' => 'Administrativos y regulatorios',
        'corporativos' => 'Corporativos y comerciales',
        'civil' => 'Civil',
        'penal' => 'Penal',
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::LABELS);
    }
}
