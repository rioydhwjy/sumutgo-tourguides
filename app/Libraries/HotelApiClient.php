<?php

namespace App\Libraries;

use Config\Services;
use Throwable;

/**
 * Server-side HTTP client for External Singgah Medan (Hotel) REST API.
 * Keeps X-API-KEY strictly on the CI4 server and handles Ngrok headers + SSL CA bundle.
 */
class HotelApiClient
{
    private string $baseUrl;
    private string $apiKey;
    private int $timeoutSeconds;

    public function __construct()
    {
        $rawBase = (string) (env('HOTEL_API_BASE_URL') ?: 'https://snooze-study-gravy.ngrok-free.dev/api');
        $this->baseUrl = rtrim(trim($rawBase), '/');
        $this->apiKey = trim((string) (env('HOTEL_API_KEY') ?: ''));
        $rawTimeout = (int) (env('HOTEL_API_TIMEOUT') ?: 12);
        $this->timeoutSeconds = max(3, min(30, $rawTimeout));
    }

    public function get(string $path, array $query = []): array
    {
        $normalizedPath = '/' . ltrim($path, '/');
        $cleanQuery = [];
        foreach ($query as $k => $v) {
            if ($v !== null && $v !== '') {
                $cleanQuery[$k] = $v;
            }
        }

        $headers = [
            'Accept'                      => 'application/json',
            'ngrok-skip-browser-warning'  => 'true',
        ];
        if ($this->apiKey !== '' && ! $this->isPlaceholder($this->apiKey)) {
            $headers['X-API-KEY'] = $this->apiKey;
        }

        $options = [
            'timeout'         => $this->timeoutSeconds,
            'connect_timeout' => min(5, $this->timeoutSeconds),
            'http_errors'     => false,
            'verify'          => $this->resolveVerifyOption(),
            'headers'         => $headers,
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
            log_message('error', '[HotelApiClient] Upstream request failed ({path}): {msg}', [
                'path' => $normalizedPath,
                'msg'  => $e->getMessage(),
            ]);

            return [
                'ok'         => false,
                'statusCode' => 502,
                'message'    => 'Gagal terhubung ke layanan Singgah Medan Hotel API.',
                'data'       => null,
                'errors'     => ['code' => 'HOTEL_UPSTREAM_UNREACHABLE'],
            ];
        }

        $decoded = json_decode($rawBody, true);
        if (! is_array($decoded)) {
            return [
                'ok'         => false,
                'statusCode' => 502,
                'message'    => 'Respons dari layanan Singgah Medan Hotel API tidak berbentuk JSON yang valid.',
                'data'       => null,
                'errors'     => ['code' => 'HOTEL_INVALID_JSON'],
            ];
        }

        if ($httpCode >= 200 && $httpCode < 300 && ($decoded['status'] ?? '') !== 'error') {
            $dataPayload = array_key_exists('data', $decoded) ? $decoded['data'] : $decoded;
            $metaPayload = isset($decoded['meta']) && is_array($decoded['meta']) ? $decoded['meta'] : null;
            if ($metaPayload === null && isset($decoded['total'])) {
                $metaPayload = ['total' => (int) $decoded['total']];
            }

            return [
                'ok'         => true,
                'statusCode' => $httpCode,
                'message'    => (string) ($decoded['message'] ?? 'Data hotel berhasil dimuat.'),
                'data'       => $dataPayload,
                'meta'       => $metaPayload,
            ];
        }

        $upstreamMsg = (string) ($decoded['message'] ?? 'Layanan Singgah Medan Hotel API mengembalikan kesalahan.');
        $mappedStatus = ($httpCode === 401 || $httpCode === 403 || str_contains(strtolower($upstreamMsg), 'autentikasi'))
            ? 502
            : (($httpCode >= 400 && $httpCode < 500) ? $httpCode : 502);

        return [
            'ok'         => false,
            'statusCode' => $mappedStatus,
            'message'    => $mappedStatus === 502 && str_contains(strtolower($upstreamMsg), 'autentikasi')
                ? 'Singgah Medan API memerlukan X-API-KEY. Silakan isi HOTEL_API_KEY pada file .env server.'
                : $upstreamMsg,
            'data'       => null,
            'errors'     => ['code' => 'HOTEL_UPSTREAM_ERROR', 'upstream_status' => $httpCode],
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
