<?php

declare(strict_types=1);

namespace Hao159\VietQR;

use BaconQrCode\Encoder\ByteMatrix;
use Hao159\VietQR\Internal\Renderer;
use Hao159\VietQR\Internal\DetailsRenderer;
use Hao159\VietQR\Internal\LogoImage;
use Hao159\VietQR\Internal\StyledRenderer;
use Hao159\VietQR\Internal\TransferPayload;

/** A validated transfer payload. Generate any output without another network request. */
final class QrCode
{
    private string $payload;
    private array $parsed;
    private ?ByteMatrix $matrix = null;
    private ?LogoImage $logo = null;
    private int $logoPercent = StyledRenderer::MAX_LOGO_PERCENT;
    private ?string $borderColor = null;
    private int $borderWidth = 0;
    private array $details = [];

    private function __construct(string $payload, array $parsed)
    {
        $this->payload = $payload;
        $this->parsed = $parsed;
    }

    public static function fromPayload($payload): self
    {
        return new self($payload, TransferPayload::parse($payload));
    }

    public function payload(): string
    {
        return $this->payload;
    }

    public function __toString(): string
    {
        return $this->payload;
    }

    public function parsed(): array
    {
        return $this->parsed;
    }

    /**
     * Return a new QR with a center logo from raw PNG bytes, not a URL/path.
     * The percent includes a one-module white inset. Original QR unchanged.
     */
    public function withLogo($pngBytes, $percent = StyledRenderer::MAX_LOGO_PERCENT): self
    {
        $percent = StyledRenderer::percent($percent);
        $logo = LogoImage::fromPng($pngBytes);
        $qr = clone $this;
        $qr->logo = $logo;
        $qr->logoPercent = $percent;
        $qr->matrix = null;

        return $qr;
    }

    /** Return a new QR with a colored frame outside the four white modules. */
    public function withBorder($color = '#145C58', $width = 2): self
    {
        [$color, $width] = StyledRenderer::border($color, $width);
        $qr = clone $this;
        $qr->borderColor = $color;
        $qr->borderWidth = $width;

        return $qr;
    }

    /**
     * Show optional human-readable transfer details below the QR. The name
     * is supplied by the caller, never checked with a bank or added to the payload.
     * Each field can be disabled with a boolean option.
     */
    public function withDetails($accountName = null, array $options = []): self
    {
        $qr = clone $this;
        $qr->details = DetailsRenderer::fields($this->parsed, $accountName, $options);

        return $qr;
    }

    private function matrix(): ByteMatrix
    {
        if ($this->matrix === null) {
            $this->matrix = $this->logo === null ? Renderer::matrix($this->payload)
                : StyledRenderer::logoMatrix($this->payload, $this->logoPercent);
        }

        return $this->matrix;
    }

    public function png($scale = 8): string
    {
        $scale = Renderer::scale($scale);

        if ($this->logo !== null || $this->borderColor !== null || $this->details !== []) {
            return StyledRenderer::png($this->matrix(), $scale, $this->logo, $this->logoPercent, $this->borderColor, $this->borderWidth, $this->details);
        }

        return Renderer::png($this->matrix(), $scale);
    }

    public function svg($scale = 8): string
    {
        $scale = Renderer::scale($scale);

        if ($this->logo !== null || $this->borderColor !== null || $this->details !== []) {
            return StyledRenderer::svg($this->matrix(), $scale, $this->logo, $this->logoPercent, $this->borderColor, $this->borderWidth, $this->details);
        }

        return Renderer::svg($this->matrix(), $scale);
    }

    public function base64($media = 'png', $scale = 8): string
    {
        $media = Renderer::media($media);

        return base64_encode($media === 'png' ? $this->png($scale) : $this->svg($scale));
    }

    public function dataUrl($media = 'png', $scale = 8): string
    {
        $media = Renderer::media($media);
        $mime = $media === 'png' ? 'image/png' : 'image/svg+xml';

        return 'data:' . $mime . ';base64,' . $this->base64($media, $scale);
    }
}
