<?php

namespace App\Controllers;

use App\Models\MasterDataModel;
use App\Models\TourGuideModel;

class TourGuideController extends BaseController
{
    public function index(): string
    {
        return $this->renderFrontendPage('directory', 'SumutGO | Pemandu Wisata Resmi Medan & Sumatera Utara');
    }

    public function map(): string
    {
        return $this->renderFrontendPage('map', 'SumutGO | Peta Basecamp Pemandu Wisata');
    }

    public function planner(): string
    {
        return $this->renderFrontendPage('planner', 'SumutGO | Kalkulator Trip & Estimasi Rute');
    }

    public function ecosystem(): string
    {
        return $this->renderFrontendPage('ecosystem', 'SumutGO | Destinasi Wisata & Mitra Perjalanan');
    }

    private function renderFrontendPage(string $activePage, string $title): string
    {
        $model = new TourGuideModel();
        $masterModel = new MasterDataModel();

        // 1. Ambil daftar pemandu dari view vw_guides_detail
        $res = $model->getFilteredGuides([], 1, 500);
        $guides = $res['items'];

        // 2. Ambil statistik ringkasan
        $stats = $model->getSummaryStats();

        // 3. Ambil data master untuk filter dropdown (cached 5 menit; di-invalidate saat mutasi master)
        $masterAll = cache()->remember('sumutgo_master_all', 300, static fn (): array => $masterModel->getAllMaster());

        return view('tour_guides/index', [
            'title'           => $title,
            'activePage'      => $activePage,
            'guides'          => $guides,
            'stats'           => $stats,
            'specializations' => $masterAll['specializations'] ?? [],
            'languages'       => $masterAll['languages'] ?? [],
            'destinations'    => $masterAll['destinations'] ?? [],
            'culinaries'      => $masterAll['culinaries'] ?? [],
            'hotels'          => $masterAll['hotels'] ?? [],
            'transports'      => $masterAll['transports'] ?? [],
        ]);
    }

    public function admin(): string
    {
        $model = new TourGuideModel();
        $res = $model->getFilteredGuides([], 1, 500);
        $guides = $res['items'];
        $stats = $model->getSummaryStats();

        return view('tour_guides/admin', [
            'title'  => 'SumutGO | Portal Admin, Live API & SQL',
            'guides' => $guides,
            'stats'  => $stats,
        ]);
    }
}
