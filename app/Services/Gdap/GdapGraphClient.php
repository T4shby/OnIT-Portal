<?php

namespace App\Services\Gdap;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Partner-tenant Graph calls for GDAP. Tokens are taken in the On IT partner
 * tenant, never in a customer tenant.
 *
 * Authentication prefers X.509 certificate credentials (RS256 client_assertion)
 * and temporarily supports client_secret while the Azure app registration is
 * migrated.
 */
class GdapGraphClient
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0/tenantRelationships/delegatedAdminRelationships';

    private const GROUPS_GRAPH = 'https://graph.microsoft.com/v1.0/groups';

    public function isConfigured(): bool
    {
        return $this->partnerTenantId() !== null
            && filled(config('services.gdap.client_id'))
            && $this->authMode() !== 'none';
    }

    public function authMode(): string
    {
        $certPath = trim((string) config('services.gdap.cert_path', ''));
        $keyPath = trim((string) config('services.gdap.private_key_path', ''));

        if ($certPath !== '' && $keyPath !== '') {
            return 'certificate';
        }

        if (filled(config('services.gdap.client_secret'))) {
            return 'client_secret';
        }

        return 'none';
    }

    public function approvalUrl(string $relationshipId): string
    {
        return 'https://admin.microsoft.com/AdminPortal/Home#/partners/invitation/granularAdminRelationships/'
            .$relationshipId;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listRelationships(): array
    {
        $url = self::GRAPH.'?$top=100';
        $rows = [];
        $pages = 0;

        while ($url !== null && $pages < 20) {
            $pages++;
            $response = $this->send('GET', $url);
            foreach ($response->json('value') ?? [] as $row) {
                if (is_array($row)) {
                    $rows[] = $this->normalizeRelationship($row);
                }
            }
            $next = $response->json('@odata.nextLink');
            $url = is_string($next) && $next !== '' ? $next : null;
        }

        if ($url !== null) {
            throw new GdapGraphException('GDAP relationship list was longer than 20 pages. Refusing to continue so a truncated list cannot create duplicate requests.');
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public function getRelationship(string $relationshipId): array
    {
        $response = $this->send('GET', self::GRAPH.'/'.rawurlencode($relationshipId));
        $body = $response->json();

        return $this->normalizeRelationship(is_array($body) ? $body : []);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAccessAssignments(string $relationshipId): array
    {
        $url = self::GRAPH.'/'.rawurlencode($relationshipId).'/accessAssignments?$top=100';
        $response = $this->send('GET', $url);
        $rows = [];
        foreach ($response->json('value') ?? [] as $row) {
            if (is_array($row)) {
                $rows[] = $this->normalizeAssignment($row);
            }
        }

        return $rows;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listOperations(string $relationshipId): array
    {
        $url = self::GRAPH.'/'.rawurlencode($relationshipId).'/operations?$top=50';
        $response = $this->send('GET', $url);
        $rows = [];
        foreach ($response->json('value') ?? [] as $row) {
            if (is_array($row)) {
                $rows[] = [
                    'id' => (string) ($row['id'] ?? ''),
                    'operation_type' => (string) ($row['operationType'] ?? ''),
                    'status' => (string) ($row['status'] ?? ''),
                    'created_at' => isset($row['createdDateTime']) ? (string) $row['createdDateTime'] : null,
                    'last_action_at' => isset($row['lastActionDateTime']) ? (string) $row['lastActionDateTime'] : null,
                ];
            }
        }

        return $rows;
    }

    /**
     * Best-effort lookup of partner security group display name (cached 6h).
     * Falls back to configured standard group name or raw group ID if the app
     * does not hold Group.Read.All in the partner tenant.
     */
    public function resolveGroupDisplayName(string $groupId): string
    {
        $groupId = strtolower(trim($groupId));
        if ($groupId === '') {
            return '';
        }

        foreach (GdapRoleSet::standardGroups() as $group) {
            if ($group['object_id'] === $groupId) {
                return $group['name'];
            }
        }

        $tenantId = $this->partnerTenantId();
        if ($tenantId === null) {
            return $groupId;
        }

        return Cache::remember("gdap_group_name.{$tenantId}.{$groupId}", now()->addHours(6), function () use ($groupId): string {
            try {
                $response = $this->request(
                    'GET',
                    self::GROUPS_GRAPH.'/'.rawurlencode($groupId).'?$select=id,displayName',
                    [],
                    [],
                    refreshToken: false,
                );
                if ($response->successful() && filled($response->json('displayName'))) {
                    return (string) $response->json('displayName');
                }
            } catch (\Throwable) {
                // Group.Read.All is optional; keep the GUID if unavailable.
            }

            return $groupId;
        });
    }

    /**
     * @param  list<string>  $roleIds
     * @return array<string, mixed>
     */
    public function createRelationship(
        string $displayName,
        string $customerTenantId,
        string $customerName,
        array $roleIds,
        ?string $autoExtendDuration = null,
    ): array {
        GdapRoleSet::assertNoGlobalAdministrator($roleIds);

        $duration = (string) config('gdap.duration', config('services.gdap.duration', 'P730D'));
        $autoExtend = $autoExtendDuration ?? GdapRoleSet::autoExtendDuration();

        $response = $this->send('POST', self::GRAPH, [
            'displayName' => mb_substr($displayName, 0, 50),
            'duration' => $duration,
            'customer' => [
                'tenantId' => $customerTenantId,
                'displayName' => mb_substr($customerName, 0, 80),
            ],
            'accessDetails' => [
                'unifiedRoles' => array_map(
                    fn (string $id): array => ['roleDefinitionId' => strtolower($id)],
                    $roleIds,
                ),
            ],
            'autoExtendDuration' => $autoExtend,
        ]);

        $body = $response->json();

        return $this->normalizeRelationship(is_array($body) ? $body : []);
    }

    /**
     * @return array<string, mixed>
     */
    public function lockForApproval(string $relationshipId): array
    {
        $response = $this->send('POST', self::GRAPH.'/'.rawurlencode($relationshipId).'/requests', [
            'action' => 'lockForApproval',
        ]);

        $body = $response->json();

        return is_array($body) ? $body : [];
    }

    public function enableAutoExtend(string $relationshipId, ?string $etag): void
    {
        $headers = [];
        if (filled($etag)) {
            $headers['If-Match'] = $etag;
        }

        $this->send(
            'PATCH',
            self::GRAPH.'/'.rawurlencode($relationshipId),
            ['autoExtendDuration' => GdapRoleSet::autoExtendDuration()],
            $headers,
        );
    }

    /**
     * @param  list<string>  $roleIds
     * @return array<string, mixed>
     */
    public function createAccessAssignment(string $relationshipId, string $groupId, array $roleIds): array
    {
        GdapRoleSet::assertNoGlobalAdministrator($roleIds);

        $response = $this->send('POST', self::GRAPH.'/'.rawurlencode($relationshipId).'/accessAssignments', [
            'accessContainer' => [
                'accessContainerId' => $groupId,
                'accessContainerType' => 'securityGroup',
            ],
            'accessDetails' => [
                'unifiedRoles' => array_map(
                    fn (string $id): array => ['roleDefinitionId' => strtolower($id)],
                    $roleIds,
                ),
            ],
        ]);

        $body = $response->json();

        return $this->normalizeAssignment(is_array($body) ? $body : []);
    }

    /**
     * @param  list<string>  $roleIds
     * @return array<string, mixed>
     */
    public function updateAccessAssignment(string $relationshipId, string $assignmentId, array $roleIds, ?string $etag): array
    {
        GdapRoleSet::assertNoGlobalAdministrator($roleIds);

        $headers = [];
        if (filled($etag)) {
            $headers['If-Match'] = $etag;
        }

        $response = $this->send(
            'PATCH',
            self::GRAPH.'/'.rawurlencode($relationshipId).'/accessAssignments/'.rawurlencode($assignmentId),
            [
                'accessDetails' => [
                    'unifiedRoles' => array_map(
                        fn (string $id): array => ['roleDefinitionId' => strtolower($id)],
                        $roleIds,
                    ),
                ],
            ],
            $headers,
        );

        $body = $response->json();

        return $this->normalizeAssignment(is_array($body) ? $body : []);
    }

    /**
     * Public directory lookup. Does not use the partner app.
     */
    public function resolveTenantIdFromDomain(string $domain): ?string
    {
        $domain = strtolower(trim($domain));
        if (! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $domain)) {
            return null;
        }

        $url = 'https://login.microsoftonline.com/'.rawurlencode($domain).'/v2.0/.well-known/openid-configuration';
        $response = Http::timeout(15)
            ->acceptJson()
            ->get($url);

        if ($response->status() === 400 || $response->status() === 404) {
            return null;
        }

        if ($response->failed()) {
            throw new GdapGraphException(
                "Microsoft OpenID configuration lookup for domain '{$domain}' failed with HTTP {$response->status()}.",
                $response->status(),
            );
        }

        $issuer = (string) $response->json('issuer');
        if (preg_match('#login\.microsoftonline\.com/([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})#i', $issuer, $m)) {
            return strtolower($m[1]);
        }

        return null;
    }

    /**
     * Build a Microsoft Entra OAuth 2.0 RS256 client_assertion JWT signed with
     * the configured X.509 certificate private key.
     */
    public function buildCertificateAssertion(string $tokenEndpoint, string $clientId, string $certPath, string $privateKeyPath, ?string $passphrase = null): string
    {
        if (! is_file($certPath) || ! is_readable($certPath)) {
            throw new GdapGraphException('GDAP certificate file is missing or unreadable.');
        }

        if (! is_file($privateKeyPath) || ! is_readable($privateKeyPath)) {
            throw new GdapGraphException('GDAP private key file is missing or unreadable.');
        }

        $certPem = (string) file_get_contents($certPath);
        $keyPem = (string) file_get_contents($privateKeyPath);

        $cert = openssl_x509_read($certPem);
        if ($cert === false) {
            throw new GdapGraphException('GDAP certificate PEM could not be parsed.');
        }

        $thumbprintHex = openssl_x509_fingerprint($cert, 'sha1', true);
        if (! is_string($thumbprintHex) || $thumbprintHex === '') {
            throw new GdapGraphException('GDAP certificate SHA-1 thumbprint could not be computed.');
        }

        $privateKey = openssl_pkey_get_private($keyPem, $passphrase ?? '');
        if ($privateKey === false) {
            throw new GdapGraphException('GDAP private key could not be loaded.');
        }

        $now = time();
        $header = [
            'alg' => 'RS256',
            'typ' => 'JWT',
            'x5t' => $this->base64UrlEncode($thumbprintHex),
        ];
        $payload = [
            'aud' => $tokenEndpoint,
            'exp' => $now + 300,
            'iss' => $clientId,
            'jti' => (string) Str::uuid(),
            'nbf' => $now - 60,
            'sub' => $clientId,
        ];

        $signingInput = $this->base64UrlEncode((string) json_encode($header, JSON_UNESCAPED_SLASHES))
            .'.'.$this->base64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_SLASHES));

        $signature = '';
        if (! openssl_sign($signingInput, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new GdapGraphException('Failed to sign GDAP client_assertion JWT.');
        }

        return $signingInput.'.'.$this->base64UrlEncode($signature);
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    private function send(string $method, string $url, array $body = [], array $headers = []): Response
    {
        $response = $this->request($method, $url, $body, $headers, refreshToken: false);

        if ($response->status() === 401) {
            $response = $this->request($method, $url, $body, $headers, refreshToken: true);
        }

        if ($response->status() === 429) {
            $wait = (int) $response->header('Retry-After');
            sleep(max(1, min(5, $wait > 0 ? $wait : 2)));
            $response = $this->request($method, $url, $body, $headers, refreshToken: false);
        }

        if ($response->failed()) {
            $message = (string) ($response->json('error.message') ?: 'Graph returned '.$response->status());
            $message = trim(preg_replace('/\s+/', ' ', $message) ?? $message);

            throw new GdapGraphException(
                mb_substr($message, 0, 400),
                $response->status(),
            );
        }

        return $response;
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, string>  $headers
     */
    private function request(string $method, string $url, array $body, array $headers, bool $refreshToken): Response
    {
        $pending = Http::withToken($this->accessToken($refreshToken))
            ->acceptJson()
            ->timeout(30);

        if ($headers !== []) {
            $pending = $pending->withHeaders($headers);
        }

        return match ($method) {
            'POST' => $pending->post($url, $body),
            'PATCH' => $pending->patch($url, $body),
            default => $pending->get($url),
        };
    }

    private function accessToken(bool $refresh): string
    {
        $tenantId = $this->partnerTenantId();
        if ($tenantId === null) {
            throw new GdapGraphException('GDAP partner tenant id is not configured.');
        }

        $clientId = trim((string) config('services.gdap.client_id', ''));
        if ($clientId === '') {
            throw new GdapGraphException('GDAP client id is not configured.');
        }

        $cacheKey = 'gdap_graph_token.'.$tenantId.'.'.$this->authMode();
        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addMinutes(50), function () use ($tenantId, $clientId) {
            $tokenEndpoint = "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token";

            $form = [
                'client_id' => $clientId,
                'scope' => 'https://graph.microsoft.com/.default',
                'grant_type' => 'client_credentials',
            ];

            if ($this->authMode() === 'certificate') {
                $form['client_assertion_type'] = 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer';
                $form['client_assertion'] = $this->buildCertificateAssertion(
                    $tokenEndpoint,
                    $clientId,
                    (string) config('services.gdap.cert_path'),
                    (string) config('services.gdap.private_key_path'),
                    config('services.gdap.private_key_passphrase') ? (string) config('services.gdap.private_key_passphrase') : null,
                );
            } elseif ($this->authMode() === 'client_secret') {
                $form['client_secret'] = (string) config('services.gdap.client_secret');
            } else {
                throw new GdapGraphException('GDAP credentials are not configured (set certificate paths or client secret).');
            }

            $response = Http::asForm()->timeout(30)->post($tokenEndpoint, $form);

            if ($response->failed() || ! filled($response->json('access_token'))) {
                throw new GdapGraphException(
                    'Partner-tenant Graph token was refused ('.$response->status().').',
                    $response->status(),
                );
            }

            return (string) $response->json('access_token');
        });
    }

    private function partnerTenantId(): ?string
    {
        $id = strtolower(trim((string) config('services.gdap.partner_tenant_id')));

        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) === 1
            ? $id
            : null;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeRelationship(array $row): array
    {
        $roles = [];
        foreach ($row['accessDetails']['unifiedRoles'] ?? [] as $role) {
            if (is_array($role) && filled($role['roleDefinitionId'] ?? null)) {
                $roles[] = strtolower((string) $role['roleDefinitionId']);
            }
        }

        $customer = is_array($row['customer'] ?? null) ? $row['customer'] : [];

        return [
            'id' => (string) ($row['id'] ?? ''),
            'etag' => isset($row['@odata.etag']) ? (string) $row['@odata.etag'] : null,
            'display_name' => (string) ($row['displayName'] ?? ''),
            'status' => (string) ($row['status'] ?? ''),
            'customer_tenant_id' => strtolower((string) ($customer['tenantId'] ?? '')),
            'customer_display_name' => (string) ($customer['displayName'] ?? ''),
            'duration' => isset($row['duration']) ? (string) $row['duration'] : null,
            'role_ids' => array_values(array_unique($roles)),
            'auto_extend' => (string) ($row['autoExtendDuration'] ?? ''),
            'created_at' => isset($row['createdDateTime']) ? (string) $row['createdDateTime'] : null,
            'activated_at' => isset($row['activatedDateTime']) ? (string) $row['activatedDateTime'] : null,
            'end_at' => isset($row['endDateTime']) ? (string) $row['endDateTime'] : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeAssignment(array $row): array
    {
        $roles = [];
        foreach ($row['accessDetails']['unifiedRoles'] ?? [] as $role) {
            if (is_array($role) && filled($role['roleDefinitionId'] ?? null)) {
                $roles[] = strtolower((string) $role['roleDefinitionId']);
            }
        }

        $container = is_array($row['accessContainer'] ?? null) ? $row['accessContainer'] : [];

        return [
            'id' => (string) ($row['id'] ?? ''),
            'etag' => isset($row['@odata.etag']) ? (string) $row['@odata.etag'] : null,
            'status' => (string) ($row['status'] ?? ''),
            'group_id' => strtolower((string) ($container['accessContainerId'] ?? '')),
            'group_name' => (string) ($row['group_name'] ?? ''),
            'role_ids' => array_values(array_unique($roles)),
        ];
    }
}
