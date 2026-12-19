<?php

/** @noinspection PhpMultipleClassDeclarationsInspection */

namespace Mlbrgn\MediaLibraryExtensions\Providers;

use BladeUI\Icons\Factory;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Mlbrgn\MediaLibraryExtensions\Authorization\DefaultMediaActionsAuthorizer;
use Mlbrgn\MediaLibraryExtensions\Console\Commands\BackfillMediaDimensions;
use Mlbrgn\MediaLibraryExtensions\Console\Commands\InstallMediaLibraryExtensions;
use Mlbrgn\MediaLibraryExtensions\Console\Commands\RemoveExpiredTemporaryUploads;
use Mlbrgn\MediaLibraryExtensions\Console\Commands\ResetMediaLibraryExtensions;
use Mlbrgn\MediaLibraryExtensions\Console\Commands\SetupDemoCommand;
use Mlbrgn\MediaLibraryExtensions\Console\Commands\ToggleRepository;
use Mlbrgn\MediaLibraryExtensions\Http\Middleware\MlbrgnClientTokenMiddleware;
use Mlbrgn\MediaLibraryExtensions\Interfaces\MediaActionsAuthorizer;
use Mlbrgn\MediaLibraryExtensions\Interfaces\YouTubeThumbnailDownloader;
use Mlbrgn\MediaLibraryExtensions\Services\DefaultYouTubeThumbnailDownloader;
use Mlbrgn\MediaLibraryExtensions\Services\MediaDimensionsService;
use Mlbrgn\MediaLibraryExtensions\Support\MediaUploadContext;
use Mlbrgn\MediaLibraryExtensions\Support\PackageInfrastructure;
use Mlbrgn\MediaLibraryExtensions\View\Components\Audio;
use Mlbrgn\MediaLibraryExtensions\View\Components\CollectionImage;
use Mlbrgn\MediaLibraryExtensions\View\Components\Document;
use Mlbrgn\MediaLibraryExtensions\View\Components\ImageEditorModal;
use Mlbrgn\MediaLibraryExtensions\View\Components\Lab\LabPreview;
use Mlbrgn\MediaLibraryExtensions\View\Components\Lab\LabPreviewBase;
use Mlbrgn\MediaLibraryExtensions\View\Components\Lab\LabPreviewOriginal;
use Mlbrgn\MediaLibraryExtensions\View\Components\Lab\LabPreviews;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaCarousel;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaFirstAvailable;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaGallery;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaLab;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaManager;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaManagerMultiple;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaManagerSingle;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaManagerTinymce;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaModal;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaResponsive;
use Mlbrgn\MediaLibraryExtensions\View\Components\MediaViewer;
use Mlbrgn\MediaLibraryExtensions\View\Components\Partials\DestroyForm;
use Mlbrgn\MediaLibraryExtensions\View\Components\Partials\ImageEditorForm;
use Mlbrgn\MediaLibraryExtensions\View\Components\Partials\MediaRestoreForm;
use Mlbrgn\MediaLibraryExtensions\View\Components\Partials\SetAsFirstForm;
use Mlbrgn\MediaLibraryExtensions\View\Components\Partials\Spinner;
use Mlbrgn\MediaLibraryExtensions\View\Components\Partials\Status;
use Mlbrgn\MediaLibraryExtensions\View\Components\Partials\StatusArea;
use Mlbrgn\MediaLibraryExtensions\View\Components\Partials\UploadForm;
use Mlbrgn\MediaLibraryExtensions\View\Components\Partials\YouTubeUploadForm;
use Mlbrgn\MediaLibraryExtensions\View\Components\Preview\MediaPreviewGrid;
use Mlbrgn\MediaLibraryExtensions\View\Components\Preview\MediaPreviewItem;
use Mlbrgn\MediaLibraryExtensions\View\Components\Preview\MediaPreviewItemEmpty;
use Mlbrgn\MediaLibraryExtensions\View\Components\Preview\MediaPreviewMenu;
use Mlbrgn\MediaLibraryExtensions\View\Components\Preview\MediaPreviews;
use Mlbrgn\MediaLibraryExtensions\View\Components\Shared\Assets;
use Mlbrgn\MediaLibraryExtensions\View\Components\Shared\ConditionalForm;
use Mlbrgn\MediaLibraryExtensions\View\Components\Shared\Debug;
use Mlbrgn\MediaLibraryExtensions\View\Components\Shared\DebugButton;
use Mlbrgn\MediaLibraryExtensions\View\Components\Shared\Icon;
use Mlbrgn\MediaLibraryExtensions\View\Components\Shared\LocalPackageIcon;
use Mlbrgn\MediaLibraryExtensions\View\Components\Shared\MediaPreviewContainer;
use Mlbrgn\MediaLibraryExtensions\View\Components\Video;
use Mlbrgn\MediaLibraryExtensions\View\Components\VideoYouTube;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Service provider for the Media Library Extensions package.
 *
 * This provider handles the registration of views, routes, translations, assets,
 * Blade directives, and Blade components required by the media library extensions.
 */
class MediaLibraryExtensionsServiceProvider extends ServiceProvider
{
    //    private string $vendor = 'mlbrgn';

    private string $packageName = 'laravel-medialibrary-extensions';

    private string $packageNameShort = 'mle';

    private string $vendor = 'mlbrgn';

    protected function namespace(): string
    {
        return config('medialibrary-extensions.namespace', 'medialibrary-extensions');
    }

    // register executes before boot
    public function register(): void
    {
        parent::register();

        $this->app->scoped(MediaDimensionsService::class);

        $this->mergeConfigFrom(__DIR__.'/../../config/media-library-extensions.php', 'medialibrary-extensions');

        // Register package-specific event provider
        $this->app->register(MediaLibraryExtensionsEventServiceProvider::class);

        $this->app->bind(
            YouTubeThumbnailDownloader::class,
            DefaultYouTubeThumbnailDownloader::class
        );

        // singleton to remember media upload context (used by InteractsWithMediaExtended to promote temporary uploads to permanent)
        $this->app->singleton(MediaUploadContext::class);

        $this->app->singleton(
            MediaActionsAuthorizer::class,
            DefaultMediaActionsAuthorizer::class,
        );
        $this->setupDisks();

        if (config('medialibrary-extensions.demo_pages_enabled')) {
            PackageInfrastructure::register('demo');
        }
    }

    public function boot(): void
    {

        if (! Schema::hasTable('media')) {
            Log::warning('MediaLibraryExtensionsServiceProvider - ['.$this->packageName.'] The "media" table is missing. Did you run the Spatie Media Library migration?');
        }

        // This tells Laravel where to find Blade view files (components are registered separately)
        $this->loadViewsFrom(__DIR__.'/../../resources/views', $this->namespace());

        // This tells Laravel where to find the route files
        $this->loadRoutesFrom(__DIR__.'/../../routes/web.php');

        // This tells Laravel where to find migration files
        $this->loadMigrationsFrom(__DIR__.'/../../database/migrations');

        // Register Middleware
        $router = $this->app['router'];
        $router->pushMiddlewareToGroup('web', MlbrgnClientTokenMiddleware::class);

        // This tells Laravel where to find the translation files
        $this->loadTranslationsFrom(__DIR__.'/../../lang', $this->namespace());

        if ($this->app->runningInConsole()) {

            $this->commands([
                BackfillMediaDimensions::class,
                ResetMediaLibraryExtensions::class,
                InstallMediaLibraryExtensions::class,
                ToggleRepository::class,
                RemoveExpiredTemporaryUploads::class,
                SetupDemoCommand::class,
            ]);

            // NOTE: not yet implemented
            //            $this->optimizes(
            //                optimize: 'package:optimize',
            //                clear: 'package:clear-optimizations',
            //            );

            $this->publishes([
                __DIR__.'/../../config/media-library-extensions.php' => config_path('medialibrary-extensions.php'),
            ], $this->namespace().'-config');

            // Prevent publishing assets/views/etc. inside the mlbrgn-laravel-packages development app
            // to avoid duplicates and ensure we always use the package's own resources.
            if (! str_ends_with(base_path(), 'mlbrgn-laravel-packages')) {
                $this->publishes([
                    __DIR__.'/../../resources/views' => resource_path('views/vendor/'.$this->namespace()),
                ], $this->namespace().'-views');

                // Publish built assets to the configured public asset path so
                // HTTP requests to /vendor/mlbrgn/laravel-medialibrary-extensions/... resolve.
                $assetBase = trim(config('medialibrary-extensions.asset_path', 'vendor/'.$this->vendor.'/'.$this->packageName), '/');

                $this->publishes([
                    __DIR__.'/../../dist/css' => public_path($assetBase.'/css'),
                    __DIR__.'/../../dist/js' => public_path($assetBase.'/js'),
                    __DIR__.'/../../resources/images' => public_path($assetBase.'/images'),
                ], $this->namespace().'-assets');

                $this->publishes([
                    __DIR__.'/../../lang' => $this->app->langPath('vendor/'.$this->namespace()),

                ], $this->namespace().'-translations');

                // also keep the separate images tag for backward compatibility
                $this->publishes([
                    __DIR__.'/../../resources/images' => public_path($assetBase.'/images'),
                ], $this->namespace().'-images');
            }

        }

        // register and expose blade component views and classes
        Blade::component($this->packageNameShort.'-media-manager', MediaManager::class);
        Blade::component($this->packageNameShort.'-media-lab', MediaLab::class);
        Blade::component($this->packageNameShort.'-media-manager-single', MediaManagerSingle::class);
        Blade::component($this->packageNameShort.'-media-manager-multiple', MediaManagerMultiple::class);
        Blade::component($this->packageNameShort.'-media-manager-tinymce', MediaManagerTinymce::class);
        Blade::component($this->packageNameShort.'-media-modal', MediaModal::class);
        Blade::component($this->packageNameShort.'-media-gallery', MediaGallery::class);
        Blade::component($this->packageNameShort.'-media-viewer', MediaViewer::class);
        Blade::component($this->packageNameShort.'-media-responsive', MediaResponsive::class);
        Blade::component($this->packageNameShort.'-collection-image', CollectionImage::class);
        Blade::component($this->packageNameShort.'-video-youtube', VideoYouTube::class);
        Blade::component($this->packageNameShort.'-first-available', MediaFirstAvailable::class);
        Blade::component($this->packageNameShort.'-document', Document::class);
        Blade::component($this->packageNameShort.'-audio', Audio::class);
        Blade::component($this->packageNameShort.'-video', Video::class);
        Blade::component($this->packageNameShort.'-media-carousel', MediaCarousel::class);
        Blade::component($this->packageNameShort.'-image-editor-modal', ImageEditorModal::class);

        // preview subdirectory
        Blade::component($this->packageNameShort.'-media-preview-grid', MediaPreviewGrid::class);
        Blade::component($this->packageNameShort.'-media-previews', MediaPreviews::class);
        Blade::component($this->packageNameShort.'-media-preview-item', MediaPreviewItem::class);
        Blade::component($this->packageNameShort.'-media-preview-menu', MediaPreviewMenu::class);
        Blade::component($this->packageNameShort.'-media-preview-item-empty', MediaPreviewItemEmpty::class);
        Blade::component($this->packageNameShort.'-media-preview-item', MediaPreviewItem::class);

        // lab
        Blade::component($this->packageNameShort.'-lab-previews', LabPreviews::class);
        Blade::component($this->packageNameShort.'-lab-preview', LabPreview::class);
        Blade::component($this->packageNameShort.'-lab-preview-base', LabPreviewBase::class);
        Blade::component($this->packageNameShort.'-lab-preview-original', LabPreviewOriginal::class);

        // shared partials shared component views and classes for internal use
        Blade::component($this->packageNameShort.'-shared-debug', Debug::class);
        Blade::component($this->packageNameShort.'-shared-icon', Icon::class);
        Blade::component($this->packageNameShort.'-shared-assets', Assets::class);
        Blade::component($this->packageNameShort.'-shared-media-preview-container', MediaPreviewContainer::class);
        Blade::component($this->packageNameShort.'-shared-local-package-icon', LocalPackageIcon::class);
        Blade::component($this->packageNameShort.'-shared-debug-button', DebugButton::class);
        Blade::component($this->packageNameShort.'-shared-conditional-form', ConditionalForm::class);

        // partial component views and classes for internal use
        Blade::component($this->packageNameShort.'-partial-upload-form', UploadForm::class);
        Blade::component($this->packageNameShort.'-partial-image-editor-form', ImageEditorForm::class);
        Blade::component($this->packageNameShort.'-partial-youtube-upload-form', YouTubeUploadForm::class);
        Blade::component($this->packageNameShort.'-partial-media-restore-form', MediaRestoreForm::class);
        Blade::component($this->packageNameShort.'-partial-destroy-form', DestroyForm::class);
        Blade::component($this->packageNameShort.'-partial-set-as-first-form', SetAsFirstForm::class);
        Blade::component($this->packageNameShort.'-partial-status-area', StatusArea::class);
        Blade::component($this->packageNameShort.'-partial-status', Status::class);
        Blade::component($this->packageNameShort.'-partial-spinner', Spinner::class);

        $this->addToAbout();

        // Merge your overrides
        $this->overrideFormComponentsConfig();

        $this->registerCleanupScheduler();
        $this->checkBladeUIKitIconSet();
        $this->registerBladeDirectives();
    }

    protected function registerBladeDirectives(): void
    {
        Blade::directive('mleFormIsolation', function () {
            return '<?php if(isset($getConfig) && $getConfig("useXhr")): ?> form="<?php echo e($isolationFormId); ?>" <?php endif; ?>';
        });
    }

    //    protected function registerDemoDatabaseConnections(): void
    //    {
    //        config()->set(
    //            'database.connections.'.PackageInfrastructure::connection(),
    //            PackageInfrastructure::connectionConfig(
    //                PackageInfrastructure::databasePath($this->packageNameShort)
    //            )
    //        );
    //
    //        config()->set(
    //            'database.connections.'.PackageInfrastructure::hostConnection(),
    //            PackageInfrastructure::connectionConfig(
    //                PackageInfrastructure::databasePath($this->packageNameShort, true)
    //            )
    //        );
    //    }

    public function setupDisks(): void
    {
        $disksToRegister = [];

        // Temporary disk is always required
        $disksToRegister[
            config('medialibrary-extensions.media_disks.temporary')
        ] = config('medialibrary-extensions.disks.media_temporary');

        // Originals only when enabled
        if (config('medialibrary-extensions.store_originals', true)) {
            $disksToRegister[
                config('medialibrary-extensions.media_disks.originals')
            ] = config('medialibrary-extensions.disks.media_originals');
        }

        // Demo disk only for demo pages
        //        if (config('medialibrary-extensions.demo_pages_enabled')) {
        //            config()->set(
        //                'filesystems.disks.'.PackageInfrastructure::disk(),
        //                PackageInfrastructure::diskConfig($this->packageNameShort)
        //            );
        //        }

        // Register each one only if not already defined by the host app
        foreach ($disksToRegister as $name => $diskConfig) {
            config()->set(
                "filesystems.disks.$name",
                array_replace(
                    $diskConfig,
                    config("filesystems.disks.$name", [])
                )
            );
        }
    }

    protected function addToAbout(): void
    {
        AboutCommand::add($this->packageName, function () {
            $composer = json_decode(file_get_contents(__DIR__.'/../../composer.json'), true);

            return [
                'Version' => $composer['version'] ?? 'unknown',
            ];
        });
    }

    protected function overrideFormComponentsConfig(): void
    {
        $extraScripts = config('form-components.html_editor_tinymce_global_config.extra_scripts', []);
        $extraScripts[] =
            '/'.trim(config('medialibrary-extensions.asset_path'), '/')
            .'/js/shared/tinymce-custom-file-picker.js';
        $overrides = [
            'html_editor_tinymce_global_config.file_picker_callback' => 'mleFilePicker',
            'html_editor_tinymce_global_config.extra_scripts' => $extraScripts,
        ];

        foreach ($overrides as $key => $value) {
            config()->set("form-components.$key", $value);
        }
    }

    protected function registerCleanupScheduler(): void
    {
        $config = config('medialibrary-extensions.schedule.cleanup');

        if (! ($config['enabled'] ?? false)) {
            return;
        }

        $this->app->booted(function () use ($config) {
            $schedule = $this->app->make(Schedule::class);

            $frequency = $config['frequency'] ?? 'daily';

            // Only allow a few safe values
            $allowedFrequencies = ['daily', 'everyMinute', 'hourly'];

            if (! in_array($frequency, $allowedFrequencies)) {
                throw new \InvalidArgumentException(
                    "Invalid frequency '{$frequency}' in medialibrary-extensions config. Allowed values: ".implode(', ', $allowedFrequencies)
                );
            }

            $event = $schedule->command('medialibrary-extensions:remove-expired-temporary-uploads')
                ->$frequency()  // safe because only allowed values reach here
                ->withoutOverlapping()
                ->onOneServer();

            if (! empty($config['pingback_success'])) {
                $event->pingOnSuccess($config['pingback_success']);
            }
        });
    }

    // TODO do i want this code?
    protected function checkBladeUIKitIconSet(): void
    {
        // Skip this in tests to avoid manifest issues
        if ($this->app->runningUnitTests()) {
            config(['medialibrary-extensions.active_blade_ui_kit_icon_set' => null]);

            return;
        }

        // Ensure Blade UI Kit is installed
        if (! class_exists(Factory::class)) {
            throw new RuntimeException(
                'The "blade-ui-kit/blade-icons" package is required but not installed. '.
                'Please run: composer require blade-ui-kit/blade-icons'
            );
        }

        /** @var Factory $factory */
        $factory = app(Factory::class);
        $registered = array_keys($factory->all());

        $configuredNamespace = config('medialibrary-extensions.blade_ui_kit_icon_set');

        // If configured, verify namespace exists
        if ($configuredNamespace !== null) {
            if (! in_array($configuredNamespace, $registered, true)) {
                throw new RuntimeException(sprintf(
                    'Configured Blade UI Kit icon set namespace [%s] not found. Available namespaces: [%s]',
                    $configuredNamespace,
                    implode(', ', $registered) ?: 'none'
                ));
            }

            config(['medialibrary-extensions.active_blade_ui_kit_icon_set' => $configuredNamespace]);

            return;
        }

        // Auto-detect first available namespace
        if (! empty($registered)) {
            config(['medialibrary-extensions.active_blade_ui_kit_icon_set' => $registered[0]]);

            return;
        }

        // No icon set installed
        $message = <<<'MSG'
            No Blade UI Kit icon set detected.
            Install one of the following (for example):
              composer require blade-ui-kit/blade-bootstrap-icons
              composer require blade-ui-kit/blade-heroicons
            Then optionally set 'blade_ui_kit_icon_set' in your medialibrary-extensions config file.
        MSG;

        Log::error($message);
        throw new RuntimeException($message);
    }
}
