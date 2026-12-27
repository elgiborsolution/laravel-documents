<?php

return [

    /*
    | Locale of labels, dates and terbilang: 'id' (Bahasa Indonesia) or 'en'. Per render: ['locale' => 'en'].
    */
    'locale' => env('DOCUMENTS_LOCALE', 'id'),

    /*
    | Default paper per document type: a4, a5, thermal-58 or thermal-80. Per render: ['paper' => 'a5'].
    | A receipt rendered on thermal paper uses the receipt-thermal template.
    */
    'paper' => [
        'invoice' => 'a4',
        'receipt' => 'a5',
        'quotation' => 'a4',
        'delivery-note' => 'a4',
        'purchase-order' => 'a4',
        'receipt-thermal' => 'thermal-80',
    ],

    /*
    | Money: scale used to verify totals (lines -> subtotal -> tax -> total) and the currency shown.
    */
    'money' => [
        'scale' => 2,
        'currency' => 'IDR',
    ],

    'pdf' => [
        // dompdf (default, bundled) or browsershot (spatie/browsershot + Chromium, network blocked).
        'driver' => env('DOCUMENTS_PDF_DRIVER', 'dompdf'),
        // Writable dir for dompdf font metrics and subsets (built once, reused by every render).
        'font_cache' => env('DOCUMENTS_FONT_CACHE', storage_path('fonts/documents')),
        // Extra local dirs dompdf may read (published views are added automatically).
        'chroot' => [],
        // Browsershot only: binaries and timeout (seconds).
        'browsershot' => [
            'node_binary' => env('DOCUMENTS_NODE_BINARY'),
            'chrome_path' => env('DOCUMENTS_CHROME_PATH'),
            'timeout' => 30,
        ],
    ],

    'branding' => [
        // config: always the default below. database: per-tenant row in document_brandings, else the default.
        'driver' => env('DOCUMENTS_BRANDING_DRIVER', 'config'),
        // Seconds a resolved branding (incl. the logo data URI) stays cached; writes invalidate it.
        'cache_ttl' => 3600,
        // Largest logo accepted (bytes); PNG or JPEG only.
        'max_logo_bytes' => 512 * 1024,
        'default' => [
            'name' => env('APP_NAME', 'Laravel'),
            'address' => null,
            'npwp' => null,
            'phone' => null,
            'email' => null,
            // Absolute local path to a PNG/JPEG logo (developer-controlled), embedded as a data URI.
            'logo' => null,
            'primary_color' => '#1F3A5F',
            'footer' => null,
            // [['bank' => 'BCA', 'account_number' => '1234567890', 'account_name' => 'PT Contoh']]
            'bank_accounts' => [],
        ],
    ],

    /*
    | Tenant-editable templates (sandboxed placeholder language, never Blade). Off by default:
    | when off, the template API is not registered and only the built-in (or published) Blade views render.
    */
    'templates' => [
        'enabled' => env('DOCUMENTS_TENANT_TEMPLATES', false),
        'max_bytes' => 65536,
        'max_css_bytes' => 16384,
        'max_depth' => 8,
        'max_iterations' => 10000,
        'max_output_bytes' => 2 * 1024 * 1024,
        'max_render_ms' => 250,
        // Preview requests per user per minute (PDF rendering is CPU work).
        'preview_per_minute' => 30,
        // Seconds the active template and its compiled form stay cached; template writes invalidate the active one.
        'cache_ttl' => 3600,
        // PDF of a tenant template: largest rendered HTML and element count accepted (422 above these) ...
        'pdf_max_html_bytes' => 200 * 1024,
        'pdf_max_elements' => 5000,
        // ... and dompdf runs in a child PHP process with this wall-clock (seconds) and memory budget.
        // Needs proc_open and a PHP CLI binary (found automatically, or set pdf_php_binary).
        'pdf_isolation' => env('DOCUMENTS_PDF_ISOLATION', true),
        'pdf_timeout' => 15,
        'pdf_memory' => '256M',
        'pdf_php_binary' => env('DOCUMENTS_PHP_BINARY'),
    ],

    /*
    | Tenancy: in multi-tenant apps a user without a tenant may not read or write the shared ('' tenant) branding
    | and templates unless they hold the `central` permission below (403 otherwise). null = detect: multi-tenant
    | once any branding or template row belongs to a tenant; true / false force the mode.
    */
    'multi_tenant' => env('DOCUMENTS_MULTI_TENANT'),

    'cache' => [
        // Cache store for branding, compiled templates and rendered PDFs (null = default store).
        'store' => env('DOCUMENTS_CACHE_STORE'),
        // Cache rendered PDFs by sha256(template version + data + branding version + options).
        'pdf' => env('DOCUMENTS_CACHE_PDF', false),
        'pdf_ttl' => 86400,
    ],

    /*
    | Queued generation (->queue()): stores the PDF through laravel-attachments.
    */
    'queue' => [
        'connection' => env('DOCUMENTS_QUEUE_CONNECTION'),
        'queue' => env('DOCUMENTS_QUEUE', 'default'),
        // Documents with more lines than this should be rendered with ->queue() (RenderedDocument::shouldQueue());
        // a 500-line A4 invoice takes several seconds. null = no hint.
        'above_lines' => 100,
    ],

    // Load the package migrations (document_brandings, document_templates). Publish them with documents-migrations.
    'migrations' => true,

    'routes' => [
        'enabled' => env('DOCUMENTS_ROUTES_ENABLED', true),
        'prefix' => 'api/documents',
        'middleware' => ['api', 'auth:api'],
    ],

    'permissions' => [
        'brandings_view' => 'Documents.Brandings.View',
        'brandings_edit' => 'Documents.Brandings.Edit',
        'templates_view' => 'Documents.Templates.View',
        'templates_edit' => 'Documents.Templates.Edit',
        'templates_preview' => 'Documents.Templates.Preview',
        // Multi-tenant apps: lets a user without a tenant manage the shared ('' tenant) branding and templates.
        'central' => 'Documents.Central',
    ],
];
