<?php

namespace App\Services\Owner;

use App\Models\LandlordPayout;
use App\Models\Listing;
use App\Models\MaintenanceInvoice;
use App\Models\ManagedLandlord;
use App\Models\OwnerExpense;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a property owner's login can see: their owner records (one per agency
 * they work with) and the listings linked to them, plus the income maths.
 *
 * Income, per month (cash basis):
 *   gross rent                (rent collected, from the agency's payout runs)
 *   − agency commission       (agency + agent share of the rent)
 *   − maintenance             (invoices paid on the property)
 *   − own expenses            (captured by the owner: rates & taxes, levies…)
 *   = net income
 */
class OwnerPortal
{
    /** @return Collection<int, ManagedLandlord> */
    public function owners(User $user): Collection
    {
        return ManagedLandlord::where('user_id', $user->id)->get();
    }

    public function ownerIds(User $user): Collection
    {
        return $this->owners($user)->pluck('id');
    }

    public function listingIds(User $user): Collection
    {
        return Listing::whereIn('managed_landlord_id', $this->ownerIds($user))->pluck('id');
    }

    /** A listing this owner may see, or 404. */
    public function listing(User $user, int $listingId): Listing
    {
        return Listing::whereIn('managed_landlord_id', $this->ownerIds($user))->findOrFail($listingId);
    }

    /** Twelve months of the year (or up to this month): gross, commission, maintenance, expenses, net. */
    public function year(User $user, int $year, ?int $listingId = null): array
    {
        $ownerIds = $this->ownerIds($user);
        $listingIds = $listingId ? collect([$listingId]) : $this->listingIds($user);
        $from = CarbonImmutable::create($year, 1, 1)->startOfDay();
        $to = $from->endOfYear();

        $payouts = LandlordPayout::whereIn('managed_landlord_id', $ownerIds)->whereIn('listing_id', $listingIds)
            ->whereBetween('period_month', [$from->toDateString(), $to->toDateString()])->get();
        $invoices = MaintenanceInvoice::where('status', 'paid')->whereBetween('paid_at', [$from, $to])
            ->whereHas('request', fn ($q) => $q->whereIn('property_id', $listingIds))->get();
        $expenses = OwnerExpense::whereIn('managed_landlord_id', $ownerIds)
            ->when($listingId, fn ($q) => $q->where('listing_id', $listingId))
            ->whereBetween('incurred_on', [$from->toDateString(), $to->toDateString()])->get();

        $lastMonth = $year === (int) now()->year ? (int) now()->month : 12;
        $months = [];
        for ($m = 1; $m <= $lastMonth; $m++) {
            $key = sprintf('%04d-%02d', $year, $m);
            $p = $payouts->filter(fn ($x) => $x->period_month?->format('Y-m') === $key);
            $gross = (float) $p->sum('rent_amount');
            $commission = (float) $p->sum('agency_amount') + (float) $p->sum('agent_amount');
            $maint = (float) $invoices->filter(fn ($i) => $i->paid_at?->format('Y-m') === $key)->sum('invoice_total');
            $own = (float) $expenses->filter(fn ($e) => $e->incurred_on?->format('Y-m') === $key)->sum('amount');
            $months[] = [
                'month' => $key, 'label' => CarbonImmutable::create($year, $m, 1)->format('M'),
                'gross' => round($gross, 2), 'commission' => round($commission, 2), 'maintenance' => round($maint, 2),
                'expenses' => round($own, 2), 'net' => round($gross - $commission - $maint - $own, 2),
                'paid_to_you' => round((float) $p->sum('landlord_amount'), 2),
            ];
        }

        $sum = fn ($k) => round(array_sum(array_column($months, $k)), 2);

        return [
            'year'   => $year,
            'months' => $months,
            'ytd'    => ['gross' => $sum('gross'), 'commission' => $sum('commission'), 'maintenance' => $sum('maintenance'),
                'expenses' => $sum('expenses'), 'net' => $sum('net'), 'paid_to_you' => $sum('paid_to_you')],
            'expense_lines' => $expenses->sortBy('incurred_on')->values()->map(fn (OwnerExpense $e) => [
                'date' => $e->incurred_on->format('d M Y'), 'category' => OwnerExpense::CATEGORIES[$e->category] ?? $e->category,
                'description' => $e->description, 'property' => $e->listing?->title, 'amount' => (float) $e->amount,
            ])->all(),
            'maintenance_lines' => $invoices->sortBy('paid_at')->values()->map(fn (MaintenanceInvoice $i) => [
                'date' => $i->paid_at?->format('d M Y'), 'job' => $i->request?->title, 'property' => $i->request?->property?->title,
                'amount' => (float) $i->invoice_total,
            ])->all(),
        ];
    }
}
