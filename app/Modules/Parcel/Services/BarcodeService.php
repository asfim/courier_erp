<?php

namespace App\Modules\Parcel\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Picqer\Barcode\BarcodeGenerator;
use Picqer\Barcode\BarcodeGeneratorSVG;

class BarcodeService
{
    public function code128Svg(string $value, float $widthFactor = 1.6, float $height = 46): string
    {
        $generator = new BarcodeGeneratorSVG;

        return $generator->getBarcode($value, BarcodeGenerator::TYPE_CODE_128, $widthFactor, $height, '#0f172a');
    }

    public function qrSvg(string $value, int $scale = 4): string
    {
        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'eccLevel' => EccLevel::M,
            'scale' => $scale,
            'quietzoneSize' => 1,
        ]);

        return (new QRCode($options))->render($value);
    }
}
