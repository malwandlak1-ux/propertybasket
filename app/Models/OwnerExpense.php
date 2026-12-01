<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An expense a property owner pays themselves (rates & taxes, levies…), captured in the owner portal. */
class OwnerExpense extends Model
{
    public const CATEGORIES = [
        'rates_taxes' => 'Rates & taxes',
        'levies'      => 'Levies',
        'insurance'   => 'Insurance',
        'bond'        => 'Bond repayment',
        'utilities'   => 'Water & electricity',
        'repairs'     => 'Repairs (own contractor)',
        'other'       => 'Other',
    ];

    protected $fillable = ['managed_landlord_id', 'listing_id', 'category', 'description', 'amount', 'incurred_on', 'receipt_path', 'receipt_name'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'incurred_on' => 'date'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(ManagedLandlord::class, 'managed_landlord_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }
}
