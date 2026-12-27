<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Console;

use ElgiborSolution\Support\Console\InstallsPackage;
use Illuminate\Console\Command;

class InstallCommand extends Command
{
    use InstallsPackage;

    protected $signature = 'documents:install {--force : Overwrite already published files}';

    protected $description = 'Publish the documents config and print the next setup steps.';

    public function handle(): int
    {
        // Migrations stay loaded from the package (documents.migrations); views only when you want to edit them.
        $this->publishTags(['documents-config']);
        $this->permissionsHint('documents');
        $this->nextSteps([
            'php artisan migrate (document_brandings, document_templates; loaded from the package)',
            'Set your letterhead in config/documents.php (branding.default) or DOCUMENTS_BRANDING_DRIVER=database for per-tenant branding',
            'Optional: php artisan vendor:publish --tag=documents-views to edit the Blade templates',
            'Optional: composer require elgibor-solution/laravel-attachments for ->store() / ->queue()',
            'Make storage/fonts/documents writable (dompdf font cache, built once)',
        ]);

        return self::SUCCESS;
    }
}
