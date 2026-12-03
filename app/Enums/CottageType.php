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

    /** For headings: "Cottages", "bahay kubo", "function hall". */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::BahayKubo => 'bahay kubo',
            self::FunctionHall => 'function hall',
            default => $this->value.'s',
        };
    }

    /**
     * Everything is booked online by the night except the function hall,
     * which the resort rents by the hour: guests reserve it by contacting
     * the resort (owner, 2026-12-04). Its rate is stored in price_per_night.
     */
    public function bookedByTheNight(): bool
    {
        return $this !== self::FunctionHall;
    }

    /** What the rate is per: 'night' or 'hour'. */
    public function rateUnit(): string
    {
        return $this->bookedByTheNight() ? 'night' : 'hour';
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
