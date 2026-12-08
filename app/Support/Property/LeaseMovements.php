<?php

declare(strict_types=1);

namespace FireflyIII\Support\Property;

use FireflyIII\Models\UserGroup;
use FireflyIII\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use stdClass;

final class LeaseMovements
{
    public function __construct(private readonly PropertyPosting $posting, private readonly PropertyAccounts $accounts) {}

    public function record(User $user, UserGroup $group, stdClass $lease, array $data): void
    {
        $reference = $data['reference'];
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        $existing = DB::table('property_movements')->where('reference', $reference)->first();
        if (null !== $existing) {
            if ((int) $existing->lease_id !== (int) $lease->id || !hash_equals($existing->fingerprint, $fingerprint)) {
                throw ValidationException::withMessages(['reference' => 'شناسهٔ این ثبت قبلاً استفاده شده است. صفحه را دوباره باز کنید.']);
            }
            return;
        }
        if ($data['occurred_on'] < $lease->starts_on) {
            throw ValidationException::withMessages(['occurred_on' => 'تاریخ ثبت باید در روز شروع قرارداد یا پس از آن باشد.']);
        }
        $check = null;
        $rent = (int) ($data['rent'] ?? 0);
        $deposit = (int) ($data['deposit'] ?? 0);
        $charge = (int) ($data['charge'] ?? 0);
        $kind = $data['kind'];
        if ('collection' === $kind) {
            $check = DB::table('property_checks')->where('lease_id', $lease->id)->where('id', $data['check_id'])->firstOrFail();
            if ('collected' === $check->status && isset($data['receipt_id'])
                && DB::table('property_movements')->where('lease_id', $lease->id)->where('id', $data['receipt_id'])
                    ->where('check_id', $check->id)->whereNull('voided_at')->exists()) {
                return;
            }
            if ('guarantee' === $check->purpose || !in_array($check->status, ['pending', 'bounced'], true)) {
                throw ValidationException::withMessages(['check_id' => 'این چک برای وصول اجاره یا ودیعه قابل انتخاب نیست.']);
            }
            $rent = 'rent' === $check->purpose ? (int) $check->amount : 0;
            $deposit = 'deposit' === $check->purpose ? (int) $check->amount : 0;
            if (isset($data['receipt_id'])) {
                $this->linkReceipt($check, $lease, $data, $rent, $deposit);
                return;
            }
        }
        if ('refund' === $kind) {
            if (!(bool) $lease->opening_deposit_known) {
                throw ValidationException::withMessages(['deposit' => 'پیش از استرداد، مبلغ ودیعهٔ ابتدای قرارداد را در پرونده تأیید کنید.']);
            }
            $rent = 0;
            $deposit = -$deposit;
            $this->checkDepositBalance($lease, $data['occurred_on'], $deposit);
        }
        $isCash = 'charge' !== $kind;
        if (($isCash && 0 === $rent && 0 === $deposit) || (!$isCash && $charge <= 0)) {
            throw ValidationException::withMessages(['amount' => 'حداقل یک مبلغ معتبر وارد کنید.']);
        }
        $description = $data['description'] ?? $this->label($kind, $check);
        $transactionId = $isCash ? $this->transaction($user, $group, $lease, $data, $rent, $deposit, $description) : null;
        DB::table('property_movements')->insert([
            'lease_id' => $lease->id, 'check_id' => $check?->id, 'reference' => $reference, 'fingerprint' => $fingerprint,
            'kind' => $kind, 'occurred_on' => $data['occurred_on'], 'description' => $description,
            'rent' => $isCash ? $rent : 0, 'deposit' => $isCash ? $deposit : 0, 'charge' => $isCash ? 0 : $charge,
            'transaction_group_id' => $transactionId, 'adopted' => $isCash && isset($data['adopt']),
            'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (null !== $check) {
            $this->setCheckStatus($check, 'collected');
        }
    }

    public function void(User $user, UserGroup $group, stdClass $lease, int $id, string $reason): void
    {
        $query = DB::table('property_movements')->where('lease_id', $lease->id)->where('id', $id);
        $entry = $query->firstOrFail();
        if (null !== $entry->voided_at) {
            return;
        }
        if ('pending' !== $entry->kind) {
            $this->checkDepositBalance($lease, $entry->occurred_on, -(int) $entry->deposit);
        }
        $query->update(['voided_by' => $user->id, 'voided_at' => now(), 'void_reason' => $reason, 'updated_at' => now(),
            'transaction_group_id' => $entry->adopted ? null : $entry->transaction_group_id]);
        if (null !== $entry->transaction_group_id && !$entry->adopted) {
            $repository = $this->posting->repository($user, $group);
            $transaction = $repository->find((int) $entry->transaction_group_id);
            if (null !== $transaction) {
                $repository->destroy($transaction);
            }
        }
        if (null !== $entry->check_id) {
            $this->setCheckStatus(DB::table('property_checks')->where('id', $entry->check_id)->firstOrFail(), 'pending');
        }
    }

    private function transaction(User $user, UserGroup $group, stdClass $lease, array $data, int $rent, int $deposit, string $description): int
    {
        $selected = ['bank_id' => $data['bank_id'] ?? $lease->bank_id,
            'rent_account_id' => $lease->rent_account_id, 'deposit_account_id' => $lease->deposit_account_id];
        $fields = ['bank_id'];
        $parts = [];
        foreach (['rent_account_id' => $rent, 'deposit_account_id' => $deposit] as $field => $amount) {
            if (0 !== $amount) {
                $fields[] = $field;
                $parts[] = ['counter_account' => (int) $selected[$field], 'amount' => (string) abs($amount), 'description' => $description];
            }
        }
        $this->accounts->validate($group, $selected, $fields);
        $payment = ['account' => (int) $selected['bank_id'], 'date' => $data['occurred_on'], 'kind' => $deposit < 0 ? 'withdrawal' : 'deposit',
            'currency' => 'IRT', 'description' => $description . ' · ' . $lease->unit_name . ' · ' . $lease->tenant_name, 'parts' => $parts];
        $matches = $this->posting->matches($payment, $group->id, []);
        if (isset($data['adopt'])) {
            $id = (int) $data['adopt'];
            $claimed = DB::table('property_movements')->where('transaction_group_id', $id)->exists()
                || DB::table('hesabdar_property_postings')->where('transaction_group_id', $id)->exists();
            $repository = $this->posting->repository($user, $group);
            $transaction = $repository->find($id);
            if ($claimed || !in_array($id, $matches, true) || null === $transaction || !$this->posting->hasSameParts($transaction, $payment)) {
                throw ValidationException::withMessages(['adopt' => 'تراکنش انتخاب‌شده آزاد نیست یا تاریخ، مبلغ یا حساب‌های آن با این ثبت تطبیق ندارد.']);
            }
            return $id;
        }
        if ([] !== $matches && !($data['separate'] ?? false)) {
            throw ValidationException::withMessages(['adopt' => 'تراکنش مشابه در همین دفتر وجود دارد. شماره برای تطبیق: ' . implode('، ', $matches) . '.']);
        }

        return $this->posting->store($user, $group, $payment, 'property:' . $data['reference'])->id;
    }

    private function checkDepositBalance(stdClass $lease, string $date, int $delta): void
    {
        if ($delta >= 0) {
            return;
        }
        $balances = DB::table('property_movements')->where('lease_id', $lease->id)->whereNull('voided_at')->where('kind', '<>', 'pending')
            ->selectRaw('occurred_on, SUM(deposit) AS delta')->groupBy('occurred_on')->orderBy('occurred_on')->pluck('delta', 'occurred_on')->all();
        $balances[$date] = (int) ($balances[$date] ?? 0) + $delta;
        ksort($balances);
        $held = (int) $lease->opening_deposit;
        foreach ($balances as $amount) {
            $held += (int) $amount;
            if ($held < 0) {
                throw ValidationException::withMessages(['deposit' => 'این تغییر ماندهٔ ودیعه را در یکی از روزهای ثبت منفی می‌کند.']);
            }
        }
    }

    private function linkReceipt(stdClass $check, stdClass $lease, array $data, int $rent, int $deposit): void
    {
        $matched = DB::table('property_movements')->where('lease_id', $lease->id)->where('id', $data['receipt_id'])
            ->where('kind', 'receipt')->whereNull('voided_at')->where('occurred_on', $data['occurred_on'])
            ->where('rent', $rent)->where('deposit', $deposit)->first();
        if (null === $matched || (null !== $matched->check_id && (int) $matched->check_id !== (int) $check->id)) {
            throw ValidationException::withMessages(['receipt_id' => 'رسید موجود باید برای همین قرارداد، تاریخ، مبلغ و نوع وصول باشد.']);
        }
        DB::table('property_movements')->where('id', $matched->id)->update(['check_id' => $check->id, 'updated_at' => now()]);
        $this->setCheckStatus($check, 'collected');
    }

    private function setCheckStatus(stdClass $check, string $status): void
    {
        DB::table('property_checks')->where('id', $check->id)->update(['status' => $status, 'updated_at' => now()]);
    }

    private function label(string $kind, ?stdClass $check): string
    {
        return match ($kind) {
            'receipt' => 'دریافت قرارداد اجاره',
            'collection' => 'وصول چک ' . $check->number,
            'refund' => 'استرداد ودیعه',
            'charge' => 'بدهی مستأجر',
        };
    }
}
