<?php

namespace App\Support;

class UserPermissions
{
    public const MEMBERS = 'members';

    public const SERVICES = 'services';

    public const ANNOUNCEMENTS = 'announcements';

    public const FINANCE = 'finance';

    public const REPORTS = 'reports';

    public const SMS = 'sms';

    public const ASSETS = 'assets';

    public const SERVICE_REQUESTS = 'service_requests';

    public const REGISTRATIONS = 'registrations';

    public const SETTINGS = 'settings';

    public static function keys(): array
    {
        return array_keys(self::catalog());
    }

    public static function catalog(): array
    {
        return [
            self::MEMBERS => [
                'label' => __('Manage members'),
                'hint' => __('Add, edit and follow up church members'),
            ],
            self::SERVICES => [
                'label' => __('Services & attendance'),
                'hint' => __('Manage calendar, services, guests and attendance'),
            ],
            self::ANNOUNCEMENTS => [
                'label' => __('Announcements & departments'),
                'hint' => __('Publish announcements and manage departments'),
            ],
            self::FINANCE => [
                'label' => __('Finance'),
                'hint' => __('Offerings, tithes, expenses and pledges'),
            ],
            self::REPORTS => [
                'label' => __('Reports'),
                'hint' => __('Monthly and general church reports'),
            ],
            self::SMS => [
                'label' => __('Send Bulk SMS'),
                'hint' => __('Send bulk SMS to members'),
            ],
            self::ASSETS => [
                'label' => __('Church Assets'),
                'hint' => __('Record and view church assets'),
            ],
            self::SERVICE_REQUESTS => [
                'label' => __('Service requests'),
                'hint' => __('Review and manage member service requests'),
            ],
            self::REGISTRATIONS => [
                'label' => __('Member registrations'),
                'hint' => __('Approve or reject online registrations'),
            ],
            self::SETTINGS => [
                'label' => __('System Settings'),
                'hint' => __('Church info, users, roles and sessions'),
            ],
        ];
    }

    public static function defaultsForRole(string $role): array
    {
        return match ($role) {
            'admin', 'pastor' => self::keys(),
            'secretary' => array_values(array_diff(self::keys(), [
                self::SETTINGS,
                self::SERVICE_REQUESTS,
                self::REGISTRATIONS,
            ])),
            default => [],
        };
    }
}
