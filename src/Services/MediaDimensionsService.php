<?php

namespace Mlbrgn\MediaLibraryExtensions\Services;

use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class MediaDimensionsService
{
    private array $dimensions = [];

    public function dimensions(Media $media): ?array
    {
        $width = $media->getCustomProperty('width');
        $height = $media->getCustomProperty('height');

        if (is_numeric($width) && is_numeric($height) && (int) $width > 0 && (int) $height > 0) {
            return [(int) $width, (int) $height];
        }

        $path = $media->getPathRelativeToRoot();
        $key = serialize([
            get_class($media), $media->getConnectionName() ?: config('database.default'),
            $media->getTable(), $media->getKey() ?? spl_object_id($media),
            $media->disk, $path, $media->getRawOriginal('updated_at'), $media->size,
        ]);

        if (array_key_exists($key, $this->dimensions)) {
            return $this->dimensions[$key];
        }

        $stream = null;
        try {
            $stream = Storage::disk($media->disk)->readStream($path);
            if (! is_resource($stream)) {
                return $this->dimensions[$key] = null;
            }

            $manager = new ImageManager(extension_loaded('imagick') ? new ImagickDriver : new GdDriver);
            $image = $manager->read($stream);

            return $this->dimensions[$key] = [$image->width(), $image->height()];
        } catch (Throwable $e) {
            return $this->dimensions[$key] = null;
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    public function persist(Media $media): bool
    {
        $dimensions = $this->dimensions($media);
        if ($dimensions === null) {
            return false;
        }

        $media->setCustomProperty('width', $dimensions[0]);
        $media->setCustomProperty('height', $dimensions[1]);
        if ($media->isDirty('custom_properties')) {
            $media->save();
        }

        return true;
    }
}
