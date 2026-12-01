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

    protected $fillable = [
        'agency_id', 'name', 'email', 'phone', 'approval_limit',
        'bank_name', 'bank_account_holder', 'bank_account_number',
        'bank_branch_code', 'bank_account_type', 'paystack_recipient_code',
    ];

    protected function casts(): array
    {
        return [
            'approval_limit'   => 'decimal:2',
            'invited_at'       => 'datetime',
            'bank_changed_at'  => 'datetime',
            'bank_verified_at' => 'datetime',
        ];
    }

    /** The owner's portal login, once they accepted an agent's invitation. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(OwnerExpense::class);
    }

    /**
     * The owner changed their bank details in the portal and the agency hasn't
     * verified them yet: payouts are held until it does (anti-fraud).
     */
    public function bankAwaitingVerification(): bool
    {
        return $this->bank_changed_at !== null
            && ($this->bank_verified_at === null || $this->bank_verified_at->lt($this->bank_changed_at));
    }

    /** Masked account number for display (never send the full number to a browser). */
    public function maskedAccount(): ?string
    {
        return $this->bank_account_number ? '•••• ' . substr($this->bank_account_number, -4) : null;
    }

    /** Mandates per listing (see {@see ListingMandate}). */
    public function mandates(): HasMany
    {
        return $this->hasMany(ListingMandate::class);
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
