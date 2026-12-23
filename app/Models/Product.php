<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['created_by', 'name', 'slug', 'description', 'price', 'currency', 'image', 'is_active'])]
class Product extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /**
     * Format the product price for display using minor currency units.
     */
    public function formattedPrice(): string
    {
        $minor = max(0, (int) $this->price);
        $major = intdiv($minor, 100);
        $fraction = $minor % 100;

        $amount = $major.'.'.str_pad((string) $fraction, 2, '0', STR_PAD_LEFT);

        $labels = [
            'USD' => 'دولار',
            'SAR' => 'ريال',
            'YER' => 'ريال يمني',
        ];

        $label = $labels[$this->currency] ?? $this->currency;

        return "{$amount} {$label}";
    }
}
