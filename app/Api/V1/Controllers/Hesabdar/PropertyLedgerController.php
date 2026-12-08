<?php

declare(strict_types=1);

namespace FireflyIII\Api\V1\Controllers\Hesabdar;

use FireflyIII\Api\V1\Controllers\Controller;
use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Models\TransactionGroup;
use FireflyIII\Support\Property\PropertyPosting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PropertyLedgerController extends Controller
{
    protected array $acceptedRoles = [UserRoleEnum::MANAGE_TRANSACTIONS];

    public function sync(Request $request, string $source, PropertyPosting $posting): JsonResponse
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
        $repository = $posting->repository($user, $group);

        $result = DB::transaction(function () use ($data, $source, $group, $user, $repository, $posting): array {
            DB::table('user_groups')->where('id', $group->id)->lockForUpdate()->first();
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
                $matches = $posting->matches($payment, $group->id, $already->all());
                $adopt = $payment['adopt'] ?? null;
                if (null === $saved && null !== $adopt) {
                    if (!in_array((int) $adopt, $matches, true) || !$repository->find((int) $adopt) instanceof TransactionGroup
                        || DB::table('property_movements')->where('transaction_group_id', (int) $adopt)->whereNull('voided_at')->exists()) {
                        throw ValidationException::withMessages(['payments' => 'The selected Firefly III transaction does not match the property payment.']);
                    }
                    $transactionGroup = $repository->find((int) $adopt);
                    if (!$posting->hasSameParts($transactionGroup, $payment)) {
                        throw ValidationException::withMessages(['payments' => 'The selected transaction uses different counterpart accounts. Reconcile its entries in Firefly III before matching.']);
                    }
                } else {
                    if ([] !== $matches && !($payment['separate'] ?? false)) {
                        throw ValidationException::withMessages(['payments' => 'A similar Firefly III transaction already exists. Match it explicitly or confirm that it is separate.']);
                    }
                    $transactionGroup = $posting->store($user, $group, $payment, 'hesabdar:' . $source . ':' . $key);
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
}
