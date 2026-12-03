<?php

namespace App\Controllers\Api\V1;

use App\Libraries\HotelApiClient;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Proxy REST Controller untuk menjembatani frontend SumutGO ke
 * layanan eksternal Singgah Medan (Kelompok Penginapan) API.
 */
class HotelProxyController extends BaseApiController
{
    /**
     * GET /api/v1/hotel/hotels
     */
    public function hotels(): ResponseInterface
    {
        $query = [];
        foreach (['page', 'limit', 'q', 'kecamatan', 'sarapan', 'rating_min'] as $key) {
            $val = trim((string) ($this->request->getGet($key) ?? ''));
            if ($val !== '') {
                $query[$key] = $val;
            }
        }

        $client = new HotelApiClient();
        return $this->forwardClientResult($client->get('/hotels', $query));
    }

    /**
     * GET /api/v1/hotel/hotels/{id}
     */
    public function show(int $id): ResponseInterface
    {
        $client = new HotelApiClient();
        return $this->forwardClientResult($client->get("/hotels/{$id}"));
    }

    /**
     * GET /api/v1/hotel/kecamatan
     */
    public function kecamatan(): ResponseInterface
    {
        $client = new HotelApiClient();
        return $this->forwardClientResult($client->get('/kecamatan'));
    }

    /**
     * GET /api/v1/hotel/reviews?hotel_id=...
     */
    public function reviews(): ResponseInterface
    {
        $hotelId = trim((string) ($this->request->getGet('hotel_id') ?? ''));
        if ($hotelId === '' || ! ctype_digit($hotelId)) {
            return $this->respondError('Parameter hotel_id wajib berupa angka.', 422);
        }

        $client = new HotelApiClient();
        return $this->forwardClientResult($client->get('/reviews', ['hotel_id' => $hotelId]));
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
            (string) ($res['message'] ?? 'Layanan Hotel API gagal merespons.'),
            (int) ($res['statusCode'] ?? 502),
            $res['errors'] ?? null
        );
    }
}
