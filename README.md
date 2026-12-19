# Laravel Media Library Extensions

updated 2026-12-19

This package adds functionality to the Media Library package by Spatie:

- Providing a view to upload multiple media
- Providing a view to upload single media

## Requirements

This package assumes that [spatie/laravel-medialibrary is installed](https://spatie.be/docs/laravel-medialibrary/v11/installation-setup)
and its default migration has been run to create the media table.

## Installation

1) Install the package using:

```shell
  composer require mlbrgn/laravel-medialibrary-extensions
```

2) Run install command

```shell
  php artisan medialibrary-extensions:install
```

You can configure the path to the translations the Image Editor, provided by this package, uses by adding the following to your app.js (or similar).

```js
ImageEditor.translationsPath = '/js/vendor/image-editor/lang';
```

The install command will publish the needed assets (CSS, JS, and images) and the config file.

### Manual install (without using the install command)

You can also manually install by installing the @mlbrgn/laravel-medialibrary-extensions package

```shell
  npm install @mlbrgn/laravel-medialibrary-extensions
```

And publish the required assets (CSS, JS, and images)

```shell
php artisan vendor:publish --provider="Mlbrgn\MediaLibraryExtensions\Providers\MediaLibraryExtensionsServiceProvider" --tag="medialibrary-extensions-assets"
```

## Responsive image performance

Responsive conversions use the original image's `width` and `height` custom properties,
so generating URLs and srcsets does not read or decode the original. New image uploads
persist these dimensions automatically. No database migration is required.

After upgrading, backfill existing images once:

```shell
php artisan mle:backfill-media-dimensions
```

The command uses the configured Spatie media model, processes images in chunks, and
preserves existing dimensions and other custom properties. It can safely be rerun;
unreadable images are reported and cause a nonzero exit status. Until backfilled,
legacy images are decoded at most once per request/job scope (including failed reads),
without writing metadata during page rendering.

Run the deterministic performance regression tests with:

```shell
vendor/bin/pest tests/Feature/MediaDimensionsTest.php --group=performance
```

These assert zero original-image reads for 100 metadata-backed registrations and
one read for 100 legacy lookups, avoiding machine-dependent timing thresholds.

## Themes

The provided themes are:
- plain (vanilla css and js)
- bootstrap-5

## Publishing

Several assets can be published:
- config
- assets (CSS, JS, and images)
- views
- translations

to publish all package assets (including views):

```shell
php artisan vendor:publish --provider="Mlbrgn\MediaLibraryExtensions\Providers\MediaLibraryExtensionsServiceProvider"
```

to publish a single tag (group of assets):

```shell
php artisan vendor:publish --tag=medialibrary-extensions-config
php artisan vendor:publish --tag=medialibrary-extensions-views
php artisan vendor:publish --tag=medialibrary-extensions-assets
php artisan vendor:publish --tag=medialibrary-extensions-images
php artisan vendor:publish --tag=medialibrary-extensions-translations
```

## Icons

For icons to work, you will have to install a Blade UI Kit package.

The package is configured to use the [Blade Bootstrap Icons](https://github.com/davidhsianturi/blade-bootstrap-icons) by default. To display them properly install

```shell
   composer require davidhsianturi/blade-bootstrap-icons
```

You can override the icons in the published configuration file of this package and install another Blade UIKit/Blade-icons package

## Testing

This package uses [Pest PHP](https://pestphp.com/) for testing. For more information on how to write tests for this package, see the [TESTING.md](TESTING.md) guide. 

If snapshot output changes intentionally, update snapshots with:

```bash
composer test -- --update-snapshots
```
