<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The mandate a property owner gave the agency for a listing (sole or open,
 * what for, until when, and the signed document). Private: never part of a
 * public listing; shared between the listing's agent and the agency.
 */
class ListingMandate extends Model
{
    public const TYPES = [
        'sale'              => 'Sale',
        'rental_management' => 'Rental management',
        'letting_only'      => 'Letting only',
        'sale_and_rental'   => 'Sale and rental',
    ];

    public const KINDS = ['sole' => 'Sole (exclusive)', 'open' => 'Open'];

    /** Days before expiry when a mandate is flagged as expiring. */
    public const EXPIRING_DAYS = 30;

    protected $fillable = [
        'agency_id', 'managed_landlord_id', 'listing_id', 'captured_by',
        'mandate_type', 'mandate_kind', 'starts_on', 'expires_on', 'document_path', 'document_name',
    ];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'expires_on' => 'date'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(ManagedLandlord::class, 'managed_landlord_id');
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    public function capturedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captured_by');
    }

    /** active | expiring (≤30 days) | expired, plus days left (negative once expired). */
    public function status(): array
    {
        if (! $this->expires_on) {
            return ['status' => 'active', 'days_left' => null];
        }
        $days = (int) now()->startOfDay()->diffInDays($this->expires_on->copy()->startOfDay(), false);

        return ['status' => $days < 0 ? 'expired' : ($days <= self::EXPIRING_DAYS ? 'expiring' : 'active'), 'days_left' => $days];
    }

    /** The row the dashboards show (no file path; the document downloads through an authorised route). */
    public function toRow(): array
    {
        return [
            'id'            => $this->id,
            'listing_id'    => $this->listing_id,
            'listing'       => $this->listing?->title,
            'listing_type'  => $this->listing?->listing_type,
            'type'          => $this->mandate_type,
            'type_label'    => self::TYPES[$this->mandate_type] ?? $this->mandate_type,
            'kind'          => $this->mandate_kind,
            'kind_label'    => self::KINDS[$this->mandate_kind] ?? null,
            'starts_on'     => $this->starts_on?->toDateString(),
            'expires_on'    => $this->expires_on?->toDateString(),
            'expires_label' => $this->expires_on?->format('d M Y'),
            'has_document'  => (bool) $this->document_path,
            'document_name' => $this->document_name,
            'document_url'  => $this->document_path ? "/mandates/{$this->id}/document" : null,
            'captured_by'   => $this->capturedBy?->name,
            ...$this->status(),
        ];
    }

    /** Who may open the signed document: anyone who may edit it, plus the owner themself (read-only). */
    public function viewableBy(User $user): bool
    {
        return $this->visibleTo($user)
            || ManagedLandlord::whereKey($this->managed_landlord_id)->where('user_id', $user->id)->exists();
    }

    /** Agency admin of the agency, or the listing's agent / the agent who captured it. */
    public function visibleTo(User $user): bool
    {
        $agency = Agency::find($this->agency_id);
        if ($agency && (int) $agency->user_id === (int) $user->id) {
            return true;
        }
        $isAgentHere = AgencyAgent::where('agency_id', $this->agency_id)->where('user_id', $user->id)->where('status', 'active')->exists();
        if ($isAgentHere && $user->hasRole('agency_admin')) {
            return true; // agency staff with admin rights (same rule as ResolvesAgency)
        }

        return $isAgentHere && ((int) $this->captured_by === (int) $user->id || (int) $this->listing?->agent_id === (int) $user->id);
    }
}
