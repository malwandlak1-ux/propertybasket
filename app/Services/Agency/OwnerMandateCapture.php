<?php

namespace App\Services\Agency;

use App\Models\Agency;
use App\Models\Listing;
use App\Models\ListingMandate;
use App\Models\ManagedLandlord;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Step 7 of the listing form ("Property owner & mandate"): the owner who gave
 * the mandate and the mandate itself. Links the listing to an agency Property
 * Owner (new or existing) and stores the mandate privately. The commission
 * split is NOT set here — only the agency sets it, on the Property Owners page.
 */
class OwnerMandateCapture
{
    public const DISK = 'local'; // private: storage/app/private

    /**
     * Rules for the owner/mandate fields. Required when creating a listing on
     * the website; optional on edit, and for the mobile app (which predates it).
     */
    public static function rules(Agency $agency, bool $required): array
    {
        $req = $required ? 'required' : 'nullable';

        return [
            'owner_id'          => ['nullable', 'integer', Rule::exists('managed_landlords', 'id')->where('agency_id', $agency->id)->whereNull('deleted_at')],
            'owner_name'        => [$required ? 'required_without:owner_id' : 'nullable', 'nullable', 'string', 'max:160'],
            'owner_email'       => ['nullable', 'email', 'max:180'],
            'owner_phone'       => ['nullable', 'string', 'max:40'],
            'mandate_type'      => ['nullable', Rule::in(array_keys(ListingMandate::TYPES))],
            'mandate_kind'      => [$req, 'nullable', Rule::in(array_keys(ListingMandate::KINDS))],
            'mandate_start'     => ['nullable', 'date'],
            'mandate_end'       => [$req, 'nullable', 'date', 'after_or_equal:mandate_start'],
            'mandate_document'  => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }

    public static function messages(): array
    {
        return [
            'owner_name.required_without' => 'Enter the property owner’s name, or pick an existing owner.',
            'mandate_kind.required'       => 'Choose whether the mandate is sole (exclusive) or open.',
            'mandate_end.required'        => 'Enter the date the mandate expires.',
        ];
    }

    /** Save the owner + mandate for the listing. Does nothing when no owner was given (edit / app). */
    public function capture(Agency $agency, Listing $listing, Request $request, User $by): ?ListingMandate
    {
        $ownerId = $request->input('owner_id');
        $name = trim((string) $request->input('owner_name'));
        if (! $ownerId && $name === '') {
            return null;
        }

        $owner = $ownerId
            ? ManagedLandlord::where('agency_id', $agency->id)->findOrFail($ownerId)
            : ManagedLandlord::create([
                'agency_id' => $agency->id,
                'name'      => $name,
                'email'     => $request->input('owner_email') ?: null,
                'phone'     => $request->input('owner_phone') ?: null,
            ]);

        // Link the listing to the owner. The split stays empty until the agency sets it.
        if ((int) $listing->managed_landlord_id !== (int) $owner->id) {
            $listing->forceFill([
                'managed_landlord_id'    => $owner->id,
                'landlord_split_percent' => null,
                'agency_split_percent'   => null,
                'agent_split_percent'    => null,
            ])->save();
        }

        $mandate = ListingMandate::firstOrNew(['listing_id' => $listing->id]);
        $mandate->fill([
            'agency_id'           => $agency->id,
            'managed_landlord_id' => $owner->id,
            'mandate_type'        => $request->input('mandate_type') ?: ($listing->listing_type === 'for_sale' ? 'sale' : 'rental_management'),
            'mandate_kind'        => $request->input('mandate_kind') ?: $mandate->mandate_kind,
            'starts_on'           => $request->input('mandate_start') ?: $mandate->starts_on,
            'expires_on'          => $request->input('mandate_end') ?: $mandate->expires_on,
        ]);
        $mandate->captured_by ??= $by->id;
        $mandate->save();

        if ($request->hasFile('mandate_document')) {
            $this->storeDocument($mandate, $request->file('mandate_document'));
        }

        return $mandate;
    }

    /** Store (or replace) the signed mandate on the private disk. */
    public function storeDocument(ListingMandate $mandate, \Illuminate\Http\UploadedFile $file): void
    {
        $old = $mandate->document_path;
        $path = $file->store("mandates/{$mandate->agency_id}", self::DISK);
        $mandate->forceFill([
            'document_path' => $path,
            'document_name' => mb_substr($file->getClientOriginalName(), 0, 160),
        ])->save();
        if ($old && $old !== $path) {
            Storage::disk(self::DISK)->delete($old);
        }
    }

    /** What the listing form needs to pre-fill step 7 on edit. */
    public static function formInitial(Listing $listing): array
    {
        $m = $listing->mandate()->with('owner')->first();

        return [
            'owner_id'       => $listing->managed_landlord_id ? (string) $listing->managed_landlord_id : '',
            'mandate_type'   => $m?->mandate_type ?? '',
            'mandate_kind'   => $m?->mandate_kind ?? '',
            'mandate_start'  => $m?->starts_on?->toDateString() ?? '',
            'mandate_end'    => $m?->expires_on?->toDateString() ?? '',
            'mandate_document_name' => $m?->document_name,
        ];
    }

    /** The agency's owners for the "existing owner" picker. */
    public static function ownerOptions(Agency $agency): array
    {
        return ManagedLandlord::where('agency_id', $agency->id)->orderBy('name')->get(['id', 'name', 'phone', 'email'])
            ->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'detail' => $o->phone ?: $o->email])->values()->all();
    }
}
