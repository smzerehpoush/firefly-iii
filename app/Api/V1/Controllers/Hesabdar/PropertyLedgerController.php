<?php

declare(strict_types=1);

namespace FireflyIII\Api\V1\Controllers\Hesabdar;

use Carbon\Carbon;
use FireflyIII\Api\V1\Controllers\Controller;
use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Models\TransactionGroup;
use FireflyIII\Repositories\TransactionGroup\TransactionGroupRepositoryInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PropertyLedgerController extends Controller
{
    protected array $acceptedRoles = [UserRoleEnum::MANAGE_TRANSACTIONS];

    public function sync(Request $request, string $source): JsonResponse
    {
        $group = $this->validateUserGroup($request);
        $user = $request->user();
        abort_unless(true === config('firefly.hesabdar_property_sync'), 404);
        $data = $request->validate([
            'revision' => 'required|integer|min:1',
            'payments' => 'present|array|max:10000',
            'payments.*.key' => 'required|regex:/^[a-f0-9]{64}$/|distinct',
            'payments.*.account' => 'required|integer|min:1',
            'payments.*.date' => 'required|date_format:Y-m-d',
            'payments.*.currency' => 'required|alpha_num|max:10',
            'payments.*.kind' => 'required|in:deposit,withdrawal',
            'payments.*.description' => 'required|string|max:200',
            'payments.*.adopt' => 'nullable|integer|min:1|distinct',
            'payments.*.separate' => 'sometimes|boolean',
            'payments.*.parts' => 'required|array|min:1|max:3',
            'payments.*.parts.*.counter_account' => 'required|integer|min:1',
            'payments.*.parts.*.amount' => ['required', 'string', 'regex:/^[1-9][0-9]{0,15}$/'],
            'payments.*.parts.*.description' => 'required|string|max:200',
        ]);
        $repository = app(TransactionGroupRepositoryInterface::class);
        $repository->setUser($user);
        $repository->setUserGroup($group);

        $result = DB::transaction(function () use ($data, $source, $group, $user, $repository): array {
            $scope = ['user_group_id' => $group->id, 'source' => $source];
            DB::table('hesabdar_property_feeds')->insertOrIgnore($scope + ['revision' => 0]);
            $feed = DB::table('hesabdar_property_feeds')->where($scope)->lockForUpdate()->first();
            if ((int) $feed->revision >= $data['revision']) {
                return ['revision' => (int) $feed->revision, 'changed' => 0];
            }
            $postings = DB::table('hesabdar_property_postings')->where($scope)->get()->keyBy('payment');
            $incoming = array_column($data['payments'], null, 'key');
            $changed = 0;
            foreach ($incoming as $key => $payment) {
                $saved = $postings->get($key);
                $fingerprint = hash('sha256', json_encode($payment, JSON_THROW_ON_ERROR));
                if (null !== $saved && hash_equals($saved->fingerprint, $fingerprint)) {
                    if (!$repository->find((int) $saved->transaction_group_id) instanceof TransactionGroup) {
                        throw ValidationException::withMessages(['payments' => 'A managed transaction was removed from Firefly III.']);
                    }
                    continue;
                }

                $current = isset($saved->transaction_group_id) ? $repository->find((int) $saved->transaction_group_id) : null;
                if ($current instanceof TransactionGroup) {
                    $repository->destroy($current);
                }
                $already = DB::table('hesabdar_property_postings')->where('user_group_id', $group->id)->pluck('transaction_group_id');
                $matches = $this->matches($payment, $group->id, $already->all());
                $adopt = $payment['adopt'] ?? null;
                if (null === $saved && null !== $adopt) {
                    if (!in_array((int) $adopt, $matches, true) || !$repository->find((int) $adopt) instanceof TransactionGroup) {
                        throw ValidationException::withMessages(['payments' => 'The selected Firefly III transaction does not match the property payment.']);
                    }
                    $transactionGroup = $repository->find((int) $adopt);
                    if (!$this->hasSameParts($transactionGroup, $payment)) {
                        throw ValidationException::withMessages(['payments' => 'The selected transaction uses different counterpart accounts. Reconcile its entries in Firefly III before matching.']);
                    }
                } else {
                    if ([] !== $matches && !($payment['separate'] ?? false)) {
                        throw ValidationException::withMessages(['payments' => 'A similar Firefly III transaction already exists. Match it explicitly or confirm that it is separate.']);
                    }
                    $date = Carbon::createFromFormat('!Y-m-d', $payment['date'], 'Asia/Tehran')->setTime(12, 0);
                    $transactions = [];
                    foreach ($payment['parts'] as $index => $part) {
                        $incomingMoney = 'deposit' === $payment['kind'];
                        $transactions[] = [
                            'type' => $payment['kind'], 'date' => $date->copy(), 'amount' => $part['amount'],
                            'description' => $part['description'], 'currency_code' => $payment['currency'],
                            'source_id' => $incomingMoney ? $part['counter_account'] : $payment['account'],
                            'destination_id' => $incomingMoney ? $payment['account'] : $part['counter_account'],
                            'external_id' => 'hesabdar:' . $source . ':' . $key . ':' . $index,
                        ];
                    }
                    $transactionGroup = $repository->store([
                        'user' => $user, 'user_group' => $group, 'group_title' => $payment['description'],
                        'transactions' => $transactions, 'apply_rules' => false, 'fire_webhooks' => false,
                    ]);
                    if ($transactionGroup->transactionJournals()->count() !== count($transactions)) {
                        throw ValidationException::withMessages(['payments' => 'Firefly III rejected one or more property postings.']);
                    }
                }
                DB::table('hesabdar_property_postings')->updateOrInsert($scope + ['payment' => $key], [
                    'transaction_group_id' => $transactionGroup->id, 'fingerprint' => $fingerprint,
                ]);
                ++$changed;
            }

            foreach ($postings->diffKeys($incoming) as $key => $saved) {
                $current = $repository->find((int) $saved->transaction_group_id);
                if ($current instanceof TransactionGroup) {
                    $repository->destroy($current);
                }
                DB::table('hesabdar_property_postings')->where($scope + ['payment' => $key])->delete();
                ++$changed;
            }
            DB::table('hesabdar_property_feeds')->where($scope)->update(['revision' => $data['revision']]);

            return ['revision' => $data['revision'], 'changed' => $changed];
        }, 3);

        return response()->json($result);
    }

    /** @return array<int> */
    private function matches(array $payment, int $groupId, array $claimed): array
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

    private function hasSameParts(TransactionGroup $group, array $payment): bool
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
