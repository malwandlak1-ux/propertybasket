<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A property owner who gave the agency a mandate to market and/or manage
 * their property ("Property Owners" in the agency dashboard). No login — the
 * agency captures and maintains these details. Distinct from the self-service
 * {@see Landlord} model (which belongs to a User account).
 */
class ManagedLandlord extends Model
{
    use SoftDeletes;

    public const MANDATE_TYPES = [
        'rental_management' => 'Rental management',
        'letting_only'      => 'Letting only',
        'sale'              => 'Sale',
        'sale_and_rental'   => 'Sale and rental',
    ];

    public const MANDATE_KINDS = ['sole' => 'Sole', 'open' => 'Open'];

    /** Days before expiry when the mandate is flagged as expiring. */
    public const EXPIRING_DAYS = 30;

    protected $fillable = [
        'agency_id', 'name', 'email', 'phone',
        'mandate_type', 'mandate_kind', 'mandate_start', 'mandate_end',
        'bank_name', 'bank_account_holder', 'bank_account_number',
        'bank_branch_code', 'bank_account_type', 'paystack_recipient_code',
    ];

    protected function casts(): array
    {
        return ['mandate_start' => 'date', 'mandate_end' => 'date'];
    }

    /** none | active | expiring | expired, plus days left (negative once expired). */
    public function mandateStatus(): array
    {
        if (! $this->mandate_type && ! $this->mandate_end) {
            return ['status' => 'none', 'days_left' => null];
        }
        if (! $this->mandate_end) {
            return ['status' => 'active', 'days_left' => null];
        }
        $days = (int) now()->startOfDay()->diffInDays($this->mandate_end->copy()->startOfDay(), false);

        return ['status' => $days < 0 ? 'expired' : ($days <= self::EXPIRING_DAYS ? 'expiring' : 'active'), 'days_left' => $days];
    }

    public function hasBankingDetails(): bool
    {
        return ! empty($this->bank_name)
            && ! empty($this->bank_account_holder)
            && ! empty($this->bank_account_number)
            && ! empty($this->bank_branch_code);
    }

    public function agency(): BelongsTo
    {
        return $this->belongsTo(Agency::class);
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'managed_landlord_id');
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(LandlordPayout::class);
    }
}
