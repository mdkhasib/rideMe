<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Jobs\SendSms;
use App\Models\Document;
use App\Models\DriverProfile;
use App\Models\OwnerProfile;
use App\Models\SosAlert;
use App\Models\Vehicle;
use App\Models\VehicleCategory;
use App\Services\Fail;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Profile, notifications, the emergency button, and applying to drive or to list vehicles. */
class AccountController extends Controller
{
    public const DOCUMENT_TYPES = ['nid', 'passport', 'driving_licence', 'registration', 'fitness', 'tax_token', 'insurance', 'route_permit', 'ownership_proof'];

    public function edit(): View
    {
        return view('app.account');
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['emergency_contact_phone' => $request->filled('emergency_contact_phone')
            ? (PhoneNumber::normalize($request->input('emergency_contact_phone')) ?? $request->input('emergency_contact_phone'))
            : null]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'emergency_contact_name' => ['nullable', 'string', 'max:100'],
            'emergency_contact_phone' => ['nullable', 'regex:/^\+8801[3-9]\d{8}$/'],
        ]);

        $request->user()->update($data);

        return back()->with('success', __('Profile saved.'));
    }

    public function notifications(Request $request): View
    {
        $notifications = $request->user()->notifications()->limit(50)->get();
        $request->user()->unreadNotifications->markAsRead();

        return view('app.notifications', ['notifications' => $notifications]);
    }

    public function sos(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'trip_id' => ['nullable', 'exists:trips,id'],
        ]);

        $user = $request->user();
        SosAlert::create(array_filter($data) + ['user_id' => $user->id]);

        if ($user->emergency_contact_phone) {
            $where = ! empty($data['lat']) ? " Location: https://maps.google.com/?q={$data['lat']},{$data['lng']}" : '';
            SendSms::dispatch($user->emergency_contact_phone, ($user->name ?: 'A RideMe user')." pressed the emergency button on RideMe.{$where}");
        }

        return back()->with('success', __('Emergency alert sent to RideMe support').($user->emergency_contact_phone ? __(' and your emergency contact.') : '.'));
    }

    public function verification(Request $request): View
    {
        $user = $request->user();

        return view('app.verification', [
            'apply' => $request->query('apply'),
            'driverProfile' => $user->driverProfile()->with('documents')->first(),
            'ownerProfiles' => $user->ownerProfiles()->with('documents')->get()->keyBy('type'),
            'identity' => $user->documents,
            'vehicles' => $user->vehicles()->with('documents', 'category')->latest()->get(),
            'categories' => VehicleCategory::with('classes')->get(),
            'documentTypes' => self::DOCUMENT_TYPES,
        ]);
    }

    public function storeDriverProfile(Request $request): RedirectResponse
    {
        $data = $request->validate(['driver_type' => ['required', Rule::in(['professional', 'office_owner', 'biker', 'hired'])]]);
        $user = $request->user();

        Fail::unless($user->driverProfile()->value('status') !== 'approved', 'driver_type', 'Your driver account is already verified.');
        DriverProfile::updateOrCreate(['user_id' => $user->id], $data + ['status' => 'pending', 'rejection_reason' => null]);

        return back()->with('success', __('Driver application saved. Now upload your NID or passport and your driving licence.'));
    }

    public function storeOwnerProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['fleet', 'rental'])],
            'business_name' => ['nullable', 'string', 'max:150'],
        ]);
        $user = $request->user();

        $current = $user->ownerProfiles()->where('type', $data['type'])->value('status');
        Fail::unless($current !== 'approved', 'type', 'This owner account is already verified.');

        OwnerProfile::updateOrCreate(
            ['user_id' => $user->id, 'type' => $data['type']],
            ['business_name' => $data['business_name'] ?? null, 'status' => 'pending', 'rejection_reason' => null],
        );

        return back()->with('success', __('Owner application saved. Now upload your NID or passport.'));
    }

    public function storeDocument(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'for' => ['required', Rule::in(['user', 'driver_profile', 'owner_profile', 'vehicle'])],
            'owner_type' => ['required_if:for,owner_profile', 'nullable', Rule::in(['fleet', 'rental'])],
            'vehicle_id' => ['required_if:for,vehicle', 'nullable', 'integer'],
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
        Fail::unless((bool) $owner, 'file', 'Save the application or vehicle before uploading its documents.');

        $owner->documents()->where('type', $data['type'])->where('status', '!=', 'approved')->get()->each(function (Document $old): void {
            Storage::disk('local')->delete($old->file_path);
            $old->delete();
        });

        $owner->documents()->create([
            'type' => $data['type'],
            'number' => $data['number'] ?? null,
            'expires_on' => $data['expires_on'] ?? null,
            'file_path' => $request->file('file')->store('kyc/'.$user->id, 'local'),
        ]);

        return back()->with('success', __('Document uploaded. Our team will review it.'));
    }

    public function storeVehicle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'vehicle_category_id' => ['required', 'exists:vehicle_categories,id'],
            'vehicle_class_id' => ['nullable', Rule::exists('vehicle_classes', 'id')->where('vehicle_category_id', $request->input('vehicle_category_id'))],
            'plate' => ['nullable', 'string', 'max:40', 'unique:vehicles,plate'],
            'model' => ['required', 'string', 'max:100'],
            'colour' => ['nullable', 'string', 'max:40'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        $user = $request->user();
        $category = VehicleCategory::find($data['vehicle_category_id']);
        Fail::unless(! $category->requires_licence || filled($data['plate'] ?? null), 'plate', 'A registration plate is required for this vehicle.');

        $forFleet = $request->boolean('for_fleet') && $user->hasRole('fleet_owner') && $user->fleet;
        $seats = $category->carries_passengers ? (int) ($data['seats'] ?? $category->default_seats) : 0;

        Vehicle::create([
            'owner_user_id' => $user->id,
            'fleet_id' => $forFleet ? $user->fleet->id : null,
            'vehicle_category_id' => $category->id,
            'vehicle_class_id' => $data['vehicle_class_id'] ?? null,
            'plate' => $data['plate'] ?? null,
            'model' => $data['model'],
            'colour' => $data['colour'] ?? null,
            'seats' => $seats,
            'seat_labels' => $category->seat_selection ? Vehicle::generateSeatLabels($seats) : null,
        ]);

        return back()->with('success', __('Vehicle added. Upload its papers so we can verify it.'));
    }
}
