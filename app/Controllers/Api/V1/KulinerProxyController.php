<?php

namespace App\Controllers\Api\V1;

use App\Libraries\KulinerApiClient;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Proxy REST Controller untuk menjembatani frontend SumutGO ke
 * layanan eksternal Kuliner Khas Medan API tanpa mengekspos X-API-KEY ke browser.
 */
class KulinerProxyController extends BaseApiController
{
    /**
     * GET /api/v1/kuliner/restoran
     */
    public function restoran(): ResponseInterface
    {
        $query = [];
        foreach (['page', 'per_page', 'q', 'kategori'] as $key) {
            $val = trim((string) ($this->request->getGet($key) ?? ''));
            if ($val !== '') {
                $query[$key] = $val;
            }
        }

        $client = new KulinerApiClient();
        return $this->forwardClientResult($client->get('/restoran', $query));
    }

    /**
     * GET /api/v1/kuliner/restoran/{slug}
     */
    public function show(string $slug): ResponseInterface
    {
        $cleanSlug = trim($slug);
        if ($cleanSlug === '') {
            return $this->respondError('Slug restoran wajib diisi.', 422);
        }

        $client = new KulinerApiClient();
        return $this->forwardClientResult($client->get('/restoran/' . rawurlencode($cleanSlug)));
    }

    /**
     * GET /api/v1/kuliner/terdekat?lat=...&lng=...&radius=...&limit=...
     */
    public function terdekat(): ResponseInterface
    {
        $query = [];
        foreach (['lat', 'lng', 'radius', 'limit'] as $key) {
            $val = trim((string) ($this->request->getGet($key) ?? ''));
            if ($val !== '') {
                $query[$key] = $val;
            }
        }

        $client = new KulinerApiClient();
        return $this->forwardClientResult($client->get('/restoran/terdekat', $query));
    }

    /**
     * GET /api/v1/kuliner/kategori
     */
    public function kategori(): ResponseInterface
    {
        $client = new KulinerApiClient();
        return $this->forwardClientResult($client->get('/kategori'));
    }

    /**
     * GET /api/v1/kuliner/ulasan?restoran_id=...
     */
    public function ulasan(): ResponseInterface
    {
        $id = trim((string) ($this->request->getGet('restoran_id') ?? ''));
        if ($id === '' || ! ctype_digit($id)) {
            return $this->respondError('Parameter restoran_id wajib berupa angka.', 422);
        }

        $client = new KulinerApiClient();
        return $this->forwardClientResult($client->get("/restoran/{$id}/ulasan"));
    }

    private function forwardClientResult(array $res): ResponseInterface
    {
        if (! empty($res['ok'])) {
            return $this->respondSuccess(
                $res['data'] ?? null,
                (string) ($res['message'] ?? 'Operasi berhasil.'),
                (int) ($res['statusCode'] ?? 200),
                $res['meta'] ?? null
            );
        }

        return $this->respondError(
            (string) ($res['message'] ?? 'Layanan Kuliner API gagal merespons.'),
            (int) ($res['statusCode'] ?? 502),
            $res['errors'] ?? null
        );
    }
}
