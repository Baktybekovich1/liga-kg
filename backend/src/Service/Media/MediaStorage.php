<?php

namespace App\Service\Media;

use App\Service\Tournament\TournamentException;
use League\Flysystem\FilesystemOperator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

/**
 * Stores images for slow mobile networks: phone photos (often 4–12 MB) are downscaled
 * and re-encoded to WebP before upload, EXIF orientation applied, metadata dropped.
 */
final readonly class MediaStorage
{
    private const MAX_UPLOAD = 15 * 1024 * 1024;
    private const ALLOWED = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'image/gif'];

    public function __construct(
        #[Autowire(service: 'media.storage')]
        private FilesystemOperator $storage,
        #[Autowire('%env(MEDIA_PUBLIC_URL)%')]
        private string $publicUrl,
    ) {
    }

    /**
     * @param int $maxSide longest side in pixels (player photo 800, cover 1600)
     */
    public function storeImage(UploadedFile $file, string $folder, int $maxSide = 1200): string
    {
        if (!$file->isValid() || $file->getSize() > self::MAX_UPLOAD) {
            throw new TournamentException('Файл не загружен или больше 15 МБ.');
        }
        $mime = (string) $file->getMimeType();
        if (!in_array($mime, self::ALLOWED, true)) {
            throw new TournamentException('Нужна картинка (JPEG, PNG, WebP).');
        }
        $image = @imagecreatefromstring((string) file_get_contents($file->getPathname()));
        if (false === $image) {
            throw new TournamentException('Не удалось прочитать картинку. HEIC сохраните как JPEG.');
        }
        $image = $this->applyExifOrientation($image, $file->getPathname(), $mime);
        $image = $this->downscale($image, $maxSide);

        ob_start();
        imagewebp($image, null, 80);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        $path = sprintf('%s/%s.webp', trim($folder, '/'), Uuid::v7()->toBase58());
        $this->storage->write($path, $bytes, ['visibility' => 'public', 'mimetype' => 'image/webp']);

        return rtrim($this->publicUrl, '/').'/'.$path;
    }

    /**
     * Inline a locally stored image as a data URI (headless Chrome can't reach relative URLs).
     * Absolute URLs are returned unchanged.
     */
    public function inline(?string $url): ?string
    {
        if (null === $url || '' === $url) {
            return null;
        }
        $prefix = rtrim($this->publicUrl, '/').'/';
        if (!str_starts_with($url, $prefix) || str_contains($url, '..')) {
            return $url;
        }
        try {
            $path = substr($url, strlen($prefix));

            return 'data:'.$this->storage->mimeType($path).';base64,'.base64_encode($this->storage->read($path));
        } catch (\Throwable) {
            return null;
        }
    }

    private function downscale(\GdImage $image, int $maxSide): \GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $scale = min(1, $maxSide / max($w, $h));
        if ($scale >= 1) {
            return $image;
        }
        $resized = imagescale($image, (int) round($w * $scale), (int) round($h * $scale), \IMG_BICUBIC);
        imagedestroy($image);

        return $resized ?: $image;
    }

    private function applyExifOrientation(\GdImage $image, string $path, string $mime): \GdImage
    {
        if ('image/jpeg' !== $mime || !function_exists('exif_read_data')) {
            return $image;
        }
        $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $angle = match ($orientation) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return 0 === $angle ? $image : (imagerotate($image, $angle, 0) ?: $image);
    }
}
