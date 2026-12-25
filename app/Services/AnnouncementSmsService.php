<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\Member;
use App\Models\Setting;
use App\Models\TemporaryMember;
use App\Models\User;

class AnnouncementSmsService
{
    public function __construct(protected SmsService $smsService)
    {
    }

    /**
     * @return array{sent: int, failed: int, skipped: bool, error: ?string}
     */
    public function send(Announcement $announcement): array
    {
        if (! $this->smsService->isEnabled()) {
            return [
                'sent' => 0,
                'failed' => 0,
                'skipped' => true,
                'error' => __('SMS is not configured. Add your API token in System Settings → SMS.'),
            ];
        }

        $phones = $this->recipientPhones($announcement->audience);

        if ($phones === []) {
            return [
                'sent' => 0,
                'failed' => 0,
                'skipped' => false,
                'error' => __('No members with valid phone numbers were found for this audience.'),
            ];
        }

        $message = $this->smsText($announcement);
        $sent = 0;
        $failed = 0;
        $lastError = null;

        foreach (array_chunk($phones, 50) as $chunk) {
            $result = $this->smsService->sendMultiple($chunk, $message);

            if ($result['success'] ?? false) {
                $sent += count($chunk);
                continue;
            }

            $lastError = $result['message'] ?? $lastError;

            foreach ($chunk as $phone) {
                $single = $this->smsService->sendSingle($phone, $message);
                if ($single['success'] ?? false) {
                    $sent++;
                } else {
                    $lastError = $single['message'] ?? $lastError;
                    $failed++;
                }
            }
        }

        if ($sent > 0) {
            $announcement->update([
                'sms_sent_at' => now(),
                'sms_sent_count' => $sent,
            ]);
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => false,
            'error' => $sent === 0 ? ($lastError ?: __('SMS could not be sent. Check your token, sender ID, and phone numbers.')) : null,
        ];
    }

    /** @return array<int, string> */
    protected function recipientPhones(string $audience): array
    {
        $query = Member::query()
            ->active()
            ->adultMembers()
            ->whereNotNull('phone_number')
            ->where('phone_number', '!=', '');

        if ($audience === 'staff') {
            $staffMemberIds = User::query()
                ->staffOrLeaders()
                ->whereNotNull('member_id')
                ->pluck('member_id');

            $query->where(function ($q) use ($staffMemberIds) {
                $q->whereIn('id', $staffMemberIds)
                    ->orWhereHas('user', fn ($user) => $user->staffOrLeaders());
            });
        }

        $phones = [];
        foreach ($query->get(['id', 'phone_number']) as $member) {
            $phone = $member->phone_number;
            if (filled($phone)) {
                $phones[$phone] = $phone;
            }
        }

        if (in_array($audience, ['all', 'members'], true)) {
            foreach (TemporaryMember::query()->whereNotNull('phone_number')->where('phone_number', '!=', '')->pluck('phone_number') as $phone) {
                $phones[$phone] = $phone;
            }
        }

        return array_values($phones);
    }

    protected function smsText(Announcement $announcement): string
    {
        $church = Setting::get('church_name', 'TAG Upendo');
        $body = trim(preg_replace('/\s+/', ' ', strip_tags($announcement->body)) ?? '');
        $text = trim($announcement->title)."\n".$body;

        if (mb_strlen($text) > 300) {
            $text = mb_substr($text, 0, 297).'...';
        }

        return $text."\n- ".$church;
    }
}
