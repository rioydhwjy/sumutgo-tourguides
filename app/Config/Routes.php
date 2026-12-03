<?php

use CodeIgniter\Router\RouteCollection;

/** @var RouteCollection $routes */

// Web Frontend Routes
$routes->get('/', 'TourGuideController::index');
$routes->get('tour-guides', 'TourGuideController::index');
$routes->get('peta', 'TourGuideController::map');
$routes->get('kalkulator', 'TourGuideController::planner');
$routes->get('destinasi', 'TourGuideController::ecosystem');
$routes->get('admin', 'TourGuideController::admin');

// CORS Preflight handler for Flutter Web / browser clients
$routes->options('api/(:any)', static function () {
    return service('response')->setStatusCode(204);
});

// Legacy API endpoints (backward compatibility; seluruh endpoint wajib JWT & RBAC)
$routes->group('api', ['namespace' => 'App\Controllers\Api'], static function (RouteCollection $routes): void {
    $routes->get('tour-guides', 'TourGuideApiController::index', ['filter' => 'jwt']);
    $routes->get('tour-guides/stats', 'TourGuideApiController::stats', ['filter' => 'jwt']);
    $routes->get('tour-guides/(:segment)', 'TourGuideApiController::show/$1', ['filter' => 'jwt']);
    $routes->post('tour-guides/(:segment)/book', 'TourGuideApiController::book/$1', ['filter' => ['jwt', 'role:wisatawan,admin']]);
    $routes->put('tour-guides/(:segment)/status', 'TourGuideApiController::updateStatus/$1', ['filter' => ['jwt', 'role:admin']]);
});

// ====================================================================
// RESTful Web API v1 (CodeIgniter 4.7 + PostgreSQL 17 Supabase)
// ====================================================================
$routes->group('api/v1', ['namespace' => 'App\Controllers\Api\V1'], static function (RouteCollection $routes): void {

    // 1. Authentication (Shared between Web Admin & Flutter Mobile)
    $routes->group('auth', static function (RouteCollection $routes): void {
        $routes->post('register', 'AuthController::register', ['filter' => 'ratelimit:15,60']);
        $routes->post('login', 'AuthController::login', ['filter' => 'ratelimit:15,60']);
        $routes->get('me', 'AuthController::me', ['filter' => 'jwt']);
        $routes->post('logout', 'AuthController::logout', ['filter' => 'jwt']);
    });

    // 2. Master Data (6 Tables: specializations, languages, destinations, culinaries, hotels, transports)
    $routes->group('master', static function (RouteCollection $routes): void {
        $routes->get('all', 'MasterDataController::all', ['filter' => 'jwt']);
        $routes->get('(:segment)', 'MasterDataController::index/$1', ['filter' => 'jwt']);
        $routes->get('(:segment)/(:num)', 'MasterDataController::show/$1/$2', ['filter' => 'jwt']);
        $routes->post('(:segment)', 'MasterDataController::create/$1', ['filter' => ['jwt', 'role:admin']]);
        $routes->put('(:segment)/(:num)', 'MasterDataController::update/$1/$2', ['filter' => ['jwt', 'role:admin']]);
        $routes->delete('(:segment)/(:num)', 'MasterDataController::delete/$1/$2', ['filter' => ['jwt', 'role:admin']]);
    });

    // 3. Tour Guides Catalog & Management (with Optimistic Locking & Audit Trail)
    $routes->group('guides', static function (RouteCollection $routes): void {
        $routes->get('', 'GuideController::index', ['filter' => 'jwt']);
        $routes->get('(:segment)', 'GuideController::show/$1', ['filter' => 'jwt']);
        $routes->post('', 'GuideController::create', ['filter' => ['jwt', 'role:admin']]);
        $routes->put('(:num)', 'GuideController::update/$1', ['filter' => ['jwt', 'role:admin']]);
        $routes->delete('(:num)', 'GuideController::delete/$1', ['filter' => ['jwt', 'role:admin']]);
    });

    // 4. Bookings (Transactional Stored Functions & Double-Booking Protection)
    $routes->group('bookings', static function (RouteCollection $routes): void {
        $routes->get('', 'BookingController::index', ['filter' => 'jwt']);
        $routes->get('(:num)', 'BookingController::show/$1', ['filter' => 'jwt']);
        $routes->post('', 'BookingController::create', ['filter' => ['jwt', 'role:wisatawan,admin']]);
        $routes->patch('(:num)/status', 'BookingController::updateStatus/$1', ['filter' => 'jwt']);
    });

    // 5. Booking Contacts / Inquiries & Admin Verification
    $routes->group('booking-contacts', static function (RouteCollection $routes): void {
        $routes->get('', 'BookingContactController::index', ['filter' => 'jwt']);
        $routes->post('', 'BookingContactController::create', ['filter' => 'jwt']);
        $routes->patch('(:num)/confirm', 'BookingContactController::confirm/$1', ['filter' => ['jwt', 'role:admin']]);
    });

    $routes->group('users', static function (RouteCollection $routes): void {
        $routes->get('', 'UserController::index', ['filter' => ['jwt', 'role:admin']]);
        $routes->patch('(:num)/verify', 'UserController::verify/$1', ['filter' => ['jwt', 'role:admin']]);
    });

    // 6. Reviews (Triggers Business Guard: Completed Bookings Only)
    $routes->group('reviews', static function (RouteCollection $routes): void {
        $routes->get('', 'ReviewController::index', ['filter' => 'jwt']);
        $routes->post('', 'ReviewController::create', ['filter' => ['jwt', 'role:wisatawan']]);
    });

    // 7. Analytics & Audit Logs (Admin Audit Trail & Authenticated Stats)
    $routes->get('audit-logs', 'AnalyticsController::auditLogs', ['filter' => ['jwt', 'role:admin']]);
    $routes->get('stats', 'AnalyticsController::stats', ['filter' => 'jwt']);

    // 8. Proxy Layanan Eksternal Transport Application API (Wajib JWT + X-API-KEY disimpan aman di server)
    $routes->group('transport', ['filter' => 'jwt'], static function (RouteCollection $routes): void {
        $routes->get('status', 'TransportProxyController::status');
        $routes->get('transports', 'TransportProxyController::transports', ['filter' => 'ratelimit:90,60']);
        $routes->get('lokasi', 'TransportProxyController::lokasi', ['filter' => 'ratelimit:90,60']);
        $routes->get('tarif', 'TransportProxyController::tarif', ['filter' => 'ratelimit:90,60']);
        $routes->get('rekomendasi-wisata', 'TransportProxyController::rekomendasiWisata', ['filter' => 'ratelimit:60,60']);
        $routes->post('rekomendasi-wisata', 'TransportProxyController::rekomendasiWisata', ['filter' => 'ratelimit:60,60']);
        $routes->get('master/(:segment)', 'TransportProxyController::masterIndex/$1', ['filter' => 'ratelimit:60,60']);

        $routes->group('admin', ['filter' => ['jwt', 'role:admin']], static function (RouteCollection $routes): void {
            $routes->get('(:segment)', 'TransportProxyController::adminIndex/$1');
            $routes->get('(:segment)/(:num)', 'TransportProxyController::adminShow/$1/$2');
            $routes->post('(:segment)', 'TransportProxyController::adminCreate/$1');
            $routes->put('(:segment)/(:num)', 'TransportProxyController::adminUpdate/$1/$2');
            $routes->patch('(:segment)/(:num)', 'TransportProxyController::adminUpdate/$1/$2');
            $routes->delete('(:segment)/(:num)', 'TransportProxyController::adminDelete/$1/$2');
        });
    });

    // 9. Proxy Layanan Eksternal Singgah Medan Hotel API (Wajib JWT + X-API-KEY disimpan aman di server)
    $routes->group('hotel', ['filter' => 'jwt'], static function (RouteCollection $routes): void {
        $routes->get('hotels', 'HotelProxyController::hotels', ['filter' => 'ratelimit:90,60']);
        $routes->get('hotels/(:num)', 'HotelProxyController::show/$1', ['filter' => 'ratelimit:90,60']);
        $routes->get('kecamatan', 'HotelProxyController::kecamatan', ['filter' => 'ratelimit:90,60']);
        $routes->get('reviews', 'HotelProxyController::reviews', ['filter' => 'ratelimit:90,60']);
    });

    // 10. Proxy Layanan Eksternal Kuliner Khas Medan API (Wajib JWT + X-API-KEY disimpan aman di server)
    $routes->group('kuliner', ['filter' => 'jwt'], static function (RouteCollection $routes): void {
        $routes->get('restoran', 'KulinerProxyController::restoran', ['filter' => 'ratelimit:90,60']);
        $routes->get('restoran/(:segment)', 'KulinerProxyController::show/$1', ['filter' => 'ratelimit:90,60']);
        $routes->get('terdekat', 'KulinerProxyController::terdekat', ['filter' => 'ratelimit:90,60']);
        $routes->get('kategori', 'KulinerProxyController::kategori', ['filter' => 'ratelimit:90,60']);
        $routes->get('ulasan', 'KulinerProxyController::ulasan', ['filter' => 'ratelimit:90,60']);
    });
});
