<?php

namespace App\Services\Ai\Data;

use InvalidArgumentException;

/** An image for a vision request: https URL (must be public) or inline base64 (JPEG/PNG/WebP, max 25 MiB). */
final class AiImage
{
    public const MAX_BYTES = 25 * 1024 * 1024;

    private const MIMES = ['image/jpeg', 'image/png', 'image/webp'];

    private function __construct(private string $url, private string $detail)
    {
    }

    public static function fromUrl(string $url, string $detail = 'high'): self
    {
        if (!preg_match('#^https://#i', $url)) {
            throw new InvalidArgumentException('Image URLs must use https://');
        }

        return new self($url, $detail);
    }

    public static function fromBase64(string $base64, string $mime, string $detail = 'high'): self
    {
        if (!in_array($mime, self::MIMES, true)) {
            throw new InvalidArgumentException('Unsupported image type');
        }
        $base64 = preg_replace('/\s+/', '', $base64);
        if ($base64 === '' || !preg_match('#^[A-Za-z0-9+/]+={0,2}$#', $base64)) {
            throw new InvalidArgumentException('Invalid base64 image');
        }
        if (strlen($base64) * 3 / 4 > self::MAX_BYTES) {
            throw new InvalidArgumentException('Image is too large');
        }

        return new self('data:' . $mime . ';base64,' . $base64, $detail);
    }

    public static function fromBinary(string $bytes, string $mime, string $detail = 'high'): self
    {
        return self::fromBase64(base64_encode($bytes), $mime, $detail);
    }

    public static function fromPath(string $path, string $detail = 'high'): self
    {
        if (!is_file($path) || filesize($path) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Image file missing or too large');
        }
        $mime = mime_content_type($path) ?: '';

        return self::fromBinary((string) file_get_contents($path), $mime, $detail);
    }

    public function toPart(): array
    {
        return ['type' => 'image', 'url' => $this->url, 'detail' => $this->detail];
    }
}
