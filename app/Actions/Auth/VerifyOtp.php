<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class VerifyOtp
{
    public function __construct(private CheckOtp $checkOtp) {}

    /**
     * Check the code and sign the phone in, creating the account on first login.
     *
     * @return array{user: User, token: string, is_new: bool}
     */
    public function handle(string $phone, string $code, string $deviceName): array
    {
        $this->checkOtp->handle($phone, $code);

        return DB::transaction(function () use ($phone, $deviceName) {
            $user = User::firstOrNew(['phone' => $phone]);
            $isNew = ! $user->exists;

            if (! $isNew && ! $user->isActive()) {
                throw new AuthorizationException(__('This account is suspended. Contact support.'));
            }

            $user->phone_verified_at ??= now();
            $user->save();

            if ($isNew) {
                $user->assignRole('passenger');
            }

            $token = $user->createToken(
                $deviceName,
                ['*'],
                now()->addDays((int) config('rideme.token.ttl_days')),
            );

            return ['user' => $user, 'token' => $token->plainTextToken, 'is_new' => $isNew];
        });
    }
}
