<?php

namespace App\Services\Usecure;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * usecure partner GraphQL. One key for every company under the On IT tenant.
 *
 * The summary document is not guessed. Set USECURE_SUMMARY_QUERY after
 * portal:probe-usecure shows the real fields. Reads only.
 */
class UsecureApiClient
{
    public function hasCredentials(): bool
    {
        return filled($this->apiUrl()) && filled($this->apiKey());
    }

    public function isConfigured(): bool
    {
        return (bool) config('services.usecure.enabled') && $this->hasCredentials();
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    public function graphql(string $query, array $variables = [], int $timeoutSeconds = 30): array
    {
        if (! $this->hasCredentials()) {
            throw new RuntimeException('usecure API is not configured.');
        }

        $query = trim($query);
        if ($query === '') {
            throw new RuntimeException('usecure GraphQL query is empty.');
        }

        $response = Http::withToken($this->apiKey())
            ->acceptJson()
            ->timeout($timeoutSeconds)
            ->post($this->apiUrl(), [
                'query' => $query,
                'variables' => $variables === [] ? new \stdClass : $variables,
            ]);

        if ($response->failed()) {
            Log::warning('usecure HTTP request failed', [
                'status' => $response->status(),
                'body' => Str::limit($response->body(), 500),
            ]);

            throw new RuntimeException('usecure API returned HTTP '.$response->status().'.');
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new RuntimeException('usecure API returned a non-JSON response.');
        }

        $errors = $payload['errors'] ?? null;
        if (is_array($errors) && $errors !== []) {
            $message = (string) ($errors[0]['message'] ?? 'usecure GraphQL error');

            throw new RuntimeException(Str::limit($message, 300));
        }

        $data = $payload['data'] ?? null;
        if (! is_array($data)) {
            throw new RuntimeException('usecure response had no GraphQL data object.');
        }

        return $data;
    }

    /**
     * Proves the key can reach the endpoint. Does not select customer fields.
     *
     * @return array<string, mixed>
     */
    public function probeRoot(): array
    {
        return $this->graphql('{ __typename }');
    }

    private function apiUrl(): string
    {
        return rtrim((string) config('services.usecure.api_url'), '/');
    }

    private function apiKey(): string
    {
        return trim((string) config('services.usecure.api_key'));
    }
}
