<?php

namespace Mlbrgn\MediaLibraryExtensions\Console\Commands;

use Illuminate\Console\Command;
use Mlbrgn\MediaLibraryExtensions\Services\MediaDimensionsService;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class BackfillMediaDimensions extends Command
{
    protected $signature = 'mle:backfill-media-dimensions';

    protected $description = 'Persist original image dimensions for existing media';

    public function handle(): int
    {
        $model = config('media-library.media_model', Media::class);
        $failed = 0;
        $model::query()->where('mime_type', 'like', 'image/%')->chunkById(100, function ($media) use (&$failed) {
            $resolver = new MediaDimensionsService;
            foreach ($media as $item) {
                if (! $resolver->persist($item)) {
                    $this->warn("Could not read dimensions for media {$item->getKey()}.");
                    $failed++;
                }
            }
        });

        $this->info('Image dimension backfill complete. Unreadable images: '.$failed);

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
