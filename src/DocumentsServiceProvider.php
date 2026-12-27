<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents;

use ElgiborSolution\Documents\Attachments\AttachmentsBridge;
use ElgiborSolution\Documents\Branding\ConfigBrandingResolver;
use ElgiborSolution\Documents\Branding\DatabaseBrandingResolver;
use ElgiborSolution\Documents\Console\InstallCommand;
use ElgiborSolution\Documents\Contracts\AttachmentStore;
use ElgiborSolution\Documents\Contracts\BrandingResolver;
use ElgiborSolution\Documents\Http\Controllers\BrandingController;
use ElgiborSolution\Documents\Http\Controllers\TemplateController;
use ElgiborSolution\Documents\Rendering\HtmlRenderer;
use ElgiborSolution\Documents\Rendering\PdfRenderer;
use ElgiborSolution\Documents\Templates\Sandbox;
use ElgiborSolution\Documents\Templates\Sanitizer;
use ElgiborSolution\Documents\Templates\TemplateEngine;
use ElgiborSolution\Documents\Templates\TemplateRepository;
use ElgiborSolution\Support\Config\LegacyConfig;
use ElgiborSolution\Support\Http\PackageRoutes;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class DocumentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/documents.php', 'documents');
        LegacyConfig::installCommand('documents', 'documents:install');

        $this->app->bind(Sandbox::class);
        $this->app->singleton(Sanitizer::class);
        $this->app->singleton(TemplateEngine::class);
        $this->app->singleton(PdfRenderer::class);
        $this->app->scoped(HtmlRenderer::class);
        $this->app->scoped(TemplateRepository::class);
        $this->app->scoped(Documents::class);
        $this->app->singleton(AttachmentStore::class, AttachmentsBridge::class);
        // Scoped: memoized per request/job, so long-running workers never serve another request's branding.
        $this->app->scoped(BrandingResolver::class, fn ($app) => config('documents.branding.driver') === 'database'
            ? $app->make(DatabaseBrandingResolver::class)
            : $app->make(ConfigBrandingResolver::class));
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'documents');
        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'documents');
        if (config('documents.migrations', true)) {
            $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/documents.php' => config_path('documents.php')], 'documents-config');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/documents')], 'documents-views');
            $this->publishes([__DIR__.'/../resources/lang' => $this->app->langPath('vendor/documents')], 'documents-lang');
            $this->publishesMigrations([__DIR__.'/../database/migrations' => database_path('migrations')], 'documents-migrations');
            $this->commands([InstallCommand::class]);
        }

        $this->registerRoutes();
    }

    private function registerRoutes(): void
    {
        $p = (array) config('documents.permissions', []);
        // Previews render PDFs (CPU): always rate-limited per user, in code.
        $throttle = 'throttle:'.(int) config('documents.templates.preview_per_minute', 30).',1';
        PackageRoutes::api('documents', function () use ($p, $throttle) {
            Route::get('branding', [BrandingController::class, 'show'])->middleware('can:'.$p['brandings_view'])->name('documents.branding.show');
            Route::put('branding', [BrandingController::class, 'update'])->middleware('can:'.$p['brandings_edit'])->name('documents.branding.update');
            Route::delete('branding', [BrandingController::class, 'destroy'])->middleware('can:'.$p['brandings_edit'])->name('documents.branding.destroy');

            if (config('documents.templates.enabled')) {
                Route::get('templates', [TemplateController::class, 'index'])->middleware('can:'.$p['templates_view'])->name('documents.templates.index');
                Route::post('templates', [TemplateController::class, 'store'])->middleware('can:'.$p['templates_edit'])->name('documents.templates.store');
                Route::post('templates/preview', [TemplateController::class, 'previewSource'])->middleware(['can:'.$p['templates_preview'], $throttle])->name('documents.templates.preview-source');
                Route::get('templates/{template}', [TemplateController::class, 'show'])->whereNumber('template')->middleware('can:'.$p['templates_view'])->name('documents.templates.show');
                Route::put('templates/{template}', [TemplateController::class, 'update'])->whereNumber('template')->middleware('can:'.$p['templates_edit'])->name('documents.templates.update');
                Route::delete('templates/{template}', [TemplateController::class, 'destroy'])->whereNumber('template')->middleware('can:'.$p['templates_edit'])->name('documents.templates.destroy');
                Route::post('templates/{template}/preview', [TemplateController::class, 'preview'])->whereNumber('template')->middleware(['can:'.$p['templates_preview'], $throttle])->name('documents.templates.preview');
            }
        });
    }
}
