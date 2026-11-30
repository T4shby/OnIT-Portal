<?php

namespace Tests\Unit;

use App\Services\Gdap\GdapGraphClient;
use App\Services\Gdap\GdapRoleSet;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GdapRoleSetAndAuthTest extends TestCase
{
    public function test_standard_role_set_has_all_eleven_verified_roles_and_no_global_admin(): void
    {
        $ids = GdapRoleSet::ids();

        $this->assertCount(11, $ids);
        $this->assertFalse(GdapRoleSet::containsGlobalAdmin($ids));

        $expected = [
            'c4e39bd9-1100-46d3-8c65-fb160da0071f',
            '158c047a-c907-4556-b7ef-446551a6b5f7',
            '29232cdf-9323-42fd-ade2-1d097af3e4de',
            '729827e3-9c14-49f7-bb1b-9608f156bbb8',
            '3a2c62db-5318-420d-8d74-23affee5d9d5',
            '4d6ac14f-3453-41d0-bef9-a3e0c569773a',
            '194ae4cb-b126-40b2-bd5b-6091b380977d',
            'f023fd81-a637-4b56-95fd-791ac0226033',
            'f28a1f50-f6e7-4571-818b-6a12f2af6b6c',
            '69091246-20e8-4a56-aa4d-066075b2a7a8',
            'fe930be7-5e62-47db-91af-98c3a49a38b1',
        ];
        foreach ($expected as $id) {
            $this->assertContains($id, $ids);
        }
    }

    public function test_global_administrator_in_config_is_rejected(): void
    {
        config([
            'gdap.roles' => [
                GdapRoleSet::GLOBAL_ADMINISTRATOR => ['name' => 'Global Administrator'],
            ],
        ]);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Global Administrator');

        GdapRoleSet::ids();
    }

    public function test_create_relationship_rejects_global_administrator_before_http_call(): void
    {
        Http::fake();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Global Administrator');

        app(GdapGraphClient::class)->createRelationship(
            'OnIT-Std-test-20261130',
            '22222222-2222-2222-2222-222222222222',
            'Test Client',
            [GdapRoleSet::GLOBAL_ADMINISTRATOR],
        );

        Http::assertNothingSent();
    }

    public function test_auto_extend_duration_accepts_p180d_and_off(): void
    {
        config(['gdap.auto_extend_duration' => 'P180D']);
        $this->assertSame('P180D', GdapRoleSet::autoExtendDuration());

        config(['gdap.auto_extend_duration' => 'off']);
        $this->assertSame('PT0S', GdapRoleSet::autoExtendDuration());

        config(['gdap.auto_extend_duration' => 'PT0S']);
        $this->assertSame('PT0S', GdapRoleSet::autoExtendDuration());
    }

    public function test_certificate_client_assertion_builds_verifiable_rs256_jwt(): void
    {
        if (! function_exists('openssl_pkey_new')) {
            $this->markTestSkipped('OpenSSL extension is not available.');
        }

        $cnfFile = null;
        $key = @openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);
        if ($key === false) {
            $cnfFile = tempnam(sys_get_temp_dir(), 'gdap_cnf_');
            file_put_contents($cnfFile, "[req]\ndistinguished_name=dn\n[dn]\n");
            $key = @openssl_pkey_new([
                'config' => $cnfFile,
                'private_key_bits' => 2048,
                'private_key_type' => OPENSSL_KEYTYPE_RSA,
            ]);
        }
        if ($key === false) {
            if ($cnfFile !== null) {
                @unlink($cnfFile);
            }
            $this->markTestSkipped('OpenSSL key generation unavailable in this test environment.');
        }

        $csrArgs = $cnfFile !== null ? ['config' => $cnfFile] : [];
        $csr = openssl_csr_new(['commonName' => 'onit-gdap-test'], $key, $csrArgs);
        $cert = openssl_csr_sign($csr, null, $key, 1, $csrArgs);
        openssl_x509_export($cert, $certPem);
        openssl_pkey_export($key, $keyPem, null, $csrArgs);
        if ($cnfFile !== null) {
            @unlink($cnfFile);
        }

        $certFile = tempnam(sys_get_temp_dir(), 'gdap_cert_');
        $keyFile = tempnam(sys_get_temp_dir(), 'gdap_key_');
        file_put_contents($certFile, $certPem);
        file_put_contents($keyFile, $keyPem);

        try {
            $client = new GdapGraphClient;
            $jwt = $client->buildCertificateAssertion(
                'https://login.microsoftonline.com/11111111-1111-1111-1111-111111111111/oauth2/v2.0/token',
                'client-app-id',
                $certFile,
                $keyFile,
            );

            $parts = explode('.', $jwt);
            $this->assertCount(3, $parts);

            $header = json_decode(base64_decode(strtr($parts[0], '-_', '+/')), true);
            $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);

            $this->assertSame('RS256', $header['alg']);
            $this->assertNotEmpty($header['x5t']);
            $this->assertSame('client-app-id', $payload['iss']);
            $this->assertSame('client-app-id', $payload['sub']);

            $pubKey = openssl_pkey_get_public($certPem);
            $sig = base64_decode(strtr($parts[2], '-_', '+/'));
            $this->assertSame(1, openssl_verify($parts[0].'.'.$parts[1], $sig, $pubKey, OPENSSL_ALGO_SHA256));
        } finally {
            @unlink($certFile);
            @unlink($keyFile);
        }
    }
}
