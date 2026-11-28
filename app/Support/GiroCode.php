<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererInterface;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use InvalidArgumentException;

/**
 * GiroCode / EPC QR code (EPC069-12, version 002, UTF-8) for a SEPA credit transfer.
 * Banking apps read recipient, IBAN, amount and reference from it.
 */
final class GiroCode
{
    public function __construct(
        public readonly string $name,
        public readonly string $iban,
        public readonly ?string $bic,
        public readonly int $amountCents,
        public readonly string $reference,
    ) {
        if ($amountCents < 1 || $amountCents > 99_999_999_999) {
            throw new InvalidArgumentException('Amount out of range for a GiroCode.');
        }
    }

    public function payload(): string
    {
        $lines = [
            'BCD',
            '002',
            '1', // UTF-8
            'SCT',
            Iban::normalizeBic($this->bic),
            mb_substr(self::singleLine($this->name), 0, 70),
            Iban::normalize($this->iban),
            'EUR'.number_format($this->amountCents / 100, 2, '.', ''),
            '', // purpose code
            '', // structured reference
            mb_substr(self::singleLine($this->reference), 0, 140),
        ];

        return implode("\n", $lines);
    }

    /** Inline SVG for web pages. */
    public function svg(int $size = 220): string
    {
        return $this->render(new ImageRenderer(new RendererStyle($size, 2), new SvgImageBackEnd));
    }

    /** PNG for e-mails (most mail clients do not show SVG). */
    public function png(int $size = 300): string
    {
        return $this->render(new GDLibRenderer($size, 2));
    }

    /**
     * UTF-8 bytes without ECI header, as the EPC guideline expects (banking apps may not read ECI).
     */
    private function render(RendererInterface $renderer): string
    {
        return $renderer->render(Encoder::encode($this->payload(), ErrorCorrectionLevel::M(), 'UTF-8', null, false));
    }

    private static function singleLine(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
