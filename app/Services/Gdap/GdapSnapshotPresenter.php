<?php

namespace App\Services\Gdap;

use App\Models\Client;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Staff-only view of clients.gdap_snapshot. Does not call Graph.
 */
class GdapSnapshotPresenter
{
    /**
     * @var array<string, string>
     */
    public const STATUS_LABELS = [
        'ready' => 'Healthy',
        'expiring_amber' => 'Expiring (<60d)',
        'expiring_red' => 'Expiring (<14d)',
        'expiring' => 'Expiring',
        'expired' => 'Expired',
        'approval_pending' => 'Pending approval',
        'unassigned' => 'No security group',
        'incomplete' => 'Missing roles',
        'missing' => 'No relationship',
        'needs_tenant' => 'Tenant unknown',
        'unchecked' => 'Not checked',
        'error' => 'Check failed',
    ];

    /**
     * @return array<string, mixed>
     */
    public function forClient(Client $client): array
    {
        $enabled = (bool) config('services.gdap.enabled');
        if (! $enabled) {
            return [
                'enabled' => false,
                'configured' => false,
                'status' => 'off',
                'status_label' => 'Off',
                'flags' => [],
                'blocks_connect' => false,
                'summary' => '',
                'approval_url' => null,
                'checked_at' => null,
                'end_label' => null,
                'days_until_expiry' => null,
                'expiry_severity' => null,
                'is_standard_role_set' => false,
                'customer_tenant_id' => null,
                'missing_roles' => [],
            ];
        }

        $configured = app(GdapGraphClient::class)->isConfigured();
        $snap = is_array($client->gdap_snapshot) ? $client->gdap_snapshot : null;

        if ($snap === null) {
            return [
                'enabled' => true,
                'configured' => $configured,
                'status' => $configured ? 'unchecked' : 'error',
                'status_label' => $configured ? 'Not checked' : 'Not configured',
                'flags' => [$configured ? 'unchecked' : 'error'],
                'blocks_connect' => false,
                'summary' => $configured
                    ? 'GDAP has not been checked yet. Use Refresh GDAP to pull relationships.'
                    : 'GDAP is on but the partner app is not configured. Set GDAP_PARTNER_TENANT_ID, GDAP_CLIENT_ID, and certificate paths (or client secret).',
                'approval_url' => null,
                'checked_at' => null,
                'end_label' => null,
                'days_until_expiry' => null,
                'expiry_severity' => null,
                'is_standard_role_set' => false,
                'customer_tenant_id' => filled($client->entra_tenant_id) ? (string) $client->entra_tenant_id : null,
                'missing_roles' => [],
            ];
        }

        $status = (string) ($snap['status'] ?? 'unchecked');

        return [
            'enabled' => true,
            'configured' => $configured,
            'status' => $status,
            'status_label' => self::STATUS_LABELS[$status] ?? $status,
            'flags' => array_values($snap['flags'] ?? []),
            'blocks_connect' => false,
            'summary' => (string) ($snap['summary'] ?? ''),
            'approval_url' => $this->approvalUrl($snap['approval_url'] ?? null),
            'checked_at' => $snap['checked_at'] ?? null,
            'end_label' => $this->endLabel($snap['end_at'] ?? null),
            'days_until_expiry' => $snap['days_until_expiry'] ?? null,
            'expiry_severity' => $snap['expiry_severity'] ?? null,
            'is_standard_role_set' => (bool) ($snap['is_standard_role_set'] ?? false),
            'customer_tenant_id' => $snap['customer_tenant_id'] ?? null,
            'missing_roles' => $snap['missing_roles'] ?? [],
        ];
    }

    /**
     * Clients-list mark. Reads the stored snapshot only.
     *
     * done = relationship is active and healthy/expiring. missing = not usable.
     * unknown = check cannot say either way.
     *
     * @return array{mark: string, title: string}
     */
    public function listMark(Client $client): array
    {
        $view = $this->forClient($client);
        $status = (string) $view['status'];

        $mark = match ($status) {
            'ready', 'expiring', 'expiring_amber', 'expiring_red' => 'done',
            'expired', 'missing', 'approval_pending', 'unassigned', 'incomplete' => 'missing',
            default => 'unknown',
        };

        $title = (string) $view['status_label'];
        if (filled($view['summary'] ?? null)) {
            $title .= ' - '.$view['summary'];
        }

        return [
            'mark' => $mark,
            'title' => $title,
        ];
    }

    /**
     * @param  Collection<int, Client>  $clients
     * @return array<string, mixed>
     */
    public function portfolio(Collection $clients): array
    {
        $enabled = (bool) config('services.gdap.enabled');
        $empty = [
            'enabled' => $enabled,
            'configured' => false,
            'headline' => null,
            'counts' => [],
            'problems' => [],
            'problem_count' => 0,
            'ready_count' => 0,
        ];

        if (! $enabled) {
            return $empty;
        }

        $configured = app(GdapGraphClient::class)->isConfigured();
        if (! $configured) {
            return [
                'enabled' => true,
                'configured' => false,
                'headline' => 'GDAP is on but the partner app is not configured. Set GDAP_PARTNER_TENANT_ID, GDAP_CLIENT_ID, and certificate paths (or client secret).',
                'counts' => [],
                'problems' => [],
                'problem_count' => 0,
                'ready_count' => 0,
            ];
        }

        $counts = array_fill_keys(array_keys(self::STATUS_LABELS), 0);
        $problems = [];

        foreach ($clients as $client) {
            $view = $this->forClient($client);
            $status = (string) $view['status'];
            if (! array_key_exists($status, $counts)) {
                $counts[$status] = 0;
            }
            $counts[$status]++;

            if ($status === 'ready') {
                continue;
            }

            $problems[] = [
                'client_id' => $client->id,
                'client_name' => $client->name,
                'status' => $status,
                'status_label' => $view['status_label'],
                'summary' => $view['summary'],
            ];
        }

        $rank = [
            'error' => 0,
            'expired' => 1,
            'missing' => 2,
            'unassigned' => 3,
            'incomplete' => 4,
            'expiring_red' => 5,
            'approval_pending' => 6,
            'expiring_amber' => 7,
            'expiring' => 7,
            'needs_tenant' => 8,
            'unchecked' => 9,
        ];
        usort($problems, function (array $a, array $b) use ($rank): int {
            $ra = $rank[$a['status']] ?? 10;
            $rb = $rank[$b['status']] ?? 10;

            return $ra <=> $rb ?: strcasecmp($a['client_name'], $b['client_name']);
        });

        $problemCount = count($problems);
        $parts = [];
        foreach ([
            'expired' => 'expired',
            'expiring_red' => 'expiring (<14d)',
            'expiring_amber' => 'expiring (<60d)',
            'approval_pending' => 'pending approval',
            'unassigned' => 'with no security group',
            'incomplete' => 'missing roles',
            'missing' => 'with no relationship',
            'unchecked' => 'not checked',
            'needs_tenant' => 'with no tenant id',
            'error' => 'check failed',
        ] as $status => $label) {
            $n = (int) ($counts[$status] ?? 0);
            if ($n > 0) {
                $parts[] = $n.' '.$label;
            }
        }

        return [
            'enabled' => true,
            'configured' => true,
            'headline' => $parts === [] ? null : 'GDAP: '.implode(', ', $parts).'.',
            'counts' => $counts,
            'problems' => array_slice($problems, 0, 12),
            'problem_count' => $problemCount,
            'ready_count' => (int) ($counts['ready'] ?? 0),
        ];
    }

    private function approvalUrl(mixed $url): ?string
    {
        if (! is_string($url) || ! str_starts_with($url, 'https://admin.microsoft.com/')) {
            return null;
        }

        return $url;
    }

    private function endLabel(mixed $endAt): ?string
    {
        if (! is_string($endAt) || $endAt === '') {
            return null;
        }

        try {
            return Carbon::parse($endAt)->timezone('Europe/London')->format('j M Y');
        } catch (\Throwable) {
            return null;
        }
    }
}
