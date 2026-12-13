<?php

namespace App\Models;

use App\Casts\CleanText;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory, \App\Traits\HasImage;

    protected $fillable = [
        'business_id',
        'type',
        'name',
        'description',
        'price',
        'price_type',
        'photo_url',
        'photo_caption',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'name' => CleanText::class,
            'description' => CleanText::class,
        ];
    }

    // --- Accessors ---

    public function getPhotoUrlAttribute($value)
    {
        return $this->resolveImage($value);
    }

    public function getHasPhotoAttribute(): bool
    {
        return (bool) $this->getRawOriginal('photo_url');
    }

    // --- Price as shown to visitors: a number only for fixed or negotiable prices ---

    public function getShowsPriceAttribute(): bool
    {
        return is_numeric($this->price) && $this->price_type !== 'unspecified' && $this->price_type !== 'customize';
    }

    public function getFormattedPriceAttribute(): ?string
    {
        return $this->shows_price ? number_format((float) $this->price, 0, ',', '.') : null;
    }

    public function getPriceTextAttribute(): string
    {
        return $this->price_type === 'customize' ? 'Price depends on the order' : 'Ask for the price';
    }

    public function getPriceTypeLabelAttribute(): ?string
    {
        return match ($this->price_type) {
            'fixed' => 'Fixed price',
            'negotiable' => 'Negotiable',
            default => null,
        };
    }

    // --- Detail dialog payload ---

    public function detailPayload(Business $business, ?User $viewer = null): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'price_type' => $this->price_type,
            'photo_url' => $this->has_photo ? $this->photo_url : null,
            'photo_caption' => $this->photo_caption,
            'formatted_price' => $this->formatted_price,
            'price_text' => $this->price_text,
            'price_type_label' => $this->price_type_label,
            'whatsapp_link' => $business->whatsappLinkFor($this, $viewer),
            'type' => $this->type,
        ];
    }

    // --- Relationships ---

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}
