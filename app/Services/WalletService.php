<?php

namespace App\Services;

use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class WalletService
{
    public function balance(User $user): int
    {
        return (int) Wallet::where('user_id', $user->id)->value('balance');
    }

    public function credit(User $user, int $amount, string $type, ?Model $reference = null, ?string $description = null): ?WalletTransaction
    {
        return $this->move($user, abs($amount), $type, $reference, $description, true);
    }

    /** Throws a 422 when the balance is too low, unless a negative balance is allowed. */
    public function debit(User $user, int $amount, string $type, ?Model $reference = null, ?string $description = null, bool $allowNegative = false): ?WalletTransaction
    {
        return $this->move($user, -abs($amount), $type, $reference, $description, $allowNegative);
    }

    private function move(User $user, int $amount, string $type, ?Model $reference, ?string $description, bool $allowNegative): ?WalletTransaction
    {
        if ($amount === 0) {
            return null;
        }

        return DB::transaction(function () use ($user, $amount, $type, $reference, $description, $allowNegative) {
            Wallet::firstOrCreate(['user_id' => $user->id]);
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->first();

            $after = $wallet->balance + $amount;
            Fail::unless($allowNegative || $after >= 0, 'wallet', 'Insufficient wallet balance.');

            $wallet->update(['balance' => $after]);

            return $wallet->transactions()->create([
                'type' => $type,
                'amount' => $amount,
                'balance_after' => $after,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'description' => $description,
            ]);
        });
    }
}
