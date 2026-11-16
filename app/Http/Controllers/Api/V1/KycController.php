<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DriverProfile;
use App\Models\OwnerProfile;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class KycController extends Controller
{
    public const DOCUMENT_TYPES = ['nid', 'passport', 'driving_licence', 'registration', 'fitness', 'tax_token', 'insurance', 'route_permit', 'ownership_proof'];

    /** Everything the user has submitted for verification and where each item stands. */
    public function status(Request $request)
    {
        $user = $request->user();

        return ['data' => [
            'identity_documents' => $user->documents,
            'driver_profile' => $user->driverProfile()->with('documents')->first(),
            'owner_profiles' => $user->ownerProfiles()->with('documents')->get(),
            'vehicles' => $user->vehicles()->with('documents', 'category:id,slug,name')->get(),
        ]];
    }

    public function storeDriverProfile(Request $request)
    {
        $data = $request->validate(['driver_type' => ['required', Rule::in(['professional', 'office_owner', 'biker', 'hired'])]]);
        $profile = $request->user()->driverProfile;

        abort_if($profile?->status === 'approved', 422, __('Your driver account is already verified.'));

        $profile = DriverProfile::updateOrCreate(
            ['user_id' => $request->user()->id],
            $data + ['status' => 'pending', 'rejection_reason' => null],
        );

        return response()->json(['data' => $profile], 201);
    }

    public function storeOwnerProfile(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['fleet', 'rental'])],
            'business_name' => ['nullable', 'string', 'max:150'],
        ]);

        $existing = $request->user()->ownerProfiles()->where('type', $data['type'])->first();
        abort_if($existing?->status === 'approved', 422, __('This owner account is already verified.'));

        $profile = OwnerProfile::updateOrCreate(
            ['user_id' => $request->user()->id, 'type' => $data['type']],
            ['business_name' => $data['business_name'] ?? null, 'status' => 'pending', 'rejection_reason' => null],
        );

        return response()->json(['data' => $profile], 201);
    }

    /** Upload one document for yourself, your driver profile, an owner profile or one of your vehicles. */
    public function storeDocument(Request $request)
    {
        $data = $request->validate([
            'for' => ['required', Rule::in(['user', 'driver_profile', 'owner_profile', 'vehicle'])],
            'owner_type' => ['required_if:for,owner_profile', Rule::in(['fleet', 'rental'])],
            'vehicle_id' => ['required_if:for,vehicle', 'integer'],
            'type' => ['required', Rule::in(self::DOCUMENT_TYPES)],
            'number' => ['nullable', 'string', 'max:100'],
            'expires_on' => ['nullable', 'date', 'after:today'],
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $user = $request->user();
        $owner = match ($data['for']) {
            'user' => $user,
            'driver_profile' => $user->driverProfile()->first(),
            'owner_profile' => $user->ownerProfiles()->where('type', $data['owner_type'])->first(),
            'vehicle' => Vehicle::where('owner_user_id', $user->id)->find($data['vehicle_id']),
        };
        abort_unless((bool) $owner, 422, __('Create the profile or vehicle before uploading its documents.'));

        // A new upload replaces an earlier one of the same type that was not approved.
        $owner->documents()->where('type', $data['type'])->where('status', '!=', 'approved')->get()->each(function (Document $old) {
            Storage::disk('local')->delete($old->file_path);
            $old->delete();
        });

        $document = $owner->documents()->create([
            'type' => $data['type'],
            'number' => $data['number'] ?? null,
            'expires_on' => $data['expires_on'] ?? null,
            'file_path' => $request->file('file')->store('kyc/'.$user->id, 'local'),
        ]);

        return response()->json(['data' => $document], 201);
    }
}
