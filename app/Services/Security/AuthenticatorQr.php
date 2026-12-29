<?php

namespace App\Services\Security;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

final class AuthenticatorQr
{
    public function dataUri(string $payload): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(280, 4),
            new SvgImageBackEnd,
        );
        $writer = new Writer($renderer);
        $svg = $writer->writeString(
            $payload,
            Encoder::DEFAULT_BYTE_MODE_ENCODING,
            ErrorCorrectionLevel::M(),
        );
        $svg = preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg) ?? $svg;

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
