<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\DriverProfile;
use App\Models\Fleet;
use App\Models\OwnerProfile;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;

/** Verification decisions. Called from the admin panel; each decision is written to the audit log. */
class KycService
{
    /** Does this user, profile or vehicle hold an approved, unexpired document of one of these types? */
    public function hasValidDocument(Model $owner, array $types): bool
    {
        return $owner->documents()->whereIn('type', $types)->get()->contains(fn (Document $d) => $d->isValid());
    }

    public function reviewDocument(Document $document, ?Admin $admin, bool $approve, ?string $reason = null): Document
    {
        Fail::unless($approve || filled($reason), 'reason', 'Give a reason for rejecting.');

        $document->update([
            'status' => $approve ? 'approved' : 'rejected', 'rejection_reason' => $approve ? null : $reason,
            'reviewed_by_admin_id' => $admin?->id, 'reviewed_at' => now(),
        ]);
        AuditLog::record($admin, 'document.'.$document->status, $document, ['reason' => $reason]);

        return $document;
    }

    public function approveDriver(DriverProfile $profile, ?Admin $admin): DriverProfile
    {
        Fail::unless($this->hasValidDocument($profile, ['nid', 'passport']), 'documents', 'An approved NID or passport is required.');
        Fail::unless($this->hasValidDocument($profile, ['driving_licence']), 'documents', 'An approved driving licence is required.');

        $this->decide($profile, $admin, 'approved');
        $profile->user->assignRole($profile->driver_type === 'hired' ? 'hired_driver' : 'driver');
        Notifier::send($profile->user, 'kyc.approved', 'You are verified', 'Your driver account is approved.');

        return $profile;
    }

    public function rejectDriver(DriverProfile $profile, ?Admin $admin, string $reason, string $status = 'rejected'): DriverProfile
    {
        $this->decide($profile, $admin, $status, $reason);
        foreach (['driver', 'hired_driver'] as $role) {
            $profile->user->removeRole($role);
        }
        Notifier::send($profile->user, 'kyc.'.$status, 'Driver account '.$status, $reason);

        return $profile;
    }

    public function approveOwner(OwnerProfile $profile, ?Admin $admin): OwnerProfile
    {
        Fail::unless($this->hasValidDocument($profile, ['nid', 'passport']), 'documents', 'An approved NID or passport is required.');

        $this->decide($profile, $admin, 'approved');
        $user = $profile->user;

        if ($profile->type === 'fleet') {
            $user->assignRole('fleet_owner');
            Fleet::firstOrCreate(['owner_user_id' => $user->id], ['name' => $profile->business_name ?: ($user->name ?: 'Fleet').' fleet']);
        } else {
            $user->assignRole('rental_owner');
        }
        Notifier::send($user, 'kyc.approved', 'You are verified', 'Your owner account is approved.');

        return $profile;
    }

    public function rejectOwner(OwnerProfile $profile, ?Admin $admin, string $reason): OwnerProfile
    {
        $this->decide($profile, $admin, 'rejected', $reason);
        $profile->user->removeRole($profile->type === 'fleet' ? 'fleet_owner' : 'rental_owner');

        return $profile;
    }

    public function approveVehicle(Vehicle $vehicle, ?Admin $admin): Vehicle
    {
        $required = $vehicle->category->requires_licence ? ['registration'] : ['ownership_proof'];
        Fail::unless($this->hasValidDocument($vehicle, $required), 'documents', 'An approved '.str_replace('_', ' ', $required[0]).' document is required.');

        $this->decide($vehicle, $admin, 'approved');

        return $vehicle;
    }

    public function rejectVehicle(Vehicle $vehicle, ?Admin $admin, string $reason, string $status = 'rejected'): Vehicle
    {
        $this->decide($vehicle, $admin, $status, $reason);

        return $vehicle;
    }

    public function suspendUser(User $user, ?Admin $admin, ?string $reason = null): void
    {
        $user->suspend();
        AuditLog::record($admin, 'user.suspended', $user, ['reason' => $reason]);
    }

    public function reinstateUser(User $user, ?Admin $admin): void
    {
        $user->reinstate();
        AuditLog::record($admin, 'user.reinstated', $user);
    }

    /**
     * Daily check: mark expired documents and suspend the drivers and vehicles that depended on them.
     */
    public function expireDocuments(): int
    {
        $expired = Document::where('status', 'approved')->whereDate('expires_on', '<', today())->get();

        foreach ($expired as $document) {
            $document->update(['status' => 'expired']);
            $owner = $document->documentable;

            if ($owner instanceof DriverProfile && $owner->status === 'approved') {
                $this->rejectDriver($owner, null, 'A document has expired. Upload a new one.', 'suspended');
            } elseif ($owner instanceof Vehicle && $owner->status === 'approved' && $document->type === 'registration') {
                $this->rejectVehicle($owner, null, 'The registration has expired.', 'suspended');
            }
        }

        return $expired->count();
    }

    private function decide(Model $subject, ?Admin $admin, string $status, ?string $reason = null): void
    {
        $subject->update([
            'status' => $status, 'rejection_reason' => $reason,
            'reviewed_by_admin_id' => $admin?->id, 'reviewed_at' => now(),
        ]);
        AuditLog::record($admin, class_basename($subject).'.'.$status, $subject, array_filter(['reason' => $reason]));
    }
}
