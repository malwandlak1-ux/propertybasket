<?php

namespace App\Services;

use App\Models\Inspection;
use App\Models\Lease;
use App\Models\MaintenanceInvoice;
use App\Models\RentPayment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Builds PDF download responses for the four document types the platform owns:
 *   - rent receipts          (per rent_payment row)
 *   - maintenance invoices   (per maintenance_invoice row)
 *   - lease agreement summary (per lease row)
 *   - inspection reports     (per inspection row)
 *
 * Each method returns a `\Illuminate\Http\Response` with the PDF inline-streamed.
 * Callers control whether to download or display via the `?download=1` query string.
 */
class PdfService
{
    /**
     * @param  bool  $download  If true, force file download. Else inline (browser preview).
     */
    public function rentReceipt(RentPayment $payment, bool $download = false): Response
    {
        $payment->loadMissing(['lease.listing', 'lease.tenant', 'lease.agency', 'lease.agent', 'lease.landlord']);
        $lease = $payment->lease;

        $pdf = Pdf::loadView('pdfs.rent-receipt', [
            'payment'      => $payment,
            'lease'        => $lease,
            'tenant'       => $lease->tenant,
            'listing'      => $lease->listing,
            'agencyName'   => $lease->agency?->name,
            'landlordName' => $lease->landlord?->name,
            'agentName'    => $lease->agent?->name,
        ])->setPaper('A4');

        $filename = "rent-receipt-{$payment->period_month}-" . str_pad($payment->id, 6, '0', STR_PAD_LEFT) . '.pdf';
        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }

    public function maintenanceInvoice(MaintenanceInvoice $invoice, bool $download = false): Response
    {
        $invoice->loadMissing([
            'request.property.owner',
            'request.submitter',
            'contractor.user',
        ]);

        $request    = $invoice->request;
        $property   = $request?->property;
        $billedTo   = $property?->owner?->name ?? '—';

        $pdf = Pdf::loadView('pdfs.maintenance-invoice', [
            'invoice'    => $invoice,
            'request'    => $request,
            'property'   => $property,
            'contractor' => $invoice->contractor,
            'billedTo'   => $billedTo,
        ])->setPaper('A4');

        $filename = 'invoice-INV-' . str_pad($invoice->id, 6, '0', STR_PAD_LEFT) . '.pdf';
        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }

    public function leaseAgreement(Lease $lease, bool $download = false): Response
    {
        $lease->loadMissing(['listing', 'tenant', 'agency', 'agent', 'landlord']);

        $pdf = Pdf::loadView('pdfs.lease-agreement', [
            'lease'        => $lease,
            'listing'      => $lease->listing,
            'tenant'       => $lease->tenant,
            'agencyName'   => $lease->agency?->name,
            'landlordName' => $lease->landlord?->name,
            'agentName'    => $lease->agent?->name,
        ])->setPaper('A4');

        $filename = 'lease-LSE-' . str_pad($lease->id, 6, '0', STR_PAD_LEFT) . '.pdf';
        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }

    /**
     * Tenant rent statement — the whole account, or one month when $period
     * ("YYYY-MM") is given. Built by TenantStatementService.
     */
    public function tenantStatement(Lease $lease, ?string $period = null, bool $download = false, ?string $range = null): Response
    {
        $lease->loadMissing(['listing', 'tenant', 'agency', 'landlord']);
        $statements = app(TenantStatementService::class);

        $statement = match (true) {
            $period !== null                       => $statements->month($lease, $period),
            $range !== null && $range !== 'lease'  => $statements->range($lease, $range),
            default                                => $statements->full($lease),
        };

        $pdf = Pdf::loadView('pdfs.tenant-statement', [
            'statement'    => $statement,
            'lease'        => $lease,
            'listing'      => $lease->listing,
            'tenant'       => $lease->tenant,
            'deposit'      => $statements->deposit($lease),
            'agencyName'   => $lease->agency?->name,
            'landlordName' => $lease->landlord?->name,
            'rangeLabel'   => $period ? null : (\App\Support\StatementRange::LABELS[$range ?? 'lease'] ?? null),
        ])->setPaper('A4');

        $when = $period ?? (($range && $range !== 'lease' ? 'last-' . $range . '-months-' : 'full-') . now()->format('Y-m-d'));
        $filename = 'statement-' . $when . '-lease-' . str_pad($lease->id, 6, '0', STR_PAD_LEFT) . '.pdf';
        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }

    /**
     * Landlord owner statement (rent received − maintenance) — the whole
     * history, or one month when $period ("YYYY-MM") is given.
     */
    /**
     * Owner statement: one month ($period = YYYY-MM), a range filter
     * ($range = 3|6|12|lease), or the full history; optionally for a single
     * property ($listingId).
     */
    public function landlordStatement(\App\Models\Landlord $landlord, ?string $period = null, bool $download = false, ?int $listingId = null, ?string $range = null): Response
    {
        $landlord->loadMissing('user');
        $statements = app(LandlordStatementService::class);
        $listing = $statements->ownedListing($landlord, $listingId);
        $listingId = $listing?->id;

        if ($period) {
            $statement = $statements->month($landlord, $period, $listingId);
        } elseif ($range && $range !== 'lease') {
            [$from, $to] = $statements->period($landlord, $range, $listingId);
            $statement = $statements->build($landlord, $from, $to, $listingId);
        } else {
            $statement = $statements->full($landlord, $listingId);
        }

        $pdf = Pdf::loadView('pdfs.landlord-statement', [
            'statement'     => $statement,
            'landlordName'  => $landlord->user?->name ?? 'Landlord',
            'landlordEmail' => $landlord->user?->email ?? '—',
            'propertyCount' => $listingId ? 1 : $statements->listingIds($landlord)->count(),
            'propertyName'  => $statements->propertyName($listing),
            'rangeLabel'    => $period ? null : (LandlordStatementService::RANGE_LABELS[$range ?? 'lease'] ?? null),
        ])->setPaper('A4');

        $scope = $listing ? \Illuminate\Support\Str::slug(\Illuminate\Support\Str::limit($statements->propertyName($listing), 32, '')) . '-' : '';
        $when = $period ?? (($range && $range !== 'lease' ? 'last-' . $range . '-months-' : 'full-') . now()->format('Y-m-d'));
        $filename = 'owner-statement-' . $scope . $when . '.pdf';
        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }

    /**
     * Property Owner portal statement: gross rent with deductions (agency
     * commission, maintenance, own expenses) for a month ("YYYY-MM") or a
     * year summary ("YYYY", for the owner's tax return). $statement comes
     * from {@see \App\Services\Owner\OwnerPortal::year()}.
     */
    public function ownerStatement(\App\Models\User $owner, array $statement, string $period, bool $download = false): Response
    {
        $isMonth = strlen($period) === 7;
        $pdf = Pdf::loadView('pdfs.owner-statement', [
            'statement'   => $statement,
            'ownerName'   => $owner->name,
            'ownerEmail'  => $owner->email,
            'periodLabel' => $isMonth ? \Carbon\Carbon::parse($period . '-01')->format('F Y') : "1 January – " . ((int) $period === (int) now()->year ? now()->format('d F') : '31 December') . " {$period}",
            'isMonth'     => $isMonth,
        ])->setPaper('A4');
        $filename = 'owner-statement-' . $period . '.pdf';

        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }

    public function inspectionReport(Inspection $inspection, bool $download = false): Response
    {
        $inspection->loadMissing(['lease.listing', 'tenant', 'conductor']);

        $pdf = Pdf::loadView('pdfs.inspection-report', [
            'inspection' => $inspection,
            'listing'    => $inspection->lease?->listing,
            'tenant'     => $inspection->tenant,
            'conductor'  => $inspection->conductor,
        ])->setPaper('A4');

        $filename = strtolower($inspection->type) . '-inspection-INS-' . str_pad($inspection->id, 6, '0', STR_PAD_LEFT) . '.pdf';
        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }

    /**
     * Snapshot of the super-admin Platform Overview as a PDF.
     * Pass the same data dict the Inertia page renders, plus the name of the
     * generating admin for the report header.
     */
    public function adminOverviewReport(
        array $kpis,
        array $recentSignups,
        array $growth,
        array $health,
        string $generatedBy,
        bool $download = true,
    ): Response {
        $pdf = Pdf::loadView('pdfs.admin-overview-report', [
            'kpis'           => $kpis,
            'recent_signups' => $recentSignups,
            'growth'         => $growth,
            'health'         => $health,
            'generatedBy'    => $generatedBy,
        ])->setPaper('A4');

        $filename = 'platform-overview-' . now()->format('Y-m-d') . '.pdf';
        return $download ? $pdf->download($filename) : $pdf->stream($filename);
    }
}
