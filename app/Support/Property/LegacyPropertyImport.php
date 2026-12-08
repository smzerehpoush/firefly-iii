<?php

declare(strict_types=1);

namespace FireflyIII\Support\Property;

use FireflyIII\Enums\AccountTypeEnum;
use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Models\UserGroup;
use FireflyIII\Repositories\Account\AccountRepositoryInterface;
use FireflyIII\Support\Calendar\PersianCalendar;
use FireflyIII\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use RuntimeException;

final class LegacyPropertyImport
{
    public function __construct(private readonly PropertyPosting $posting, private readonly PropertyAccounts $accounts) {}

    public function import(User $owner, array $backup): array
    {
        $group = $owner->userGroup;
        if (!$group instanceof UserGroup || !$owner->hasRoleInGroupOrOwner($group, UserRoleEnum::MANAGE_TRANSACTIONS)) {
            throw new RuntimeException('An owner of the destination ledger is required.');
        }
        $state = $backup['state'] ?? [];
        if (1 !== ($state['version'] ?? null) || !is_int($backup['revision'] ?? null)) {
            throw new RuntimeException('Expected an authenticated version 1 Hesabdar workspace export.');
        }
        foreach (['properties', 'tenants', 'contracts', 'charges', 'payments', 'checks', 'issues', 'expenses', 'attachments'] as $collection) {
            if (!isset($state[$collection]) || !is_array($state[$collection])) {
                throw new RuntimeException('The source collection is missing: ' . $collection);
            }
        }
        if ([] !== $state['expenses'] || [] !== $state['attachments']) {
            throw new RuntimeException('This export includes property expenses or attachments. Their transfer must be included before publishing.');
        }
        // Audit snapshots can contain opaque historical data. Stable identity is based on the workspace revision and state.
        $hash = hash('sha256', json_encode([$backup['revision'], $state], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($owner, $group, $state, $backup, $hash): array {
            DB::table('user_groups')->where('id', $group->id)->lockForUpdate()->firstOrFail();
            $import = DB::table('property_legacy_imports')->where('user_group_id', $group->id)->first();
            if (null !== $import) {
                if (!hash_equals($import->fingerprint, $hash)) {
                    throw new RuntimeException('A different snapshot is already imported into this ledger.');
                }
                return json_decode($import->result, true, flags: JSON_THROW_ON_ERROR) + ['already_imported' => true];
            }
            if (DB::table('transaction_groups')->where('user_group_id', $group->id)->whereNull('deleted_at')->exists()
                || DB::table('property_units')->where('user_group_id', $group->id)->exists()) {
                throw new RuntimeException('Use a clean destination ledger or reconcile existing ledger entries first.');
            }
            $pending = $this->duplicates($state);
            $report = $this->write($owner, $group, $state, $pending);
            DB::table('property_legacy_imports')->insert(['user_group_id' => $group->id, 'revision' => $backup['revision'],
                'fingerprint' => $hash, 'snapshot' => Crypt::encryptString(json_encode($backup, JSON_THROW_ON_ERROR)),
                'result' => json_encode($report, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now()]);

            return $report + ['already_imported' => false];
        }, 3);
    }

    private function write(User $owner, UserGroup $group, array $state, array $pending): array
    {
        $units = $this->entities($group, 'property_units', $state['properties'], 'address');
        $tenants = $this->entities($group, 'property_tenants', $state['tenants'], 'phone');
        $repo = app(AccountRepositoryInterface::class);
        $repo->setUser($owner);
        $repo->setUserGroup($group);
        $bankNames = array_unique(array_column($state['payments'], 'account'));
        $banks = [];
        foreach ($bankNames as $name) {
            $banks[$name] = $this->account($repo, (string) $name, AccountTypeEnum::ASSET);
        }
        $defaultBank = reset($banks) ?: $this->account($repo, 'حساب دریافت اجاره', AccountTypeEnum::ASSET);
        $rent = $this->account($repo, 'درآمد اجارهٔ املاک', AccountTypeEnum::REVENUE);
        $deposit = $this->account($repo, 'ودیعهٔ مستأجران', AccountTypeEnum::DEBT);
        $unallocated = $this->account($repo, 'واریز املاک در انتظار تخصیص', AccountTypeEnum::DEBT);
        foreach ([$defaultBank, ...array_values($banks)] as $bank) {
            $this->accounts->validate($group, ['bank_id' => $bank, 'rent_account_id' => $rent, 'deposit_account_id' => $deposit],
                ['bank_id', 'rent_account_id', 'deposit_account_id']);
        }

        $leases = [];
        foreach ($state['contracts'] as $contract) {
            $values = ['unit_id' => $units[$contract['propertyId']], 'tenant_id' => $tenants[$contract['tenantId']],
                'starts_on' => $this->date($contract['start']), 'ends_on' => $this->date($contract['end']),
                'first_due_on' => $this->date($contract['firstDue']), 'due_day' => $contract['dueDay'], 'monthly_rent' => $contract['rent'],
                'deposit_due' => $contract['deposit'], 'opening_deposit' => $contract['openingDeposit'] ?? 0,
                'opening_deposit_known' => null !== $contract['openingDeposit'], 'automatic_rent' => false, 'imported_on' => LeaseSchedule::today(),
                'bank_id' => $defaultBank, 'rent_account_id' => $rent, 'deposit_account_id' => $deposit,
                'notes' => $this->text($contract['source'] ?? '', $contract['notes'] ?? '')];
            $matching = array_values(array_filter($state['payments'], static fn (array $payment): bool => $payment['propertyId'] === $contract['propertyId']
                && $payment['tenantId'] === $contract['tenantId'] && $payment['date'] >= $contract['start'] && $payment['date'] <= $contract['end']
                && !$payment['void'] && 'in' === $payment['direction']));
            usort($matching, static fn (array $a, array $b): int => $b['date'] <=> $a['date']);
            if ([] !== $matching) {
                $values['bank_id'] = $banks[$matching[0]['account']];
            }
            $leases[$contract['id']] = (object) ($values + ['id' => $this->insert('property_leases', $values)]);
        }

        $charges = array_column($state['charges'], null, 'id');
        foreach ($charges as $charge) {
            $id = $this->leaseId($state['contracts'], $charge, $charge['due']);
            $this->insert('property_movements', $this->movement($group, $owner, $leases[$id]->id, $charge, 'charge') + [
                'occurred_on' => $this->date($charge['due']), 'kind' => 'deposit' === $charge['kind'] ? 'deposit_due' : 'charge',
                'charge' => $charge['amount'], 'rent' => 0, 'deposit' => 0,
                'description' => $this->text($charge['title'], $charge['source'] ?? ''),
            ]);
        }
        $checks = $this->checks($state, $charges, $leases);
        $report = ['properties' => count($units), 'tenants' => count($tenants), 'contracts' => count($leases),
            'charges' => count($charges), 'payments' => count($state['payments']), 'checks' => count($checks), 'posted' => 0,
            'pending' => 0, 'voided' => 0, 'issues' => count($state['issues'])];
        $cashTotals = [];
        $transactionIds = [];
        foreach ($state['payments'] as $receipt) {
            $id = $this->leaseId($state['contracts'], $receipt, $receipt['date']);
            $lease = $leases[$id];
            [$rentAmount, $depositAmount, $remainder] = $this->split($receipt, $charges);
            $refunded = 'out' === $receipt['direction'];
            $date = $this->date($receipt['date']);
            $description = $this->text($receipt['source'] ?? '', $receipt['notes'] ?? '');
            $values = $this->movement($group, $owner, $lease->id, $receipt, 'payment') + ['occurred_on' => $date, 'charge' => 0,
                'rent' => $rentAmount, 'deposit' => $refunded ? -$depositAmount : $depositAmount, 'unallocated' => $remainder, 'description' => $description,
                'check_id' => isset($receipt['checkId']) ? $checks[$receipt['checkId']] : null];
            if ($receipt['void'] || isset($pending[$receipt['id']])) {
                $report[$receipt['void'] ? 'voided' : 'pending']++;
                $this->insert('property_movements', $values + ['kind' => $receipt['void'] ? 'receipt' : 'pending']);
                continue;
            }
            $bankId = $banks[$receipt['account']];
            $values['kind'] = $refunded ? 'refund' : (null === $values['check_id'] ? 'receipt' : 'collection');
            $parts = [];
            foreach ([$rent => $rentAmount, $deposit => $depositAmount, $unallocated => $remainder] as $account => $amount) {
                if ($amount > 0) {
                    $parts[] = ['counter_account' => $account, 'amount' => (string) $amount, 'description' => $description];
                    $cashTotals[$account] = ($cashTotals[$account] ?? 0) + ($refunded ? $amount : -$amount);
                }
            }
            $transaction = $this->posting->store($owner, $group, ['date' => $date, 'kind' => $refunded ? 'withdrawal' : 'deposit',
                'currency' => 'IRT', 'description' => $description, 'account' => $bankId, 'parts' => $parts], 'property:legacy:' . $values['reference']);
            $cashTotals[$bankId] = ($cashTotals[$bankId] ?? 0) + ($refunded ? -$receipt['amount'] : $receipt['amount']);
            $this->insert('property_movements', $values + ['transaction_group_id' => $transaction->id]);
            $report['posted']++;
            $transactionIds[] = $transaction->id;
        }
        $this->verify($report, $cashTotals, $transactionIds);

        return $report;
    }

    private function entities(UserGroup $group, string $table, array $items, string $field): array
    {
        $ids = [];
        foreach ($items as $item) {
            $ids[$item['id']] = $this->insert($table, ['user_group_id' => $group->id, 'name' => mb_substr($item['name'], 0, 160),
                $field => mb_substr($item[$field] ?? '', 0, 'address' === $field ? 500 : 40)]);
        }
        return $ids;
    }

    private function checks(array $state, array $charges, array $leases): array
    {
        $ids = [];
        foreach ($state['checks'] as $check) {
            $id = $this->leaseId($state['contracts'], $check, $check['due'], $charges[$check['chargeId'] ?? '']['contractId'] ?? null);
            $status = match ($check['status']) { 'cleared' => 'collected', 'bounced', 'unpaid' => 'bounced', 'returned' => 'returned', default => 'pending' };
            $ids[$check['id']] = $this->insert('property_checks', ['lease_id' => $leases[$id]->id, 'number' => mb_substr($check['number'], 0, 57),
                'amount' => $check['amount'], 'purpose' => $check['kind'], 'status' => $status, 'due_on' => $this->date($check['due'])]);
        }
        return $ids;
    }

    private function account(AccountRepositoryInterface $repository, string $name, AccountTypeEnum $type): int
    {
        return $repository->store(['name' => $name, 'account_type_name' => $type->value, 'currency_code' => 'IRT',
            'account_role' => 'defaultAsset', 'liability_direction' => 'debit', 'include_net_worth' => true])->id;
    }

    private function movement(UserGroup $group, User $owner, int $lease, array $row, string $kind): array
    {
        return ['lease_id' => $lease, 'created_by' => $owner->id,
            'reference' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'hesabdar-property:' . $group->id . ':' . $kind . ':' . $row['id'])->toString(),
            'fingerprint' => hash('sha256', json_encode($row, JSON_THROW_ON_ERROR)), 'voided_at' => $row['void'] ? now() : null,
            'void_reason' => $row['void'] ? 'در دفتر پیشین ابطال شده' : null];
    }

    private function split(array $payment, array $charges): array
    {
        $amount = $payment['amount'];
        if ('mixed' !== $payment['kind']) {
            return 'rent' === $payment['kind'] ? [$amount, 0, 0] : [0, $amount, 0];
        }
        $rent = 0;
        $deposit = 0;
        foreach ($payment['allocations'] as $allocation) {
            if ('deposit' === $charges[$allocation['chargeId']]['kind']) {
                $deposit += $allocation['amount'];
            } else {
                $rent += $allocation['amount'];
            }
        }
        if ($amount < $rent + $deposit || 'out' === $payment['direction']) {
            throw new RuntimeException('A composite payment has an invalid split.');
        }
        return [$rent, $deposit, $amount - $rent - $deposit];
    }

    private function duplicates(array $state): array
    {
        $flagged = [];
        foreach ($state['issues'] as $issue) {
            if (!$issue['resolved'] && str_starts_with($issue['id'], 'duplicate-')) {
                $flagged[substr($issue['id'], strlen('duplicate-'))] = true;
            }
        }
        $groups = [];
        foreach ($state['payments'] as $payment) {
            if (!$payment['void']) {
                $key = serialize(array_map(static fn (string $field): mixed => $payment[$field],
                    ['date', 'account', 'tenantId', 'propertyId', 'kind', 'direction', 'amount']));
                $groups[$key][] = $payment['id'];
            }
        }
        $pending = [];
        foreach ($groups as $ids) {
            if (count($ids) > 1) {
                $known = array_intersect_key($flagged, array_flip($ids));
                // Keep all unresolved payments as historical records. Post one only where the source identifies it unambiguously.
                $pending += 1 === count($ids) - count($known) ? $known : array_fill_keys($ids, true);
            }
        }
        return $pending + $flagged;
    }

    private function leaseId(array $contracts, array $row, string $date, ?string $explicit = null): string
    {
        $explicit ??= $row['contractId'] ?? null;
        if (null !== $explicit) {
            return $explicit;
        }
        $matches = array_values(array_filter($contracts, static fn (array $contract): bool => $contract['tenantId'] === $row['tenantId']
            && $contract['propertyId'] === $row['propertyId'] && $date >= $contract['start'] && $date <= $contract['end']));
        if (1 !== count($matches)) {
            throw new RuntimeException('A source record does not resolve to exactly one contract: ' . $row['id']);
        }
        return $matches[0]['id'];
    }

    private function verify(array $report, array $expected, array $ids): void
    {
        if ($report['payments'] !== $report['posted'] + $report['pending'] + $report['voided'] || count(array_unique($ids)) !== $report['posted']) {
            throw new RuntimeException('Source payment counts do not reconcile.');
        }
        $actual = DB::table('transactions as t')->join('transaction_journals as j', 'j.id', '=', 't.transaction_journal_id')
            ->whereIn('j.transaction_group_id', $ids)->whereNull('j.deleted_at')->whereNull('t.deleted_at')
            ->selectRaw('t.account_id, SUM(t.amount) AS amount')->groupBy('t.account_id')->pluck('amount', 't.account_id')->all();
        $actual = array_map('intval', $actual);
        ksort($actual);
        ksort($expected);
        if ($expected !== $actual) {
            throw new RuntimeException('Destination totals do not reconcile to the source by account.');
        }
    }

    private function date(string $date): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));

        return PersianCalendar::date($year, $month, $day, LeaseSchedule::date('2026-03-21'))->toDateString();
    }

    private function text(string $source, string $notes): string
    {
        return mb_substr(implode(' · ', array_filter([$source, $notes])), 0, 200);
    }

    private function insert(string $table, array $values): int
    {
        return DB::table($table)->insertGetId($values + ['created_at' => now(), 'updated_at' => now()]);
    }
}
