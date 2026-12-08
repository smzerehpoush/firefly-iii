<?php

declare(strict_types=1);

namespace FireflyIII\Support\Property;

use FireflyIII\Enums\UserRoleEnum;
use FireflyIII\User;
use Illuminate\Support\Facades\DB;

final class PropertyOverview
{
    public function forUser(User $user, string $today): array
    {
        $group = $user->userGroup;
        if (!$group || !$user->hasRoleInGroupOrOwner($group, UserRoleEnum::READ_ONLY)
            && !$user->hasRoleInGroupOrOwner($group, UserRoleEnum::MANAGE_TRANSACTIONS)) {
            return ['pending' => 0, 'reviews' => 0, 'upcoming' => []];
        }
        $leases = DB::table('property_leases as lease')
            ->join('property_units as unit', 'unit.id', '=', 'lease.unit_id')
            ->join('property_tenants as tenant', 'tenant.id', '=', 'lease.tenant_id')
            ->where('unit.user_group_id', $group->id)->where('tenant.user_group_id', $group->id)
            ->get(['lease.*', 'unit.name as unit_name', 'tenant.name as tenant_name']);
        $pending = DB::table('property_movements')->whereIn('lease_id', $leases->pluck('id'))
            ->where('kind', 'pending')->whereNull('voided_at')->count();
        $open = $leases->where('ends_on', '>=', $today);
        $upcoming = $open->filter(static fn ($lease): bool => (bool) $lease->automatic_rent)
            ->map(static function ($lease) use ($today): array {
                $dates = array_values(array_filter(LeaseSchedule::dates($lease), static fn (string $date): bool => $date >= $today));
                return ['lease' => $lease, 'due' => $dates[0] ?? null];
            })->filter(static fn (array $item): bool => null !== $item['due'])->sortBy('due')->take(3)->values()->all();

        return ['pending' => $pending, 'reviews' => $open->where('automatic_rent', false)->count(), 'upcoming' => $upcoming];
    }
}
