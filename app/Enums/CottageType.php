<?php

namespace App\Enums;

enum CottageType: string
{
    case Cottage = 'cottage';
    case Room = 'room';
    case Villa = 'villa';
    case Cabana = 'cabana';
    case BahayKubo = 'bahay_kubo';
    case FunctionHall = 'function_hall';

    public function label(): string
    {
        return match ($this) {
            self::BahayKubo => 'Bahay kubo',
            self::FunctionHall => 'Function hall',
            default => ucfirst($this->value),
        };
    }

    /**
     * @return array<string, string> value => label, for <select> options
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $type) => [$type->value => $type->label()])
            ->all();
    }
}
