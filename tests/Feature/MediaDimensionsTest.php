<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mlbrgn\MediaLibraryExtensions\Services\MediaDimensionsService;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

it('registers responsive conversions from metadata without touching storage', function () {
    $media = new Media;
    $media->id = 123;
    $media->disk = 'public';
    $media->custom_properties = ['width' => 1200, 'height' => 800];
    Storage::shouldReceive('disk')->never();

    $method = new ReflectionMethod($this->testModel, 'addResponsiveAspectRatioConversion');
    $method->invoke($this->testModel, $media, ['blog-main'], 1.0, '1x1', Fit::Crop);

    expect($this->testModel->mediaConversions)->toHaveCount(1);
});

it('does no original image IO across repeated responsive registrations', function () {
    $media = new Media;
    $media->id = 123;
    $media->disk = 'public';
    $media->custom_properties = ['width' => 1200, 'height' => 800];
    Storage::shouldReceive('disk')->never();
    $method = new ReflectionMethod($this->testModel, 'addResponsiveAspectRatioConversion');

    for ($i = 0; $i < 100; $i++) {
        $method->invoke($this->testModel, $media, ['blog-main'], 1.0, '1x1', Fit::Crop);
    }

    expect($this->testModel->mediaConversions)->toHaveCount(100);
})->group('performance');

it('decodes a legacy original only once across model instances and closes the stream', function () {
    $file = UploadedFile::fake()->image('legacy.jpg', 120, 80);
    $stream = fopen($file->getPathname(), 'rb');
    $media = new Media;
    $media->id = 123;
    $media->disk = 'public';
    $media->file_name = 'legacy.jpg';
    Storage::shouldReceive('disk')->once()->with('public')->andReturnSelf();
    Storage::shouldReceive('readStream')->once()->with('123/legacy.jpg')->andReturn($stream);

    for ($i = 0; $i < 100; $i++) {
        expect(app(MediaDimensionsService::class)->dimensions(clone $media))->toBe([120, 80]);
    }

    expect(is_resource($stream))->toBeFalse()
        ->and($media->getCustomProperty('width'))->toBeNull()
        ->and($media->exists)->toBeFalse();
})->group('performance');

it('closes corrupt image streams and caches the failure', function () {
    $stream = fopen('php://temp', 'w+b');
    fwrite($stream, 'not an image');
    rewind($stream);
    $media = new Media;
    $media->id = 123;
    $media->disk = 'public';
    $media->file_name = 'corrupt.jpg';
    Storage::shouldReceive('disk')->once()->andReturnSelf();
    Storage::shouldReceive('readStream')->once()->andReturn($stream);

    expect(app(MediaDimensionsService::class)->dimensions($media))->toBeNull()
        ->and(app(MediaDimensionsService::class)->dimensions($media))->toBeNull()
        ->and(is_resource($stream))->toBeFalse();
});

it('rejects invalid aspect ratios before reading the original', function ($ratio) {
    Storage::shouldReceive('disk')->never();
    $method = new ReflectionMethod($this->testModel, 'addResponsiveAspectRatioConversion');
    $method->invoke($this->testModel, new Media, ['blog-main'], $ratio, 'invalid', Fit::Crop);
    expect($this->testModel->mediaConversions)->toBeEmpty();
})->with([0.0, -1.0, INF, NAN]);

it('persists dimensions on direct Spatie uploads even when originals are disabled', function () {
    config(['medialibrary-extensions.store_originals' => false]);
    Storage::fake('public');
    $media = $this->testModel->addMedia(UploadedFile::fake()->image('upload.jpg', 120, 80))
        ->toMediaCollection('images', 'public');

    expect($media->fresh()->getCustomProperty('width'))->toBe(120)
        ->and($media->fresh()->getCustomProperty('height'))->toBe(80);
});

it('backfills legacy dimensions without changing unrelated properties and is repeatable', function () {
    Storage::fake('public');
    $media = $this->testModel->addMedia(UploadedFile::fake()->image('upload.jpg', 120, 80))
        ->withCustomProperties(['caption' => 'Keep me'])
        ->toMediaCollection('images', 'public');
    $media->forgetCustomProperty('width');
    $media->forgetCustomProperty('height');
    $media->save();

    $this->artisan('mle:backfill-media-dimensions')->assertSuccessful();
    $this->artisan('mle:backfill-media-dimensions')->assertSuccessful();

    expect($media->fresh()->getCustomProperty('width'))->toBe(120)
        ->and($media->fresh()->getCustomProperty('height'))->toBe(80)
        ->and($media->fresh()->getCustomProperty('caption'))->toBe('Keep me');
});

it('reports unreadable legacy images during backfill', function () {
    Storage::fake('public');
    $media = $this->testModel->addMedia(UploadedFile::fake()->image('upload.jpg', 120, 80))
        ->toMediaCollection('images', 'public');
    $media->forgetCustomProperty('width');
    $media->forgetCustomProperty('height');
    $media->save();
    Storage::disk('public')->delete($media->getPathRelativeToRoot());

    $this->artisan('mle:backfill-media-dimensions')->assertFailed();
    expect($media->fresh()->getCustomProperty('width'))->toBeNull();
});

it('memoizes failed legacy reads until the scope is reset', function () {
    $media = new Media;
    $media->id = 123;
    $media->disk = 'public';
    $media->file_name = 'missing.jpg';
    Storage::shouldReceive('disk')->twice()->with('public')->andReturnSelf();
    Storage::shouldReceive('readStream')->twice()->with('123/missing.jpg')->andReturn(false);

    for ($i = 0; $i < 100; $i++) {
        expect(app(MediaDimensionsService::class)->dimensions($media))->toBeNull();
    }
    app()->forgetScopedInstances();
    expect(app(MediaDimensionsService::class)->dimensions($media))->toBeNull();
})->group('performance');
