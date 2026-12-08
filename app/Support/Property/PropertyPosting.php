<?php

declare(strict_types=1);

namespace FireflyIII\Support\Property;

use Carbon\Carbon;
use FireflyIII\Models\TransactionGroup;
use FireflyIII\Models\UserGroup;
use FireflyIII\Repositories\TransactionGroup\TransactionGroupRepositoryInterface;
use FireflyIII\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class PropertyPosting
{
    public static function activeLease(int $transactionGroupId): ?int
    {
        if ($transactionGroupId <= 0 || !Schema::hasTable('property_movements')) {
            return null;
        }
        $lease = DB::table('property_movements')->where('transaction_group_id', $transactionGroupId)
            ->whereNull('voided_at')->value('lease_id');

        return null === $lease ? null : (int) $lease;
    }

    public static function requireUnlinked(int $transactionGroupId): void
    {
        if (null !== self::activeLease($transactionGroupId)) {
            throw ValidationException::withMessages(['transaction' => 'برای اصلاح این تراکنش، ثبت مربوط را از داخل قرارداد املاک ابطال کنید.']);
        }
    }

    public function repository(User $user, UserGroup $group): TransactionGroupRepositoryInterface
    {
        $repository = app(TransactionGroupRepositoryInterface::class);
        $repository->setUser($user);
        $repository->setUserGroup($group);

        return $repository;
    }

    public function store(User $user, UserGroup $group, array $payment, string $reference): TransactionGroup
    {
        $repository = $this->repository($user, $group);
        $date = Carbon::createFromFormat('!Y-m-d', $payment['date'], 'Asia/Tehran')->setTime(12, 0);
        $transactions = [];
        foreach ($payment['parts'] as $index => $part) {
            $incomingMoney = 'deposit' === $payment['kind'];
            $transactions[] = [
                'type' => $payment['kind'], 'date' => $date->copy(), 'amount' => $part['amount'],
                'description' => $part['description'], 'currency_code' => $payment['currency'],
                'source_id' => $incomingMoney ? $part['counter_account'] : $payment['account'],
                'destination_id' => $incomingMoney ? $payment['account'] : $part['counter_account'],
                'external_id' => $reference . ':' . $index,
            ];
        }
        $transactionGroup = $repository->store([
            'user' => $user, 'user_group' => $group, 'group_title' => $payment['description'],
            'transactions' => $transactions, 'apply_rules' => false, 'fire_webhooks' => false,
        ]);
        if ($transactionGroup->transactionJournals()->count() !== count($transactions)) {
            throw ValidationException::withMessages(['payments' => 'Firefly III rejected one or more property postings.']);
        }

        return $transactionGroup;
    }

    /** @return array<int> */
    public function matches(array $payment, int $groupId, array $claimed): array
    {
        $date = Carbon::createFromFormat('!Y-m-d', $payment['date'], 'Asia/Tehran');
        $from = $date->copy()->utc();
        $until = $date->copy()->addDay()->utc();
        $amount = '0';
        foreach ($payment['parts'] as $part) {
            $amount = bcadd($amount, $part['amount'], 0);
        }
        if ('withdrawal' === $payment['kind']) {
            $amount = '-' . $amount;
        }
        $items = DB::table('transactions as t')
            ->join('transaction_journals as j', 'j.id', '=', 't.transaction_journal_id')
            ->join('transaction_currencies as c', 'c.id', '=', 'j.transaction_currency_id')
            ->join('transaction_groups as g', 'g.id', '=', 'j.transaction_group_id')
            ->where('j.user_group_id', $groupId)->where('t.account_id', $payment['account'])->where('c.code', $payment['currency'])
            ->whereNull('t.deleted_at')->whereNull('j.deleted_at')->whereNull('g.deleted_at')
            ->whereNotIn('g.id', $claimed)
            ->where('j.date', '>=', $from)->where('j.date', '<', $until)
            ->get(['g.id', 't.amount']);
        $sums = [];
        foreach ($items as $item) {
            $sums[$item->id] = bcadd($sums[$item->id] ?? '0', (string) $item->amount, 12);
        }

        return array_map('intval', array_keys(array_filter($sums, static fn (string $total): bool => 0 === bccomp($total, $amount, 12))));
    }

    public function hasSameParts(TransactionGroup $group, array $payment): bool
    {
        $expected = [];
        foreach ($payment['parts'] as $part) {
            $expected[$part['counter_account']] = bcadd($expected[$part['counter_account']] ?? '0', $part['amount'], 12);
        }
        $actual = [];
        foreach ($group->transactionJournals()->with('transactions')->get() as $journal) {
            foreach ($journal->transactions as $transaction) {
                if ($transaction->account_id === (int) $payment['account']) {
                    continue;
                }
                $actual[$transaction->account_id] = bcadd($actual[$transaction->account_id] ?? '0', ltrim((string) $transaction->amount, '-'), 12);
            }
        }
        ksort($expected);
        ksort($actual);

        return $expected === $actual;
    }
}
