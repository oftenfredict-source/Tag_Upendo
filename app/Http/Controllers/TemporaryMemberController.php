<?php

namespace App\Http\Controllers;

use App\Models\TemporaryMember;
use App\Services\ActivityLogger;
use App\Services\MemberRegistrationService;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TemporaryMemberController extends Controller
{
    public function index(Request $request)
    {
        $query = TemporaryMember::with('recorder')->latest();

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        $temporaryMembers = $query->paginate(20)->withQueryString();

        return view('temporary-members.index', [
            'temporaryMembers' => $temporaryMembers,
            'total' => TemporaryMember::count(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validateMember($request);
        $this->assertUniquePhone($validated['phone_number']);

        $member = TemporaryMember::create([
            'name' => $validated['name'],
            'phone_number' => $validated['phone_number'],
            'notes' => $validated['notes'] ?? null,
            'recorded_by' => auth()->id(),
        ]);

        ActivityLogger::log(
            'temporary-members.store',
            __('Registered temporary member :name', ['name' => $member->name])
        );

        return redirect()
            ->route('temporary-members.index')
            ->with('success', __('Temporary member registered successfully.'));
    }

    public function update(Request $request, TemporaryMember $temporaryMember)
    {
        $validated = $this->validateMember($request);
        $this->assertUniquePhone($validated['phone_number'], $temporaryMember->id);

        $temporaryMember->update([
            'name' => $validated['name'],
            'phone_number' => $validated['phone_number'],
            'notes' => $validated['notes'] ?? null,
        ]);

        return redirect()
            ->route('temporary-members.index')
            ->with('success', __('Temporary member updated successfully.'));
    }

    public function destroy(TemporaryMember $temporaryMember)
    {
        $name = $temporaryMember->name;
        $temporaryMember->delete();

        ActivityLogger::log(
            'temporary-members.destroy',
            __('Deleted temporary member :name', ['name' => $name])
        );

        return redirect()
            ->route('temporary-members.index')
            ->with('success', __('Temporary member deleted.'));
    }

    public function sendSms(Request $request, TemporaryMember $temporaryMember, SmsService $smsService)
    {
        if ($error = $this->smsConfigError($smsService)) {
            return back()->with('error', $error);
        }

        $validated = $request->validate([
            'message' => 'required|string|max:1000',
        ]);

        $result = $smsService->sendSingle($temporaryMember->phone_number, $validated['message']);

        if (! ($result['success'] ?? false)) {
            return back()->with('error', $result['message'] ?? __('Failed to send SMS.'));
        }

        $temporaryMember->update(['last_sms_at' => now()]);

        ActivityLogger::log(
            'temporary-members.sms',
            __('Sent SMS to temporary member :name', ['name' => $temporaryMember->name])
        );

        return back()->with('success', __('SMS sent to :name.', ['name' => $temporaryMember->name]));
    }

    public function sendBulkSms(Request $request, SmsService $smsService)
    {
        if ($error = $this->smsConfigError($smsService)) {
            return back()->with('error', $error);
        }

        $validated = $request->validate([
            'message' => 'required|string|max:1000',
            'temporary_member_ids' => 'nullable|array',
            'temporary_member_ids.*' => 'exists:temporary_members,id',
        ]);

        $query = TemporaryMember::query()->whereNotNull('phone_number')->where('phone_number', '!=', '');

        if (! empty($validated['temporary_member_ids'])) {
            $query->whereIn('id', $validated['temporary_member_ids']);
        }

        $recipients = $query->get();

        if ($recipients->isEmpty()) {
            return back()->with('error', __('Select at least one temporary member with a phone number.'));
        }

        $sent = 0;
        $failed = 0;
        $lastError = null;

        foreach ($recipients->chunk(50) as $chunk) {
            $phones = $chunk->pluck('phone_number')->all();
            $result = $smsService->sendMultiple($phones, $validated['message']);

            if ($result['success'] ?? false) {
                TemporaryMember::whereIn('id', $chunk->pluck('id'))->update(['last_sms_at' => now()]);
                $sent += $chunk->count();
                continue;
            }

            $lastError = $result['message'] ?? $lastError;

            foreach ($chunk as $member) {
                $single = $smsService->sendSingle($member->phone_number, $validated['message']);
                if ($single['success'] ?? false) {
                    $member->update(['last_sms_at' => now()]);
                    $sent++;
                } else {
                    $lastError = $single['message'] ?? $lastError;
                    $failed++;
                }
            }
        }

        if ($sent === 0) {
            $error = $lastError
                ? __('SMS could not be sent: :reason', ['reason' => $lastError])
                : __('SMS could not be sent. Check your token, sender ID, and phone numbers.');

            return back()->with('error', $error);
        }

        $message = __('SMS sent to :count temporary members.', ['count' => $sent]);
        if ($failed > 0) {
            $message .= ' '.__(':count failed.', ['count' => $failed]);
        }

        ActivityLogger::log('temporary-members.bulk-sms', $message);

        return back()->with('success', $message);
    }

    /** @return array{name: string, phone_number: string, notes: ?string} */
    protected function validateMember(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'phone_number' => 'required|string|max:20',
            'notes' => 'nullable|string|max:500',
        ]);
    }

    protected function assertUniquePhone(string $phone, ?int $ignoreId = null): void
    {
        MemberRegistrationService::assertPhoneNotAlreadyUsed($phone);

        if (TemporaryMember::phoneAlreadyRegistered($phone, $ignoreId)) {
            throw ValidationException::withMessages([
                'phone_number' => __('This phone number is already registered as a temporary member.'),
            ]);
        }
    }

    protected function smsConfigError(SmsService $smsService): ?string
    {
        if (! $smsService->isEnabled()) {
            return __('SMS is not configured. Add your API token in System Settings → SMS.');
        }

        return null;
    }
}
