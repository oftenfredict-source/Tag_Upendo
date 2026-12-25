<?php

namespace App\Http\Controllers;

use App\Models\FollowUp;
use App\Models\TemporaryMember;
use App\Services\BulkSmsRecipientService;
use App\Services\SmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class BulkSmsController extends Controller
{
    public function create(BulkSmsRecipientService $recipients)
    {
        $departments = \App\Models\Department::orderBy('name')->get();
        $people = $recipients->all();

        return view('bulk_sms.create', compact('departments', 'people', 'recipients'));
    }

    public function store(Request $request, SmsService $smsService, BulkSmsRecipientService $recipientService)
    {
        if (! $smsService->isEnabled()) {
            return back()
                ->withInput()
                ->with('error', __('SMS is not configured. Add your API token in System Settings → SMS.'));
        }

        $validated = $request->validate([
            'target' => 'required|string|in:all,department,member',
            'department_id' => 'required_if:target,department|nullable|exists:departments,id',
            'recipient_keys' => 'required_if:target,member|array',
            'recipient_keys.*' => 'string',
            'message' => 'required|string|max:1000',
        ]);

        $recipients = match ($validated['target']) {
            'department' => $recipientService->department((int) $validated['department_id']),
            'member' => $recipientService->selected($validated['recipient_keys'] ?? []),
            default => $recipientService->all(),
        };

        if ($recipients->isEmpty()) {
            return back()->withInput()->with('error', __('No people with valid phone numbers were found.'));
        }

        [$sent, $failed, $lastError] = $this->dispatchSms($recipients, $validated['message'], $smsService);

        if ($sent === 0) {
            $error = $lastError
                ? __('SMS could not be sent: :reason', ['reason' => $lastError])
                : __('SMS could not be sent. Check your token, sender ID, and phone numbers.');

            return back()->withInput()->with('error', $error);
        }

        $message = __('Bulk SMS sent successfully to :count people.', ['count' => $sent]);
        if ($failed > 0) {
            $message .= ' '.__(':count failed.', ['count' => $failed]);
        }

        return redirect()->route('follow-ups.index')->with('success', $message);
    }

    /**
     * @param  Collection<int, array{key: string, type: string, id: int, name: string, phone: string, member_id: int|null}>  $recipients
     * @return array{0: int, 1: int, 2: string|null}
     */
    protected function dispatchSms(Collection $recipients, string $message, SmsService $smsService): array
    {
        $sent = 0;
        $failed = 0;
        $lastError = null;

        foreach ($recipients->chunk(50) as $chunk) {
            $phones = $chunk->pluck('phone')->all();
            $result = $smsService->sendMultiple($phones, $message);

            if ($result['success'] ?? false) {
                foreach ($chunk as $recipient) {
                    $this->recordSend($recipient, $message);
                    $sent++;
                }
                continue;
            }

            $lastError = $result['message'] ?? $lastError;

            foreach ($chunk as $recipient) {
                $single = $smsService->sendSingle($recipient['phone'], $message);
                if ($single['success'] ?? false) {
                    $this->recordSend($recipient, $message);
                    $sent++;
                } else {
                    $lastError = $single['message'] ?? $lastError;
                    $failed++;
                }
            }
        }

        return [$sent, $failed, $lastError];
    }

    /** @param array{type: string, id: int, member_id: int|null} $recipient */
    protected function recordSend(array $recipient, string $message): void
    {
        if (! empty($recipient['member_id'])) {
            FollowUp::create([
                'member_id' => $recipient['member_id'],
                'message' => $message,
                'status' => 'sent',
                'scheduled_at' => null,
            ]);
        }

        if ($recipient['type'] === 'temporary') {
            TemporaryMember::where('id', $recipient['id'])->update(['last_sms_at' => now()]);
        }
    }
}
