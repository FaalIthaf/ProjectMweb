<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Router;
use App\Models\Rate;
use App\Models\Shipment;
use Throwable;

class HomeController
{
    public function index(): void
    {
        $rates = [];
        $zones = [];
        $sampleResis = [];
        $dbError = null;

        try {
            $rateModel = new Rate();
            $shipmentModel = new Shipment();
            $rates = $rateModel->findAll();
            $zones = $rateModel->findAllZones();
            $sampleResis = $shipmentModel->getSampleResiNumbers(6);
        } catch (Throwable $e) {
            $dbError = $e->getMessage();
        }

        Router::render('public/track', [
            'pageTitle' => 'Cek Resi & Pelacakan Pengiriman | Orders Express',
            'activeNav' => 'track',
            'rates' => $rates,
            'zones' => $zones,
            'sampleResis' => $sampleResis,
            'dbError' => $dbError,
        ]);
    }
}
