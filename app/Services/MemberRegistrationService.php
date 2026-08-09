<?php

namespace App\Services;

use App\Models\Member;
use App\Models\MemberRegistrationRequest;
use App\Models\RegistrationLink;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class MemberRegistrationService
{
    /** @return array<string, mixed> */
    public function validationRules(Request $request, bool $allowExistingSpouse = true): array
    {
        $rules = [
            'name' => 'required|string|max:255',
            'phone_number' => 'required|string|max:20',
            'email' => 'nullable|email|max:255',
            'gender' => 'nullable|in:male,female',
            'date_of_birth' => 'nullable|date|before:today',
            'birth_mkoa' => 'nullable|string|max:255',
            'birth_wilaya' => 'nullable|string|max:255',
            'residence_mkoa' => 'nullable|string|max:255',
            'residence_wilaya' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:255',
            'marital_status' => 'nullable|in:single,married,widowed,divorced',
            'date_joined' => 'nullable|date',
            'is_baptized' => 'required|in:0,1',
            'baptism_date' => 'nullable|date',
            'occupation' => 'nullable|string|max:255',
            'member_type' => 'required|in:member,visitor,new_convert',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:20',
            'notes' => 'nullable|string|max:1000',
            'department_id' => 'nullable|exists:departments,id',
            'spouse_is_member' => 'nullable|in:0,1',
            'spouse_mode' => 'nullable|in:new,existing',
            'existing_spouse_id' => 'nullable|exists:members,id',
            'spouse_name' => 'nullable|string|max:255',
            'spouse_phone_number' => 'nullable|string|max:20',
            'spouse_email' => 'nullable|email|max:255',
            'spouse_gender' => 'nullable|in:male,female',
            'spouse_date_of_birth' => 'nullable|date|before:today',
            'spouse_occupation' => 'nullable|string|max:255',
            'spouse_member_type' => 'nullable|in:member,visitor,new_convert',
            'spouse_department_id' => 'nullable|exists:departments,id',
            'spouse_is_baptized' => 'nullable|in:0,1',
            'spouse_baptism_date' => 'nullable|date',
            'spouse_date_joined' => 'nullable|date',
            'spouse_birth_mkoa' => 'nullable|string|max:255',
            'spouse_birth_wilaya' => 'nullable|string|max:255',
        ];

        if ($request->input('marital_status') === 'married' && $request->input('spouse_is_member') === '1') {
            if ($allowExistingSpouse) {
                $rules['spouse_mode'] = 'required|in:new,existing';

                if ($request->input('spouse_mode') === 'existing') {
                    $rules['existing_spouse_id'] = 'required|exists:members,id';
                } else {
                    $rules['spouse_name'] = 'required|string|max:255';
                    $rules['spouse_phone_number'] = 'required|string|max:20';
                    $rules['spouse_member_type'] = 'required|in:member,visitor,new_convert';
                    $rules['spouse_is_baptized'] = 'required|in:0,1';
                }
            } else {
                $rules['spouse_name'] = 'required|string|max:255';
                $rules['spouse_phone_number'] = 'required|string|max:20';
                $rules['spouse_member_type'] = 'required|in:member,visitor,new_convert';
                $rules['spouse_is_baptized'] = 'required|in:0,1';
            }
        }

        return array_merge($rules, self::childrenValidationRules());
    }

    /** @return array<string, mixed> */
    public static function childrenValidationRules(): array
    {
        return [
            'has_children' => 'nullable|in:0,1',
            'children' => 'nullable|array',
            'children.*.name' => 'nullable|string|max:255',
            'children.*.gender' => 'nullable|in:male,female',
            'children.*.date_of_birth' => self::childDateOfBirthValidationRules(),
        ];
    }

    /** @return array<int, string|\Closure> */
    public static function childDateOfBirthValidationRules(): array
    {
        return [
            'nullable',
            'date',
            'before_or_equal:today',
            function (string $attribute, mixed $value, \Closure $fail): void {
                if (! $value) {
                    return;
                }

                if (self::childAgeFromDate($value) > Member::MAX_CHILD_AGE) {
                    $fail(__('Child must be 18 years or younger'));
                }
            },
        ];
    }

    public static function childAgeFromDate(?string $dateOfBirth): ?int
    {
        if (! $dateOfBirth) {
            return null;
        }

        return Carbon::parse($dateOfBirth)->age;
    }

    /** @param array<string, mixed> $child */
    public static function resolveChildDateOfBirth(array $child): ?string
    {
        if (! empty($child['date_of_birth'])) {
            return (string) $child['date_of_birth'];
        }

        if (isset($child['birth_year']) && $child['birth_year'] !== '') {
            return self::dateOfBirthFromBirthYear((int) $child['birth_year']);
        }

        return null;
    }

    /** @return array<int, array{name: string, gender: ?string, date_of_birth: ?string}> */
    public static function normalizeChildrenInput(array $validated): array
    {
        if (($validated['has_children'] ?? '0') !== '1') {
            return [];
        }

        $children = [];

        foreach ($validated['children'] ?? [] as $child) {
            $name = trim((string) ($child['name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $dateOfBirth = self::resolveChildDateOfBirth($child);

            $children[] = [
                'name' => $name,
                'gender' => $child['gender'] ?? null,
                'date_of_birth' => $dateOfBirth,
            ];
        }

        return $children;
    }

    /** @param array<int, array{name: string, gender: ?string, date_of_birth: ?string}> $children */
    public function createChildren(Member $parent, array $children): int
    {
        $count = 0;

        foreach ($children as $child) {
            self::assertValidChildDateOfBirth($child['date_of_birth'] ?? null);

            Member::create([
                'name' => $child['name'],
                'gender' => $child['gender'] ?? null,
                'date_of_birth' => $child['date_of_birth'] ?? null,
                'parent_id' => $parent->id,
                'phone_number' => $parent->phone_number,
                'residence_mkoa' => $parent->residence_mkoa,
                'residence_wilaya' => $parent->residence_wilaya,
                'address' => $parent->address,
                'department_id' => $parent->department_id,
                'member_type' => 'member',
                'marital_status' => 'single',
                'is_baptized' => false,
            ]);
            $count++;
        }

        return $count;
    }

    public static function dateOfBirthFromBirthYear(?int $birthYear): ?string
    {
        if (! $birthYear) {
            return null;
        }

        return sprintf('%d-01-01', $birthYear);
    }

    public static function assertValidChildDateOfBirth(?string $dateOfBirth): void
    {
        if (! $dateOfBirth) {
            return;
        }

        $age = self::childAgeFromDate($dateOfBirth);
        if ($age === null || $age > Member::MAX_CHILD_AGE) {
            throw ValidationException::withMessages([
                'date_of_birth' => __('Child must be 18 years or younger'),
            ]);
        }
    }

    /** @return array{member: Member, accounts: array<int, array<string, string>>} */
    public function registerFromValidated(array $validated): array
    {
        $validated['is_baptized'] = (bool) $validated['is_baptized'];
        if (! $validated['is_baptized']) {
            $validated['baptism_date'] = null;
        }

        $children = self::normalizeChildrenInput($validated);

        $memberData = collect($validated)->except([
            'spouse_is_member',
            'spouse_mode',
            'existing_spouse_id',
            'spouse_name',
            'spouse_phone_number',
            'spouse_email',
            'spouse_gender',
            'spouse_date_of_birth',
            'spouse_occupation',
            'spouse_member_type',
            'spouse_department_id',
            'spouse_is_baptized',
            'spouse_baptism_date',
            'spouse_date_joined',
            'spouse_birth_mkoa',
            'spouse_birth_wilaya',
            'has_children',
            'children',
        ])->all();

        $member = null;
        $newAccounts = [];

        DB::transaction(function () use (&$member, &$newAccounts, $memberData, $validated, $children) {
            $member = Member::create($memberData);
            $member->update(['member_code' => MemberAccountService::generateMemberCode()]);

            $account = app(MemberAccountService::class)->provision($member->fresh());
            if ($account) {
                $newAccounts[] = $account;
            }

            if (
                ($validated['marital_status'] ?? null) === 'married'
                && ($validated['spouse_is_member'] ?? null) === '1'
            ) {
                $this->linkOrCreateSpouse($member, $validated);

                $spouse = $member->fresh()->spouse;
                if ($spouse && ! $spouse->member_code) {
                    $spouse->update(['member_code' => MemberAccountService::generateMemberCode()]);
                }
                if ($spouse) {
                    $spouseAccount = app(MemberAccountService::class)->provision($spouse->fresh());
                    if ($spouseAccount) {
                        $newAccounts[] = $spouseAccount;
                    }
                }
            }

            if ($children !== []) {
                $this->createChildren($member->fresh(), $children);
            }
        });

        return [
            'member' => $member->fresh(),
            'accounts' => $newAccounts,
        ];
    }

    public function createPendingRequest(RegistrationLink $link, array $validated): MemberRegistrationRequest
    {
        $validated['is_baptized'] = (bool) ($validated['is_baptized'] ?? false);
        if (! $validated['is_baptized']) {
            $validated['baptism_date'] = null;
        }

        if (($validated['marital_status'] ?? null) === 'married' && ($validated['spouse_is_member'] ?? null) === '1') {
            $validated['spouse_mode'] = 'new';
        }

        $lockName = 'member_reg_'.substr(
            self::phoneMatchKey($validated['phone_number'] ?? null)
                ?: md5(strtolower((string) ($validated['name'] ?? ''))),
            0,
            32
        );

        $locked = (int) (DB::selectOne('SELECT GET_LOCK(?, 10) AS l', [$lockName])->l ?? 0);
        if ($locked !== 1) {
            throw ValidationException::withMessages([
                'phone_number' => __('Your registration is already being submitted. Please wait a moment and try again.'),
            ]);
        }

        try {
            $this->assertNoDuplicatePublicRegistration($validated);

            return DB::transaction(function () use ($link, $validated) {
                $request = MemberRegistrationRequest::create([
                    'registration_link_id' => $link->id,
                    'status' => 'pending',
                    'payload' => $validated,
                    'applicant_name' => $validated['name'],
                    'applicant_phone' => $validated['phone_number'] ?? null,
                    'applicant_email' => $validated['email'] ?? null,
                ]);

                $link->increment('uses_count');

                return $request;
            });
        } finally {
            DB::select('SELECT RELEASE_LOCK(?) AS r', [$lockName]);
        }
    }

    public function assertNoDuplicatePublicRegistration(array $validated): void
    {
        $phone = $validated['phone_number'] ?? null;
        $email = $validated['email'] ?? null;

        if (filled($phone) && $this->pendingRequestExistsForPhone($phone)) {
            throw ValidationException::withMessages([
                'phone_number' => __('A registration with this phone number is already pending review. Please wait for approval.'),
            ]);
        }

        if (filled($email) && $this->pendingRequestExistsForEmail($email)) {
            throw ValidationException::withMessages([
                'email' => __('A registration with this email is already pending review. Please wait for approval.'),
            ]);
        }

        self::assertPhoneNotAlreadyUsed($phone);
    }

    public static function assertPhoneNotAlreadyUsed(?string $phone, ?int $ignoreMemberId = null): void
    {
        if (! filled($phone) || ! self::phoneMatchKey($phone)) {
            return;
        }

        $exists = Member::active()
            ->where('phone_number', 'like', '%'.self::phoneMatchKey($phone).'%')
            ->when($ignoreMemberId, fn ($q) => $q->where('id', '!=', $ignoreMemberId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'phone_number' => __('This phone number is already registered as a church member.'),
            ]);
        }
    }

    protected function pendingRequestExistsForPhone(string $phone): bool
    {
        $key = self::phoneMatchKey($phone);
        if ($key === '') {
            return false;
        }

        return MemberRegistrationRequest::where('status', 'pending')
            ->where('applicant_phone', 'like', '%'.$key.'%')
            ->exists();
    }

    protected function pendingRequestExistsForEmail(string $email): bool
    {
        return MemberRegistrationRequest::where('status', 'pending')
            ->whereRaw('LOWER(applicant_email) = ?', [strtolower(trim($email))])
            ->exists();
    }

    public static function phoneMatchKey(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if ($digits === '') {
            return '';
        }

        return strlen($digits) >= 9 ? substr($digits, -9) : $digits;
    }

    /** @return array{member: Member, accounts: array<int, array<string, string>>} */
    public function approve(MemberRegistrationRequest $registrationRequest, User $reviewer): array
    {
        if (! $registrationRequest->isPending()) {
            throw new InvalidArgumentException(__('This registration request has already been processed.'));
        }

        $result = $this->registerFromValidated($registrationRequest->payload);

        $registrationRequest->update([
            'status' => 'approved',
            'member_id' => $result['member']->id,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'rejection_reason' => null,
        ]);

        ActivityLogger::log(
            'member_registration.approve',
            __('Approved member registration for :name', ['name' => $registrationRequest->applicant_name]),
            $reviewer
        );

        return $result;
    }

    public function reject(MemberRegistrationRequest $registrationRequest, User $reviewer, ?string $reason = null): void
    {
        if (! $registrationRequest->isPending()) {
            throw new InvalidArgumentException(__('This registration request has already been processed.'));
        }

        $registrationRequest->update([
            'status' => 'rejected',
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ]);

        ActivityLogger::log(
            'member_registration.reject',
            __('Rejected member registration for :name', ['name' => $registrationRequest->applicant_name]),
            $reviewer
        );
    }

    protected function linkOrCreateSpouse(Member $member, array $validated): void
    {
        if (($validated['spouse_mode'] ?? '') === 'existing') {
            $spouse = Member::findOrFail($validated['existing_spouse_id']);

            if ($spouse->id === $member->id || $spouse->spouse_id) {
                return;
            }

            $member->update([
                'spouse_id' => $spouse->id,
                'marital_status' => 'married',
            ]);
            $spouse->update([
                'spouse_id' => $member->id,
                'marital_status' => 'married',
            ]);

            if (! $spouse->member_code) {
                $spouse->update(['member_code' => MemberAccountService::generateMemberCode()]);
            }

            return;
        }

        $spouseGender = $member->gender === 'male' ? 'female' : ($member->gender === 'female' ? 'male' : null);
        $spouseBaptized = (bool) ($validated['spouse_is_baptized'] ?? false);

        $spouse = Member::create([
            'name' => $validated['spouse_name'],
            'phone_number' => $validated['spouse_phone_number'],
            'email' => $validated['spouse_email'] ?? null,
            'gender' => $spouseGender,
            'date_of_birth' => $validated['spouse_date_of_birth'] ?? null,
            'occupation' => $validated['spouse_occupation'] ?? null,
            'member_type' => $validated['spouse_member_type'] ?? 'member',
            'department_id' => $validated['spouse_department_id'] ?? $member->department_id,
            'is_baptized' => $spouseBaptized,
            'baptism_date' => $spouseBaptized ? ($validated['spouse_baptism_date'] ?? null) : null,
            'date_joined' => $validated['spouse_date_joined'] ?? $member->date_joined,
            'marital_status' => 'married',
            'birth_mkoa' => $validated['spouse_birth_mkoa'] ?? null,
            'birth_wilaya' => $validated['spouse_birth_wilaya'] ?? null,
            'residence_mkoa' => $member->residence_mkoa,
            'residence_wilaya' => $member->residence_wilaya,
            'address' => $member->address,
            'emergency_contact_name' => $member->name,
            'emergency_contact_phone' => $member->phone_number,
        ]);

        $member->update([
            'spouse_id' => $spouse->id,
            'marital_status' => 'married',
        ]);
        $spouse->update(['spouse_id' => $member->id]);
    }
}
