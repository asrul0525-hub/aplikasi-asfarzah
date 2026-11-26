<?php

namespace App\Services;

use App\Enums\TableType;
use App\Models\DiningTable;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class QrCodeGeneratorService
{
    /**
     * Resolve the public self-order URL for a dining table or takeaway counter.
     */
    public function tableOrderUrl(DiningTable $table): string
    {
        if ($table->tipe === TableType::Takeaway) {
            return url('/order/takeaway');
        }

        return url('/order/meja/'.rawurlencode($table->kode_unik));
    }

    /**
     * Generate clean inline-ready SVG QR markup for a given URL.
     */
    public function generateSvgForUrl(string $url): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'svgUseFillAttributes' => true,
            'drawLightModules' => false,
        ]);

        $svg = (new QRCode($options))->render($url);
        $cleaned = preg_replace('/^<\?xml[^>]*>\s*/', '', trim((string) $svg));

        return $cleaned ?? trim((string) $svg);
    }

    /**
     * Generate clean SVG QR markup directly for a DiningTable entity.
     */
    public function generateSvgForTable(DiningTable $table): string
    {
        return $this->generateSvgForUrl($this->tableOrderUrl($table));
    }
}
