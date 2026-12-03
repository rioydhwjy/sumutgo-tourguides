<?php

namespace App\Libraries;

use Config\Services;
use Throwable;

/**
 * Server-side HTTP client for External Kuliner Khas Medan REST API.
 * Keeps X-API-KEY strictly on the CI4 server and handles Ngrok headers + SSL CA bundle.
 */
class KulinerApiClient
{
    private string $baseUrl;
    private string $apiKey;
    private int $timeoutSeconds;

    public function __construct()
    {
        $rawBase = (string) (env('KULINER_API_BASE_URL') ?: 'https://irk-charting-shrank.ngrok-free.dev');
        $this->baseUrl = rtrim(trim($rawBase), '/');
        $this->apiKey = trim((string) (env('KULINER_API_KEY') ?: ''));
        $rawTimeout = (int) (env('KULINER_API_TIMEOUT') ?: 12);
        $this->timeoutSeconds = max(3, min(30, $rawTimeout));
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function get(string $path, array $query = []): array
    {
        $normalizedPath = '/api/v1/' . ltrim($path, '/');
        $cleanQuery = [];
        foreach ($query as $k => $v) {
            if ($v !== null && $v !== '') {
                $cleanQuery[$k] = $v;
            }
        }

        if ($this->apiKey === '' || $this->isPlaceholder($this->apiKey)) {
            return [
                'ok'         => false,
                'statusCode' => 503,
                'message'    => 'Integrasi Kuliner API belum aktif: KULINER_API_KEY belum dikonfigurasi pada file .env.',
                'data'       => null,
                'errors'     => ['code' => 'KULINER_KEY_NOT_CONFIGURED'],
            ];
        }

        $options = [
            'timeout'         => $this->timeoutSeconds,
            'connect_timeout' => min(5, $this->timeoutSeconds),
            'http_errors'     => false,
            'verify'          => $this->resolveVerifyOption(),
            'headers'         => [
                'X-API-KEY'                  => $this->apiKey,
                'ngrok-skip-browser-warning' => '1',
                'Accept'                     => 'application/json',
            ],
        ];
        if (! empty($cleanQuery)) {
            $options['query'] = $cleanQuery;
        }

        try {
            $client = Services::curlrequest(['baseURI' => $this->baseUrl], null, null, false);
            $response = $client->request('GET', $this->baseUrl . $normalizedPath, $options);
            $httpCode = (int) $response->getStatusCode();
            $rawBody = (string) $response->getBody();
        } catch (Throwable $e) {
            log_message('error', '[KulinerApiClient] Upstream request failed ({path}): {msg}', [
                'path' => $normalizedPath,
                'msg'  => $e->getMessage(),
            ]);

            return [
                'ok'         => false,
                'statusCode' => 502,
                'message'    => 'Gagal terhubung ke layanan Kuliner Khas Medan API.',
                'data'       => null,
                'errors'     => ['code' => 'KULINER_UPSTREAM_UNREACHABLE'],
            ];
        }

        $decoded = json_decode($rawBody, true);
        if (! is_array($decoded)) {
            return [
                'ok'         => false,
                'statusCode' => 502,
                'message'    => 'Respons dari layanan Kuliner API tidak berbentuk JSON yang valid.',
                'data'       => null,
                'errors'     => ['code' => 'KULINER_INVALID_JSON'],
            ];
        }

        if ($httpCode >= 200 && $httpCode < 300 && ($decoded['status'] ?? '') !== 'error') {
            $dataPayload = array_key_exists('data', $decoded) ? $decoded['data'] : $decoded;
            $metaPayload = isset($decoded['meta']) && is_array($decoded['meta']) ? $decoded['meta'] : [];
            $metaPayload['base_url'] = $this->baseUrl;

            return [
                'ok'         => true,
                'statusCode' => $httpCode,
                'message'    => (string) ($decoded['message'] ?? 'Data kuliner berhasil dimuat.'),
                'data'       => $dataPayload,
                'meta'       => $metaPayload,
            ];
        }

        $mappedStatus = ($httpCode === 401 || $httpCode === 403) ? 502 : (($httpCode >= 400 && $httpCode < 500) ? $httpCode : 502);
        return [
            'ok'         => false,
            'statusCode' => $mappedStatus,
            'message'    => (string) ($decoded['message'] ?? 'Layanan Kuliner API mengembalikan kesalahan.'),
            'data'       => null,
            'errors'     => ['code' => 'KULINER_UPSTREAM_ERROR', 'upstream_status' => $httpCode],
        ];
    }

    private function isPlaceholder(string $value): bool
    {
        $upper = strtoupper(trim($value));
        return $upper === '' || str_starts_with($upper, 'YOUR_') || str_contains($upper, 'MASUKKAN_') || str_contains($upper, 'PLACEHOLDER');
    }

    private function resolveVerifyOption(): bool|string
    {
        $envBundle = trim((string) (env('TRANSPORT_API_CA_BUNDLE') ?: ''));
        if ($envBundle !== '' && is_file($envBundle)) {
            return $envBundle;
        }
        $candidates = [
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt',
            'C:\\laragon\\etc\\ssl\\cacert.pem',
            'C:\\Program Files\\Git\\mingw64\\etc\\ssl\\certs\\ca-bundle.crt',
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return true;
    }
}
