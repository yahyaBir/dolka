<?php

namespace App\Twig;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Twig\Attribute\AsTwigFunction;

/** {{ qr_svg(url) }}: satır içi SVG QR kod (sunucuda üretilir, dış servis yok). */
final class QrExtension
{
    #[AsTwigFunction('qr_svg', isSafe: ['html'])]
    public function svg(string $data): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'svgAddXmlHeader' => false,
            'drawLightModules' => false,
        ]);

        return (new QRCode($options))->render($data);
    }
}
