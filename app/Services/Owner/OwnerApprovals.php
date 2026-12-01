<?php

namespace App\Services\Owner;

use App\Models\Agency;
use App\Models\MaintenanceQuote;
use App\Models\ManagedLandlord;
use App\Models\User;
use App\Notifications\OwnerPortalNotice;

/**
 * Maintenance quotes and the property owner. The agency forwards a quote to
 * the owner; the owner approves or declines; only then may the agency appoint
 * the contractor. Not needed when the owner has no portal login, the job is
 * an emergency, or the quote is within the owner's approval limit — the owner
 * is told afterwards in those last two cases.
 */
class OwnerApprovals
{
    public function ownerFor(MaintenanceQuote $quote): ?ManagedLandlord
    {
        $listing = $quote->loadMissing('request.property')->request?->property;

        return $listing?->managed_landlord_id ? ManagedLandlord::find($listing->managed_landlord_id) : null;
    }

    /** none (no portal owner) | emergency | within_limit | required */
    public function rule(MaintenanceQuote $quote): string
    {
        $owner = $this->ownerFor($quote);
        if (! $owner || ! $owner->user_id) {
            return 'none';
        }
        if ($quote->request?->urgency === 'emergency') {
            return 'emergency';
        }
        if ($owner->approval_limit !== null && (float) $quote->total <= (float) $owner->approval_limit) {
            return 'within_limit';
        }

        return 'required';
    }

    /** May the agency accept this quote now? */
    public function canAccept(MaintenanceQuote $quote): bool
    {
        return $this->rule($quote) !== 'required' || $quote->owner_status === 'approved';
    }

    public function sendToOwner(MaintenanceQuote $quote): void
    {
        $owner = $this->ownerFor($quote);
        $quote->forceFill(['owner_status' => 'pending', 'owner_sent_at' => now(), 'owner_decided_at' => null, 'owner_comment' => null])->save();

        $owner?->user?->notify(new OwnerPortalNotice(
            'A maintenance quote needs your approval',
            sprintf('%s: "%s" — %s quoted R %s. Please approve or decline it.',
                $quote->request?->property?->title ?? 'Your property', $quote->request?->title ?? 'Maintenance',
                $quote->contractor?->business_name ?? 'The contractor', number_format((float) $quote->total, 2, '.', ' ')),
            '/owner/maintenance', 'warning', 'Review the quote',
        ));
    }

    public function decide(MaintenanceQuote $quote, bool $approve, ?string $comment): void
    {
        $quote->forceFill([
            'owner_status'     => $approve ? 'approved' : 'declined',
            'owner_decided_at' => now(),
            'owner_comment'    => $comment ?: null,
        ])->save();

        $owner = $this->ownerFor($quote);
        $agencyAdmin = ($a = Agency::find($quote->request?->property?->owner_id)) ? User::find($a->user_id) : null;
        $agencyAdmin?->notify(new OwnerPortalNotice(
            $approve ? 'Owner approved a quote' : 'Owner declined a quote',
            sprintf('%s %s the quote for "%s" at %s%s', $owner?->name ?? 'The owner', $approve ? 'approved' : 'declined',
                $quote->request?->title ?? 'maintenance', $quote->request?->property?->title ?? 'their property',
                $comment ? ': "' . $comment . '"' : '.'),
            '/agency/maintenance/quotes', $approve ? 'success' : 'danger', 'Open quotes',
        ));
    }

    /** After the agency accepts: tell the owner if it went ahead without asking them. */
    public function informAfterAccept(MaintenanceQuote $quote): void
    {
        $rule = $this->rule($quote);
        if (! in_array($rule, ['emergency', 'within_limit'], true)) {
            return;
        }
        $this->ownerFor($quote)?->user?->notify(new OwnerPortalNotice(
            $rule === 'emergency' ? 'Emergency repair approved by the agency' : 'Repair approved within your limit',
            sprintf('%s: "%s" — R %s with %s. %s', $quote->request?->property?->title ?? 'Your property', $quote->request?->title ?? 'Maintenance',
                number_format((float) $quote->total, 2, '.', ' '), $quote->contractor?->business_name ?? 'a contractor',
                $rule === 'emergency' ? 'It was urgent, so the agency went ahead and is letting you know.' : 'It is within the approval limit you set, so it went ahead.'),
            '/owner/maintenance', 'brand',
        ));
    }
}
