<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Standard GDAP template ("OnIT - Standard GDAP")
    |--------------------------------------------------------------------------
    | Mirrors the On IT Lighthouse GDAP template. Microsoft Graph does not
    | expose Lighthouse GDAP templates via API, so the portal holds the
    | authoritative definition here.
    |
    | Global Administrator (62e90394-69f5-4237-9190-012177145e10) MUST NEVER
    | be added here. GdapRoleSet validates and rejects it at runtime.
    */
    'template_name' => 'OnIT - Standard GDAP',
    'description' => 'Standard delegated Microsoft 365 administration for On IT engineers across managed customer tenants.',
    'duration' => env('GDAP_DURATION', 'P730D'),

    // 'P180D' to auto-extend, or 'PT0S' / 'off' to disable auto-extension.
    'auto_extend_duration' => env('GDAP_AUTO_EXTEND_DURATION', 'P180D'),

    'support_role_name' => 'Administrator',

    'security_groups' => [
        [
            'name' => env('GDAP_STANDARD_GROUP_NAME', 'GDAPEngineers'),
            'object_id' => env('GDAP_TECHNICIAN_GROUP_ID', '8c823fa5-37c0-41a6-b488-b83f6b3c568f'),
        ],
    ],

    // Status thresholds (days)
    'expiring_amber_days' => 60,
    'expiring_red_days' => 14,
    'pending_expiry_days' => 90,
    'pending_warning_days' => 75,

    // Verified against Microsoft Entra built-in roles reference (2026-11-30).
    'roles' => [
        'c4e39bd9-1100-46d3-8c65-fb160da0071f' => [
            'name' => 'Authentication Administrator',
            'summary' => 'View, set, and reset MFA and sign-in methods for non-admin users.',
        ],
        '158c047a-c907-4556-b7ef-446551a6b5f7' => [
            'name' => 'Cloud Application Administrator',
            'summary' => 'Manage app registrations and enterprise apps (excluding App Proxy).',
        ],
        '29232cdf-9323-42fd-ade2-1d097af3e4de' => [
            'name' => 'Exchange Administrator',
            'summary' => 'Manage Exchange Online mailboxes, mail flow, and domains.',
        ],
        '729827e3-9c14-49f7-bb1b-9608f156bbb8' => [
            'name' => 'Helpdesk Administrator',
            'summary' => 'Reset passwords for non-admins and Helpdesk Administrators.',
        ],
        '3a2c62db-5318-420d-8d74-23affee5d9d5' => [
            'name' => 'Intune Administrator',
            'summary' => 'Manage Microsoft Intune devices, policies, and apps.',
        ],
        '4d6ac14f-3453-41d0-bef9-a3e0c569773a' => [
            'name' => 'License Administrator',
            'summary' => 'Assign and manage Microsoft 365 product licences on users and groups.',
        ],
        '194ae4cb-b126-40b2-bd5b-6091b380977d' => [
            'name' => 'Security Administrator',
            'summary' => 'Read security reports and manage Microsoft 365 / Entra security settings.',
        ],
        'f023fd81-a637-4b56-95fd-791ac0226033' => [
            'name' => 'Service Support Administrator',
            'summary' => 'Read service health and raise Microsoft support tickets.',
        ],
        'f28a1f50-f6e7-4571-818b-6a12f2af6b6c' => [
            'name' => 'SharePoint Administrator',
            'summary' => 'Manage SharePoint Online sites, storage, and sharing settings.',
        ],
        '69091246-20e8-4a56-aa4d-066075b2a7a8' => [
            'name' => 'Teams Administrator',
            'summary' => 'Manage Microsoft Teams policies, voice, and channels.',
        ],
        'fe930be7-5e62-47db-91af-98c3a49a38b1' => [
            'name' => 'User Administrator',
            'summary' => 'Create and manage users, groups, and passwords.',
        ],
    ],
];
