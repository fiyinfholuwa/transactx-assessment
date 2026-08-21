<?php

namespace App\Challenges\BugHunt\Services;

use App\Challenges\BugHunt\DataTransferObjects\FundingData;
use App\Challenges\BugHunt\DataTransferObjects\FundingResult;
use App\Challenges\BugHunt\Jobs\SendFundingReceipt;
use App\Challenges\BugHunt\Models\WalletFunding;
use App\Challenges\Shared\Exceptions\DomainException;
use App\Challenges\Shared\Models\Wallet;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class WalletFundingService
{
    public function fund(FundingData $input): FundingResult
    {
        if ($input->amount <= 0) {
            throw new DomainException('INVALID_AMOUNT', 'Funding amount must be positive.');
        }

        $wallet = Wallet::query()->find($input->walletId);

        if (! $wallet) {
            throw new DomainException('WALLET_NOT_FOUND', 'Wallet was not found.', 404);
        }

        $existing = WalletFunding::query()
            ->with('wallet')
            ->where('reference', $input->reference)
            ->first();

        if ($existing) {
            return FundingResult::fromModels($existing, $existing->wallet);
        }

        try {
            return DB::transaction(function () use ($input): FundingResult {
                $wallet = Wallet::query()
                    ->lockForUpdate()
                    ->find($input->walletId);

                if (! $wallet) {
                    throw new DomainException('WALLET_NOT_FOUND', 'Wallet was not found.', 404);
                }

                $existing = WalletFunding::query()
                    ->with('wallet')
                    ->where('reference', $input->reference)
                    ->first();

                if ($existing) {
                    return FundingResult::fromModels($existing, $existing->wallet);
                }

                // The database unique constraint closes the race between this check
                // and the insert when two requests use the same reference.
                $funding = WalletFunding::create([
                    'wallet_id' => $wallet->id,
                    'amount' => $input->amount,
                    'reference' => $input->reference,
                ]);

                $wallet->increment('balance', $input->amount);
                $wallet->refresh();

                SendFundingReceipt::dispatch($wallet->id, $funding->id)->afterCommit();

                return FundingResult::fromModels($funding, $wallet);
            });
        } catch (UniqueConstraintViolationException) {
            // A concurrent request inserted this reference first. Our transaction
            // has rolled back, so return the winning request's recorded result.
            $existing = WalletFunding::query()
                ->with('wallet')
                ->where('reference', $input->reference)
                ->firstOrFail();

            return FundingResult::fromModels($existing, $existing->wallet);
        }
    }
}
