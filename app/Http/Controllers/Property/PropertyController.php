<?php

declare(strict_types=1);

namespace FireflyIII\Http\Controllers\Property;

use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\Http\Controllers\Controller;
use FireflyIII\Models\UserGroup;
use FireflyIII\Support\Http\Api\ValidatesUserGroupTrait;
use FireflyIII\Support\Property\LeaseMovements;
use FireflyIII\Support\Property\LeaseSchedule;
use FireflyIII\Support\Property\PropertyAccounts;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use stdClass;

final class PropertyController extends Controller
{
    use ValidatesUserGroupTrait;

    protected array $acceptedRoles = [UserRoleEnum::READ_ONLY, UserRoleEnum::MANAGE_TRANSACTIONS];

    private const array MONEY = ['nullable', 'integer', 'min:0', 'max:999999999999'];
    private const array DATE = ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2100-12-31'];

    public function index(Request $request, PropertyAccounts $accounts): View
    {
        $group = $this->validateUserGroup($request);
        $units = $this->units($group)->get();
        $tenants = $this->tenants($group)->get();
        $leases = $this->leases($group)->orderByDesc('property_leases.starts_on')->get();
        $movements = DB::table('property_movements')->whereIn('lease_id', $leases->pluck('id'))->get()->groupBy('lease_id');
        $today = LeaseSchedule::today();
        $pending = $movements->map(static fn ($items): int => $items->where('kind', 'pending')->whereNull('voided_at')->count());
        $active = $leases->filter(static fn (stdClass $lease): bool => $lease->starts_on <= $today && $lease->ends_on >= $today);
        $review = $leases->filter(static fn (stdClass $lease): bool => $lease->ends_on >= $today && !(bool) $lease->automatic_rent);
        $filters = ['all' => $leases, 'current' => $active, 'review' => $review,
            'pending' => $leases->filter(static fn (stdClass $lease): bool => $pending->get($lease->id, 0) > 0)];
        $filter = $request->query('filter', 'all');
        $filter = is_string($filter) && isset($filters[$filter]) ? $filter : 'all';
        $query = $request->query('q', '');
        $query = is_string($query) ? trim(mb_substr($query, 0, 100)) : '';
        $normalize = static fn (string $text): string => strtr(mb_strtolower($text), ['ي' => 'ی', 'ك' => 'ک', '‌' => ' ']);
        $matches = $filters[$filter]->filter(static fn (stdClass $lease): bool => str_contains($normalize($lease->unit_name . ' ' . $lease->tenant_name), $normalize($query)));
        $balances = $matches->mapWithKeys(static fn (stdClass $lease): array => [$lease->id => LeaseSchedule::balance($lease, $movements->get($lease->id, []), $today)]);

        return view('property.index', ['title' => 'املاک و اجاره‌ها', 'units' => $units, 'tenants' => $tenants, 'leases' => $matches,
            'balances' => $balances, 'accounts' => $accounts->choices($group), 'canEdit' => $this->canWrite($group),
            'filter' => $filter, 'query' => $query, 'today' => $today, 'pending' => $pending,
            'totals' => ['all' => $leases->count(), 'current' => $active->count(), 'review' => $review->count(), 'pending' => $pending->sum()],
            'import' => DB::table('property_legacy_imports')->where('user_group_id', $group->id)->value('result')]);
    }

    public function downloadLegacy(Request $request): Response
    {
        $group = $this->writeGroup($request);
        $archive = DB::table('property_legacy_imports')->where('user_group_id', $group->id)->firstOrFail();

        return response(Crypt::decryptString($archive->snapshot), headers: ['Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="hesabdar-property-source.json"', 'Cache-Control' => 'private, no-store']);
    }

    public function show(Request $request, int $lease, PropertyAccounts $accounts): View
    {
        $group = $this->validateUserGroup($request);
        $contract = $this->leases($group)->where('property_leases.id', $lease)->firstOrFail();
        $movements = DB::table('property_movements')->where('lease_id', $lease)->orderByDesc('occurred_on')->orderByDesc('id')->get();
        $checks = DB::table('property_checks')->where('lease_id', $lease)->orderBy('due_on')->get();
        $today = LeaseSchedule::today();

        return view('property.show', ['title' => $contract->unit_name, 'subTitle' => $contract->tenant_name, 'lease' => $contract,
            'movements' => $movements, 'checks' => $checks, 'dueDates' => LeaseSchedule::dates($contract),
            'operation' => $request->query('operation'),
            'balance' => LeaseSchedule::balance($contract, $movements, $today), 'today' => $today,
            'accounts' => $accounts->choices($group), 'canEdit' => $this->canWrite($group)]);
    }

    public function saveUnit(Request $request, ?int $unit = null): RedirectResponse
    {
        $group = $this->writeGroup($request);
        $name = Rule::unique('property_units', 'name')->where('user_group_id', $group->id);
        if (null !== $unit) {
            $this->units($group)->where('id', $unit)->firstOrFail();
            $name->ignore($unit);
        }
        $values = $request->validate(['name' => ['required', 'string', 'max:160', $name], 'address' => 'nullable|string|max:500']);
        $this->saveDetails($this->units($group), $unit, $group->id, $values);

        return redirect()->route('property.index')->with('success', 'ملک ذخیره شد.');
    }

    public function saveTenant(Request $request, ?int $tenant = null): RedirectResponse
    {
        $group = $this->writeGroup($request);
        $values = $request->validate(['name' => 'required|string|max:160', 'phone' => 'nullable|string|max:40']);
        $this->saveDetails($this->tenants($group), $tenant, $group->id, $values);

        return redirect()->route('property.index')->with('success', 'مستأجر ذخیره شد.');
    }

    public function saveLease(Request $request, PropertyAccounts $accounts, ?int $lease = null): RedirectResponse
    {
        $group = $this->writeGroup($request);
        $values = $request->validate([
            'unit_id' => 'required|integer|min:1', 'tenant_id' => 'required|integer|min:1',
            'starts_on' => self::DATE, 'ends_on' => [...self::DATE, 'after_or_equal:starts_on'],
            'first_due_on' => [...self::DATE, 'after_or_equal:starts_on', 'before_or_equal:ends_on'], 'due_day' => 'required|integer|min:1|max:31',
            'monthly_rent' => self::MONEY, 'deposit_due' => self::MONEY, 'opening_debt' => self::MONEY, 'opening_deposit' => self::MONEY,
            'bank_id' => 'required|integer|min:1', 'rent_account_id' => 'required|integer|min:1', 'deposit_account_id' => 'required|integer|min:1',
            'notes' => 'nullable|string|max:4000',
        ]);
        foreach (['monthly_rent', 'deposit_due', 'opening_debt', 'opening_deposit'] as $field) {
            $values[$field] = (int) ($values[$field] ?? 0);
        }
        $accounts->validate($group, $values, ['bank_id', 'rent_account_id', 'deposit_account_id']);
        $id = DB::transaction(function () use ($group, $values, $lease): int {
            $this->lockGroup($group);
            $this->units($group)->where('id', $values['unit_id'])->firstOrFail();
            $this->tenants($group)->where('id', $values['tenant_id'])->firstOrFail();
            $overlap = $this->leases($group)->where('unit_id', $values['unit_id'])
                ->where('starts_on', '<=', $values['ends_on'])->where('ends_on', '>=', $values['starts_on']);
            $unchangedDates = false;
            if (null !== $lease) {
                $current = $this->leases($group)->where('property_leases.id', $lease)->firstOrFail();
                $overlap->where('property_leases.id', '<>', $lease);
                $this->validateLeaseEdit($current, $values);
                $unchangedDates = (int) $current->unit_id === (int) $values['unit_id']
                    && $current->starts_on === $values['starts_on'] && $current->ends_on === $values['ends_on'];
            }
            if (!$unchangedDates && $overlap->exists()) {
                throw ValidationException::withMessages(['starts_on' => 'این ملک در این بازه قرارداد دیگری دارد.']);
            }
            if (null !== $lease) {
                DB::table('property_leases')->where('id', $lease)->update($values + ['updated_at' => now()]);
                return $lease;
            }
            return DB::table('property_leases')->insertGetId($values + ['created_at' => now(), 'updated_at' => now()]);
        }, 3);

        return $this->contractRedirect($id, 'قرارداد ذخیره شد.');
    }

    public function confirmLegacy(Request $request, int $lease): RedirectResponse
    {
        $group = $this->writeGroup($request);
        $data = $request->validate(['first_due_on' => ['nullable', ...array_slice(self::DATE, 1)],
            'due_day' => 'required_with:first_due_on|nullable|integer|min:1|max:31', 'opening_deposit' => self::MONEY]);
        DB::transaction(function () use ($group, $lease, $data): void {
            $this->lockGroup($group);
            $contract = $this->leases($group)->where('property_leases.id', $lease)->whereNotNull('imported_on')->firstOrFail();
            $values = [];
            if (isset($data['opening_deposit']) && !$contract->opening_deposit_known) {
                $values += ['opening_deposit' => (int) $data['opening_deposit'], 'opening_deposit_known' => true];
            }
            if (isset($data['first_due_on']) && !$contract->automatic_rent) {
                $lastCharge = DB::table('property_movements')->where('lease_id', $lease)->whereNull('voided_at')
                    ->where('kind', 'charge')->max('occurred_on');
                $date = $data['first_due_on'];
                if ($date < $contract->starts_on || $date > $contract->ends_on || (null !== $lastCharge && $date <= $lastCharge)) {
                    throw ValidationException::withMessages(['first_due_on' => 'سررسید جدید باید در بازهٔ قرارداد و بعد از آخرین بدهی ثبت‌شده باشد.']);
                }
                $values += ['first_due_on' => $date, 'due_day' => $data['due_day'], 'automatic_rent' => true];
            }
            if ([] !== $values) {
                DB::table('property_leases')->where('id', $lease)->update($values + ['updated_at' => now()]);
            }
        }, 3);

        return $this->contractRedirect($lease, 'تطبیق قرارداد ذخیره شد.');
    }

    public function saveCheck(Request $request, int $lease): RedirectResponse
    {
        $group = $this->writeGroup($request);
        $data = $request->validate(['number' => 'required|string|max:57', 'purpose' => 'required|in:rent,deposit,guarantee',
            'due_on' => self::DATE, 'amount' => ['required', 'integer', 'min:1', 'max:999999999999']]);
        DB::transaction(function () use ($group, $lease, $data): void {
            $this->lockGroup($group);
            $this->leases($group)->where('property_leases.id', $lease)->firstOrFail();
            if (DB::table('property_checks')->where('lease_id', $lease)->where('number', $data['number'])->exists()) {
                throw ValidationException::withMessages(['number' => 'این شماره چک برای قرارداد ثبت شده است.']);
            }
            DB::table('property_checks')->insert($data + ['lease_id' => $lease, 'created_at' => now(), 'updated_at' => now()]);
        }, 3);

        return $this->contractRedirect($lease, 'چک ثبت شد.');
    }

    public function checkStatus(Request $request, int $lease, int $check): RedirectResponse
    {
        $group = $this->writeGroup($request);
        $data = $request->validate(['status' => 'required|in:pending,bounced,returned']);
        DB::transaction(function () use ($group, $lease, $check, $data): void {
            $this->lockGroup($group);
            $this->leases($group)->where('property_leases.id', $lease)->firstOrFail();
            $query = DB::table('property_checks')->where('id', $check)->where('lease_id', $lease);
            if ('collected' === $query->firstOrFail()->status) {
                throw ValidationException::withMessages(['status' => 'ابتدا ثبت وصول این چک را از گردش قرارداد ابطال کنید.']);
            }
            $query->update($data + ['updated_at' => now()]);
        }, 3);

        return $this->contractRedirect($lease, 'وضعیت چک ذخیره شد.');
    }

    public function record(Request $request, int $lease, LeaseMovements $movements): RedirectResponse
    {
        $group = $this->writeGroup($request);
        $data = $request->validate([
            'reference' => 'required|uuid', 'kind' => 'required|in:receipt,refund,collection,charge',
            'occurred_on' => [...self::DATE, 'before_or_equal:' . LeaseSchedule::today()],
            'rent' => self::MONEY, 'deposit' => self::MONEY, 'charge' => self::MONEY,
            'check_id' => 'required_if:kind,collection|nullable|integer|min:1', 'description' => 'nullable|string|max:200',
            'bank_id' => 'nullable|integer|min:1', 'adopt' => 'nullable|integer|min:1', 'separate' => 'nullable|boolean',
            'receipt_id' => 'nullable|integer|min:1',
        ]);
        DB::transaction(function () use ($group, $lease, $data, $movements): void {
            $this->lockGroup($group);
            $contract = $this->leases($group)->where('property_leases.id', $lease)->firstOrFail();
            $movements->record($this->user, $group, $contract, $data);
        }, 3);

        return $this->contractRedirect($lease, 'گردش قرارداد ثبت شد.');
    }

    public function void(Request $request, int $lease, int $movement, LeaseMovements $movements): RedirectResponse
    {
        $group = $this->writeGroup($request);
        $data = $request->validate(['reason' => 'required|string|max:200']);
        DB::transaction(function () use ($group, $lease, $movement, $data, $movements): void {
            $this->lockGroup($group);
            $contract = $this->leases($group)->where('property_leases.id', $lease)->firstOrFail();
            $movements->void($this->user, $group, $contract, $movement, $data['reason']);
        }, 3);

        return $this->contractRedirect($lease, 'ثبت از گردش فعال قرارداد خارج شد.');
    }

    private function saveDetails(Builder $query, ?int $id, int $groupId, array $values): void
    {
        if (null === $id) {
            $query->insert($values + ['user_group_id' => $groupId, 'created_at' => now(), 'updated_at' => now()]);
            return;
        }
        $query->where('id', $id)->firstOrFail();
        $query->update($values + ['updated_at' => now()]);
    }

    private function validateLeaseEdit(stdClass $lease, array $values): void
    {
        $hasHistory = DB::table('property_movements')->where('lease_id', $lease->id)->exists()
            || DB::table('property_checks')->where('lease_id', $lease->id)->exists();
        if (!$hasHistory) {
            return;
        }
        $fixed = ['unit_id', 'tenant_id', 'starts_on', 'first_due_on', 'due_day', 'monthly_rent', 'opening_debt', 'opening_deposit', 'deposit_account_id'];
        foreach ($fixed as $field) {
            if ((string) $lease->{$field} !== (string) $values[$field]) {
                throw ValidationException::withMessages([$field => 'این فیلد پس از ثبت گردش یا چک قابل تغییر نیست.']);
            }
        }
    }

    private function contractRedirect(int $lease, string $message): RedirectResponse
    {
        return redirect()->route('property.show', $lease)->with('success', $message);
    }

    private function lockGroup(UserGroup $group): void
    {
        DB::table('user_groups')->where('id', $group->id)->lockForUpdate()->first();
    }

    private function writeGroup(Request $request): UserGroup
    {
        $group = $this->validateUserGroup($request);
        abort_unless($this->canWrite($group), 403);

        return $group;
    }

    private function canWrite(UserGroup $group): bool
    {
        return $this->user->hasRoleInGroupOrOwner($group, UserRoleEnum::MANAGE_TRANSACTIONS);
    }

    private function units(UserGroup $group): Builder
    {
        return DB::table('property_units')->where('user_group_id', $group->id);
    }

    private function tenants(UserGroup $group): Builder
    {
        return DB::table('property_tenants')->where('user_group_id', $group->id);
    }

    private function leases(UserGroup $group): Builder
    {
        return DB::table('property_leases')->join('property_units as unit', 'unit.id', '=', 'property_leases.unit_id')
            ->join('property_tenants as tenant', 'tenant.id', '=', 'property_leases.tenant_id')
            ->where('unit.user_group_id', $group->id)->where('tenant.user_group_id', $group->id)
            ->select(['property_leases.*', 'unit.name as unit_name', 'tenant.name as tenant_name']);
    }
}
