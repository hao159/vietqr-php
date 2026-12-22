<?php

declare(strict_types=1);

namespace Hao159\VietQR;

use BaconQrCode\Encoder\ByteMatrix;
use Hao159\VietQR\Internal\Renderer;
use Hao159\VietQR\Internal\TransferPayload;

/** A validated transfer payload. Generate any output without another network request. */
final class QrCode
{
    private string $payload;
    private array $parsed;
    private ?ByteMatrix $matrix = null;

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

    private function matrix(): ByteMatrix
    {
        if ($this->matrix === null) {
            $this->matrix = Renderer::matrix($this->payload);
        }

        return $this->matrix;
    }

    public function png($scale = 8): string
    {
        $scale = Renderer::scale($scale);

        return Renderer::png($this->matrix(), $scale);
    }

    public function svg($scale = 8): string
    {
        $scale = Renderer::scale($scale);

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
