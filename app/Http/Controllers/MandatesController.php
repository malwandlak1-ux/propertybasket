<?php

namespace App\Http\Controllers;

use App\Models\ListingMandate;
use App\Services\Agency\OwnerMandateCapture;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Signed mandates, shared between the agency and the listing's agent
 * (ListingMandate::visibleTo). Never public.
 */
class MandatesController extends Controller
{
    /** GET /mandates/{mandate}/document — view or download the signed mandate. */
    public function document(Request $request, ListingMandate $mandate): StreamedResponse
    {
        abort_unless($mandate->viewableBy($request->user()), 404);
        $disk = Storage::disk(OwnerMandateCapture::DISK);
        abort_unless($mandate->document_path && $disk->exists($mandate->document_path), 404);

        $name = $mandate->document_name ?: 'mandate.' . pathinfo($mandate->document_path, PATHINFO_EXTENSION);

        return $request->boolean('download')
            ? $disk->download($mandate->document_path, $name)
            : $disk->response($mandate->document_path, $name, ['Cache-Control' => 'private, no-store']);
    }

    /** POST /mandates/{mandate} — update the mandate's terms and/or upload the signed copy. */
    public function update(Request $request, ListingMandate $mandate, OwnerMandateCapture $capture): RedirectResponse
    {
        abort_unless($mandate->visibleTo($request->user()), 404);
        $data = $request->validate([
            'mandate_type'     => ['sometimes', Rule::in(array_keys(ListingMandate::TYPES))],
            'mandate_kind'     => ['nullable', Rule::in(array_keys(ListingMandate::KINDS))],
            'mandate_start'    => ['nullable', 'date'],
            'mandate_end'      => ['nullable', 'date', 'after_or_equal:mandate_start'],
            'mandate_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $mandate->fill(array_filter([
            'mandate_type' => $data['mandate_type'] ?? null,
            'mandate_kind' => $data['mandate_kind'] ?? null,
            'starts_on'    => $data['mandate_start'] ?? null,
            'expires_on'   => $data['mandate_end'] ?? null,
        ], fn ($v) => $v !== null))->save();

        if ($request->hasFile('mandate_document')) {
            $capture->storeDocument($mandate, $request->file('mandate_document'));
        }

        return back()->with('success', 'Mandate updated.');
    }
}
