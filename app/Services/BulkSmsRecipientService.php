<?php

namespace App\Services;

use App\Models\Member;
use App\Models\ServiceGuest;
use App\Models\TemporaryMember;
use Illuminate\Support\Collection;

class BulkSmsRecipientService
{
    /**
     * Everyone in the system who has a phone number.
     * Duplicate phones are kept once, preferring church members, then temporary members, then guests.
     *
     * @return Collection<int, array{key: string, type: string, id: int, name: string, phone: string, member_id: int|null}>
     */
    public function all(): Collection
    {
        return $this->uniqueByPhone(
            $this->members()->concat($this->temporaryMembers())->concat($this->guests())
        );
    }

    /**
     * @param  array<int, string>  $keys
     * @return Collection<int, array{key: string, type: string, id: int, name: string, phone: string, member_id: int|null}>
     */
    public function selected(array $keys): Collection
    {
        $wanted = collect($keys)->filter()->unique()->values();

        return $this->all()->filter(fn (array $recipient) => $wanted->contains($recipient['key']))->values();
    }

    /**
     * @return Collection<int, array{key: string, type: string, id: int, name: string, phone: string, member_id: int|null}>
     */
    public function department(int $departmentId): Collection
    {
        return $this->uniqueByPhone(
            $this->members()->filter(fn (array $recipient) => (int) ($recipient['department_id'] ?? 0) === $departmentId)
        );
    }

    public function optionLabel(array $recipient): string
    {
        $type = match ($recipient['type']) {
            'temporary' => __('Temporary'),
            'guest' => __('Guest'),
            default => __('Member'),
        };

        return sprintf('%s (%s) — %s', $recipient['name'], $recipient['phone'], $type);
    }

    /**
     * @return Collection<int, array{key: string, type: string, id: int, name: string, phone: string, member_id: int|null, department_id: int|null}>
     */
    protected function members(): Collection
    {
        return Member::query()
            ->adultMembers()
            ->active()
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '')
            ->orderBy('name')
            ->get(['id', 'name', 'phone_number', 'department_id', 'parent_id', 'date_of_birth', 'guardian_name'])
            ->map(fn (Member $member) => [
                'key' => 'member:'.$member->id,
                'type' => 'member',
                'id' => $member->id,
                'name' => $member->name,
                'phone' => $member->phone_number,
                'member_id' => $member->id,
                'department_id' => $member->department_id,
            ]);
    }

    /**
     * @return Collection<int, array{key: string, type: string, id: int, name: string, phone: string, member_id: int|null}>
     */
    protected function temporaryMembers(): Collection
    {
        return TemporaryMember::query()
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '')
            ->orderBy('name')
            ->get(['id', 'name', 'phone_number'])
            ->map(fn (TemporaryMember $member) => [
                'key' => 'temporary:'.$member->id,
                'type' => 'temporary',
                'id' => $member->id,
                'name' => $member->name,
                'phone' => $member->phone_number,
                'member_id' => null,
            ]);
    }

    /**
     * @return Collection<int, array{key: string, type: string, id: int, name: string, phone: string, member_id: int|null}>
     */
    protected function guests(): Collection
    {
        $seen = [];
        $recipients = collect();

        ServiceGuest::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->latest('id')
            ->get(['id', 'name', 'phone'])
            ->each(function (ServiceGuest $guest) use (&$seen, $recipients) {
                $phoneKey = MemberRegistrationService::phoneMatchKey($guest->phone);
                if ($phoneKey === '' || isset($seen[$phoneKey])) {
                    return;
                }

                $seen[$phoneKey] = true;
                $recipients->push([
                    'key' => 'guest:'.$guest->id,
                    'type' => 'guest',
                    'id' => $guest->id,
                    'name' => $guest->name,
                    'phone' => $guest->phone,
                    'member_id' => null,
                ]);
            });

        return $recipients->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * @param  Collection<int, array{key: string, type: string, id: int, name: string, phone: string, member_id: int|null}>  $recipients
     * @return Collection<int, array{key: string, type: string, id: int, name: string, phone: string, member_id: int|null}>
     */
    protected function uniqueByPhone(Collection $recipients): Collection
    {
        $seen = [];

        return $recipients->filter(function (array $recipient) use (&$seen) {
            $key = MemberRegistrationService::phoneMatchKey($recipient['phone'] ?? null);
            if ($key === '' || isset($seen[$key])) {
                return false;
            }

            $seen[$key] = true;

            return true;
        })->values();
    }
}
