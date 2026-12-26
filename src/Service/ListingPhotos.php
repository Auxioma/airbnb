<?php

namespace App\Service;

use App\Entity\Account\User;
use App\Entity\Catalog\MediaAsset;
use App\Enum\MediaStatus;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Uid\Uuid;

/**
 * Photos envoyées par les hôtes, dans public/uploads/listings.
 *
 * Chaque photo est réécrite en JPEG : le fichier d'origine n'est pas publié. Sa position GPS
 * et un éventuel contenu caché disparaissent.
 */
final class ListingPhotos
{
    /** Une annonce a besoin de ce nombre de photos pour être publiée. */
    public const MIN_COUNT = 6;
    public const MAX_COUNT = 20;

    private const PROVIDER = 'local';
    private const DIRECTORY = 'uploads/listings/';
    private const MAX_BYTES = 15_000_000;
    /** Une image décodée prend 4 octets par pixel. */
    private const MAX_PIXELS = 25_000_000;
    private const MAX_SIDE = 1920;

    public function __construct(
        #[Autowire('%kernel.project_dir%/public/')]
        private readonly string $publicDir,
    ) {
    }

    /** @return MediaAsset|null photo à enregistrer, null si le fichier n'est pas une photo acceptée */
    public function store(UploadedFile $file, User $user): ?MediaAsset
    {
        if (!$file->isValid() || $file->getSize() > self::MAX_BYTES) {
            return null;
        }
        $path = $file->getPathname();
        [$width, $height, $type] = @getimagesize($path) ?: [0, 0, null];
        if (!$width || !$height || $width * $height > self::MAX_PIXELS) {
            return null;
        }
        $image = match ($type) {
            \IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            \IMAGETYPE_PNG => @imagecreatefrompng($path),
            \IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };
        if (!$image) {
            return null;
        }

        $scale = min(1, self::MAX_SIDE / max($width, $height));
        [$newWidth, $newHeight] = [max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale))];
        $photo = imagecreatetruecolor($newWidth, $newHeight);
        // Le JPEG n'a pas de transparence.
        imagefill($photo, 0, 0, imagecolorallocate($photo, 255, 255, 255));
        imagecopyresampled($photo, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        // Les téléphones enregistrent la rotation dans les données EXIF, qui ne sont pas conservées.
        $angle = match (\IMAGETYPE_JPEG === $type && \function_exists('exif_read_data') ? (@exif_read_data($path)['Orientation'] ?? 1) : 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };
        if ($angle) {
            $photo = imagerotate($photo, $angle, 0);
        }

        $asset = new MediaAsset();
        $asset->storageProvider = self::PROVIDER;
        $asset->storageKey = self::DIRECTORY.Uuid::v4().'.jpg';
        $target = $this->publicDir.$asset->storageKey;
        if (!is_dir(\dirname($target)) && !@mkdir(\dirname($target), 0777, true) && !is_dir(\dirname($target))) {
            throw new \RuntimeException(\sprintf('Le dossier "%s" ne peut pas être créé.', \dirname($target)));
        }
        if (!imagejpeg($photo, $target, 82)) {
            throw new \RuntimeException(\sprintf('La photo "%s" ne peut pas être écrite.', $target));
        }
        $asset->mimeType = 'image/jpeg';
        $asset->fileSize = filesize($target);
        $asset->width = imagesx($photo);
        $asset->height = imagesy($photo);
        $asset->checksum = hash_file('sha256', $target);
        $asset->status = MediaStatus::Ready;
        $asset->createdBy = $user;

        return $asset;
    }

    /** Une photo du site est partagée. Une photo envoyée est copiée : la supprimer d'une annonce ne change pas l'autre. */
    public function copy(MediaAsset $asset, User $user): MediaAsset
    {
        if (!$this->isUploaded($asset)) {
            return $asset;
        }
        $copy = new MediaAsset();
        $copy->storageProvider = self::PROVIDER;
        $copy->storageKey = self::DIRECTORY.Uuid::v4().'.jpg';
        if (!copy($this->publicDir.$asset->storageKey, $this->publicDir.$copy->storageKey)) {
            throw new \RuntimeException(\sprintf('La photo "%s" ne peut pas être copiée.', $asset->storageKey));
        }
        $copy->mimeType = $asset->mimeType;
        $copy->fileSize = $asset->fileSize;
        $copy->width = $asset->width;
        $copy->height = $asset->height;
        $copy->checksum = $asset->checksum;
        $copy->status = $asset->status;
        $copy->createdBy = $user;

        return $copy;
    }

    /**
     * @template T of object{id: Uuid}
     *
     * @param list<T>      $media
     * @param list<string> $ids   ordre voulu. Une photo absente garde sa place à la fin.
     *
     * @return list<T>
     */
    public static function sort(array $media, array $ids): array
    {
        $positions = array_flip(array_values(array_filter($ids, is_string(...))));
        usort($media, static fn (object $a, object $b): int => ($positions[(string) $a->id] ?? \PHP_INT_MAX) <=> ($positions[(string) $b->id] ?? \PHP_INT_MAX));

        return $media;
    }

    public function isUploaded(MediaAsset $asset): bool
    {
        return self::PROVIDER === $asset->storageProvider;
    }

    public function deleteFile(MediaAsset $asset): void
    {
        if ($this->isUploaded($asset)) {
            @unlink($this->publicDir.$asset->storageKey);
        }
    }
}
