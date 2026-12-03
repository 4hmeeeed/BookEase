<?php

namespace App\Models;

use App\Enums\CottageType;
use App\Support\Money;
use Database\Factories\CottageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * A unit: cottage, room, villa, cabana or bahay kubo, booked online by the
 * night; or the function hall, rented by the hour and reserved by contacting
 * the resort (see CottageType::bookedByTheNight()).
 *
 * @property string $price_per_night 2-decimal numeric string (use App\Support\Money); per hour for the hall
 */
class Cottage extends Model
{
    /** @use HasFactory<CottageFactory> */
    use HasFactory;

    /**
     * `image_path` is set only by CottageService after a validated upload.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'type',
        'capacity',
        'price_per_night',
        'description',
        'amenities',
        'is_active',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CottageType::class,
            'capacity' => 'integer',
            'price_per_night' => 'decimal:2', // stays a string → safe for bcmath
            'is_active' => 'boolean',
            'amenities' => 'array', // list of strings, the usual ones first
            'map_place_id' => 'integer',
            'map_floor' => 'integer',
        ];
    }

    /** Where the unit sits on the beach map (placed in Admin → Beach map). */
    public function mapPlace(): BelongsTo
    {
        return $this->belongsTo(MapPlace::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Only listed (not delisted) units. */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Units booked online by the night: everything but the function hall. */
    public function scopeNightly(Builder $query): void
    {
        $query->where('type', '!=', CottageType::FunctionHall->value);
    }

    public function bookedByTheNight(): bool
    {
        return $this->type?->bookedByTheNight() ?? true;
    }

    /** 'night' or 'hour'. */
    public function rateUnit(): string
    {
        return $this->type?->rateUnit() ?? 'night';
    }

    /** Units that can hold at least this many guests. */
    public function scopeForGuests(Builder $query, ?int $guests): void
    {
        $query->when($guests, fn (Builder $q) => $q->where('capacity', '>=', $guests));
    }

    public function scopeOfType(Builder $query, ?CottageType $type): void
    {
        $query->when($type, fn (Builder $q) => $q->where('type', $type->value));
    }

    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn () => $this->image_path
            ? Storage::disk('public')->url($this->image_path)
            : null);
    }

    /**
     * A stock stand-in, not a photo of the resort: the seeder and the live
     * demo set store those as cottages/sample-*.jpg, uploads get random names.
     */
    protected function hasSamplePhoto(): Attribute
    {
        return Attribute::get(fn () => str_starts_with((string) $this->image_path, 'cottages/sample-'));
    }

    /** The credit a sample photo's licence asks for, if any. */
    protected function photoCredit(): Attribute
    {
        return Attribute::get(fn () => config('bookease.photo_credits', [])[(string) $this->image_path] ?? null);
    }

    protected function formattedPrice(): Attribute
    {
        return Attribute::get(fn () => Money::format($this->price_per_night));
    }

    /** "₱500.00/night", or "₱200.00/hour" for the function hall. */
    protected function rateLabel(): Attribute
    {
        return Attribute::get(fn () => Money::format($this->price_per_night).'/'.$this->rateUnit());
    }
}
