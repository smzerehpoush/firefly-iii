<?php

declare(strict_types=1);

namespace FireflyIII\Support\Property;

use FireflyIII\Enums\AccountTypeEnum;
use FireflyIII\Models\Account;
use FireflyIII\Models\UserGroup;
use FireflyIII\Repositories\Account\AccountRepositoryInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class PropertyAccounts
{
    public function choices(UserGroup $group): array
    {
        $repository = app(AccountRepositoryInterface::class);
        $accounts = $group->accounts()->where('accounts.active', true)->with(['accountType', 'accountMeta'])->get();
        $withToman = static fn (Account $account): bool => 'IRT' === $repository->getAccountCurrency($account)?->code;

        return [
            'bank_id' => $accounts->filter(static fn (Account $account): bool => AccountTypeEnum::ASSET->value === $account->accountType->type)->filter($withToman),
            'rent_account_id' => $this->type($accounts, AccountTypeEnum::REVENUE),
            'deposit_account_id' => $this->type($accounts, AccountTypeEnum::DEBT)->filter($withToman),
        ];
    }

    public function validate(UserGroup $group, array $selected, array $fields): void
    {
        $choices = $this->choices($group);
        foreach ($fields as $field) {
            if (!$choices[$field]->contains('id', (int) $selected[$field])) {
                throw ValidationException::withMessages([$field => 'حساب معتبر و فعال این دفتر را انتخاب کنید.']);
            }
        }
    }

    private function type(Collection $accounts, AccountTypeEnum $type): Collection
    {
        return $accounts->filter(static fn (Account $account): bool => $type->value === $account->accountType->type);
    }
}
