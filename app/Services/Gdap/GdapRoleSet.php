<?php

namespace App\Services\Gdap;

/**
 * Standard GDAP role set ("OnIT - Standard GDAP") and safety validation.
 *
 * Global Administrator (62e90394-69f5-4237-9190-012177145e10) is strictly
 * forbidden in the standard set and in any relationship or access assignment
 * created by the portal.
 */
class GdapRoleSet
{
    public const GLOBAL_ADMINISTRATOR = '62e90394-69f5-4237-9190-012177145e10';

    /**
     * Fallback copy of the 11 verified Microsoft Entra built-in roles in
     * "OnIT - Standard GDAP" (also stored in config/gdap.php).
     *
     * @var array<string, string>
     */
    public const ROLES = [
        'c4e39bd9-1100-46d3-8c65-fb160da0071f' => 'Authentication Administrator',
        '158c047a-c907-4556-b7ef-446551a6b5f7' => 'Cloud Application Administrator',
        '29232cdf-9323-42fd-ade2-1d097af3e4de' => 'Exchange Administrator',
        '729827e3-9c14-49f7-bb1b-9608f156bbb8' => 'Helpdesk Administrator',
        '3a2c62db-5318-420d-8d74-23affee5d9d5' => 'Intune Administrator',
        '4d6ac14f-3453-41d0-bef9-a3e0c569773a' => 'License Administrator',
        '194ae4cb-b126-40b2-bd5b-6091b380977d' => 'Security Administrator',
        'f023fd81-a637-4b56-95fd-791ac0226033' => 'Service Support Administrator',
        'f28a1f50-f6e7-4571-818b-6a12f2af6b6c' => 'SharePoint Administrator',
        '69091246-20e8-4a56-aa4d-066075b2a7a8' => 'Teams Administrator',
        'fe930be7-5e62-47db-91af-98c3a49a38b1' => 'User Administrator',
    ];

    /**
     * Extra Entra built-in role display names so legacy/existing relationships
     * show readable names instead of raw GUIDs.
     *
     * @var array<string, string>
     */
    public const EXTRA_ROLE_NAMES = [
        self::GLOBAL_ADMINISTRATOR => 'Global Administrator',
        'e8611ab8-c189-46e8-94e1-60213ab1f814' => 'Privileged Role Administrator',
        '9b895d92-2cd3-44c7-9d02-a6ac2d5ea5c3' => 'Application Administrator',
        'fdd7a751-b60b-444a-984c-02652fe8fa1c' => 'Groups Administrator',
        'f2ef992c-3afb-46b9-b7cf-a126ee74c451' => 'Global Reader',
        'b0f54661-2d74-4c50-afa3-1ec803f12efe' => 'Billing Administrator',
        '7be44c8a-adaf-4e2a-84d6-ab2649eac61a' => 'Privileged Authentication Administrator',
        '5d6b6bb7-de71-4623-b4af-96380a352509' => 'Security Reader',
        '5f2222b1-57c3-48ba-8ad5-d4759f1fde6f' => 'Security Operator',
        '7698a772-787b-4ac8-901f-60d6b08affd2' => 'Cloud Device Administrator',
        'b1be1c3e-b65d-4f19-8427-f6fa0d97feb9' => 'Conditional Access Administrator',
        '44367163-eba1-44c3-98af-f5787879f96a' => 'Dynamics 365 Administrator',
        'a9ea8996-122f-4c74-9520-8edcd192826c' => 'Fabric Administrator',
        '8ac3fc64-6eca-42ea-9e69-59f4c7b60eb2' => 'Hybrid Identity Administrator',
    ];

    /**
     * Configured standard role map (lowercase role definition id => display name).
     * Throws if Global Administrator is present in config.
     *
     * @return array<string, string>
     */
    public static function roles(): array
    {
        $configured = function_exists('config') ? config('gdap.roles') : null;
        $roles = [];

        if (is_array($configured) && $configured !== []) {
            foreach ($configured as $id => $entry) {
                $normId = strtolower(trim((string) $id));
                $name = is_array($entry) ? (string) ($entry['name'] ?? $normId) : (string) $entry;
                $roles[$normId] = $name;
            }
        } else {
            $roles = self::ROLES;
        }

        self::assertNoGlobalAdministrator(array_keys($roles));

        return $roles;
    }

    /**
     * @return list<string>
     */
    public static function ids(): array
    {
        return array_keys(self::roles());
    }

    /**
     * Reject any role list containing Global Administrator.
     *
     * @param  list<string>  $roleIds
     */
    public static function assertNoGlobalAdministrator(array $roleIds): void
    {
        if (self::containsGlobalAdmin($roleIds)) {
            throw new \InvalidArgumentException(
                'Global Administrator ('.self::GLOBAL_ADMINISTRATOR.') is forbidden in GDAP standard roles and portal-created relationships.'
            );
        }
    }

    /**
     * @param  list<string>  $roleIds
     */
    public static function containsGlobalAdmin(array $roleIds): bool
    {
        foreach ($roleIds as $id) {
            if (strtolower(trim((string) $id)) === self::GLOBAL_ADMINISTRATOR) {
                return true;
            }
        }

        return false;
    }

    public static function name(string $roleId): string
    {
        $id = strtolower(trim($roleId));
        $standard = self::roles();

        if (isset($standard[$id])) {
            return $standard[$id];
        }

        return self::EXTRA_ROLE_NAMES[$id] ?? $roleId;
    }

    /**
     * @param  list<string>  $have
     * @return list<string> lowercase role IDs from the standard set that are missing
     */
    public static function missingIds(array $have): array
    {
        $have = array_map(static fn (string $id): string => strtolower(trim($id)), $have);
        $missing = [];
        foreach (self::ids() as $id) {
            if (! in_array($id, $have, true)) {
                $missing[] = $id;
            }
        }

        return $missing;
    }

    /**
     * @param  list<string>  $have
     * @return list<string> display names of standard roles that are absent
     */
    public static function missingNames(array $have): array
    {
        $have = array_map(static fn (string $id): string => strtolower(trim($id)), $have);
        $missing = [];
        foreach (self::roles() as $id => $name) {
            if (! in_array($id, $have, true)) {
                $missing[] = $name;
            }
        }

        return $missing;
    }

    /**
     * Standard roles that actually exist in the given relationship role list.
     *
     * @param  list<string>  $relationshipRoleIds
     * @return list<string>
     */
    public static function intersectStandard(array $relationshipRoleIds): array
    {
        $have = array_map(static fn (string $id): string => strtolower(trim($id)), $relationshipRoleIds);

        return array_values(array_filter(
            self::ids(),
            static fn (string $id): bool => in_array($id, $have, true),
        ));
    }

    /**
     * @param  list<string>  $have
     * @param  list<string>  $need
     */
    public static function covers(array $have, array $need): bool
    {
        $have = array_map(static fn (string $id): string => strtolower(trim($id)), $have);
        foreach ($need as $id) {
            if (! in_array(strtolower(trim($id)), $have, true)) {
                return false;
            }
        }

        return $need !== [];
    }

    /**
     * Configured partner security groups for the standard template.
     *
     * @return list<array{name: string, object_id: string}>
     */
    public static function standardGroups(): array
    {
        $groups = function_exists('config') ? config('gdap.security_groups', []) : [];
        $out = [];

        if (is_array($groups)) {
            foreach ($groups as $group) {
                if (! is_array($group)) {
                    continue;
                }
                $id = strtolower(trim((string) ($group['object_id'] ?? ''), " \t\n\r\0\x0B{}"));
                if ($id === '') {
                    continue;
                }
                $out[] = [
                    'name' => trim((string) ($group['name'] ?? 'GDAPEngineers')) ?: 'GDAPEngineers',
                    'object_id' => $id,
                ];
            }
        }

        return $out;
    }

    public static function primaryGroupId(): string
    {
        $fromService = function_exists('config')
            ? strtolower(trim((string) config('services.gdap.technician_group_id', ''), " \t\n\r\0\x0B{}"))
            : '';

        if ($fromService !== '') {
            return $fromService;
        }

        $groups = self::standardGroups();

        return $groups[0]['object_id'] ?? '';
    }

    public static function autoExtendDuration(): string
    {
        $raw = function_exists('config')
            ? trim((string) config('gdap.auto_extend_duration', config('services.gdap.auto_extend_duration', 'P180D')))
            : 'P180D';

        $upper = strtoupper($raw);
        if ($upper === '' || $upper === 'OFF' || $upper === 'FALSE' || $upper === 'P0D' || $upper === 'PT0S') {
            return 'PT0S';
        }

        if ($upper !== 'P180D') {
            throw new \InvalidArgumentException(
                "GDAP auto_extend_duration must be 'P180D' or 'PT0S'/'off' (got '{$raw}')."
            );
        }

        return 'P180D';
    }
}
