# elgibor-solution/laravel-documents

Business document rendering (invoice, receipt/kwitansi, quotation, delivery note, purchase order, 58/80 mm thermal
receipt) to HTML, PDF and ESC/POS, with per-tenant branding and sandboxed tenant templates.
Namespace `ElgiborSolution\Documents`. Requires `elgibor-solution/laravel-support` ^1.1.

## Install

```bash
composer require elgibor-solution/laravel-documents
php artisan documents:install && php artisan migrate
```

- Provider `DocumentsServiceProvider` and facade `Documents` are auto-discovered. Publish tags: `documents-config`,
  `documents-views`, `documents-lang`, `documents-migrations`. Migrations load from the package (`documents.migrations`).
- Optional: `elgibor-solution/laravel-attachments` (store/queue/logos), `spatie/browsershot` (PDF driver).

## Public API

| Class | Purpose |
|---|---|
| `Documents` (facade + container) | `make(string $type, DocumentData\|array $data, array{paper?: string, locale?: string} $options = []): RenderedDocument`; types `invoice`, `receipt`, `receipt-thermal`, `quotation`, `delivery-note`, `purchase-order`. Validates arrays into the DTO, verifies totals, resolves the tenant with `TenantResolver::current()`. |
| `RenderedDocument` | `html()`, `pdf()` (bytes; optional cache), `stream(?name)`, `download(?name)`, `escpos()` (thermal only), `store(Model, collection, ?name)`, `queue(Model, collection, ?name): PendingDocument`, `filename(?name)` |
| `Data\InvoiceData`, `ReceiptData`, `QuotationData`, `DeliveryNoteData`, `PurchaseOrderData` | Readonly DTOs; `::fromArray(array)` (ValidationException), `::rules()`, `toArray()`; parts `Party`, `Line`, `Tax`, `Totals`, `PaymentInfo`, `BankAccount`, `Signature` |
| `Support\TotalsVerifier` | `verify(DocumentData, ?int $scale)`; throws `Exceptions\InconsistentTotalsException` (422, `DOCUMENTS_INCONSISTENT_TOTALS`) |
| `Support\Terbilang` | `make(string\|int $amount, bool $rupiah = false, string $locale = 'id')`, max 999 triliun |
| `Support\Money` | `format()`, `amount()`, `number()`, `round()` (half away from zero), bcmath helpers; rejects floats |
| `Support\Dates`, `Support\Qr` | `Dates::format($date, $locale)`; `Qr::svg()`, `Qr::dataUri()`, `Qr::pngDataUri()` |
| `Support\SampleData` | `for($type)`: consistent sample documents (previews, tests, screenshots) |
| `Contracts\BrandingResolver` | `resolve(?string $tenant): Branding\Branding`, `forget(?string $tenant)`; `ConfigBrandingResolver` (default) / `DatabaseBrandingResolver` (`branding.driver=database`) |
| `Contracts\AttachmentStore` | `store()`, `read()`, `available()`; default `Attachments\AttachmentsBridge` (laravel-attachments, guarded by `class_exists`) |
| `Templates\Sandbox` / `Sanitizer` / `TemplateEngine` | Tenant template language (compile to AST, interpret), allow-list sanitizer + `violations()` / `cssViolations()`, cached rendering |
| `Rendering\PdfRenderer` | `render(html, Paper, landscape)`, `options()` (hardened dompdf options) |
| `Rendering\EscPos` | ESC/POS encoder (32/48 columns, native QR, ASCII-only text) |
| `Testing\DocumentsFake` | `fake()`, `assertRendered(type, ?cb)`, `assertNotRendered`, `assertRenderedCount`, `rendered()`; throws outside `testing` |
| `Events\DocumentStored`, `Events\DocumentFailed` | Outcome of `queue()` |

Routes (`documents.routes`, prefix `api/documents`, `['api', 'auth:api']` + `can:` in code; spec in
`docs/openapi.json`): `GET|PUT|DELETE branding`; when `templates.enabled`: `GET|POST templates`,
`GET|PUT|DELETE templates/{id}`, `POST templates/{id}/preview`, `POST templates/preview` (previews throttled; HTML unless `format=pdf`, tenant PDFs run in a budgeted child process, `bin/pdf-worker.php`).

## Config

`config/documents.php`: `locale`, `paper.*`, `money.{scale,currency}`, `pdf.{driver,font_cache,chroot,browsershot}`,
`branding.{driver,cache_ttl,max_logo_bytes,default}`, `templates.{enabled,max_*,preview_per_minute,cache_ttl,pdf_*}`,
`multi_tenant`, `cache.{store,pdf,pdf_ttl}`, `queue.{connection,queue,above_lines}`, `migrations`, `routes`, `permissions`.

## Permissions

`Documents.Brandings.View`, `Documents.Brandings.Edit`, `Documents.Templates.View`, `Documents.Templates.Edit`,
`Documents.Templates.Preview`, `Documents.Central` (multi-tenant shared rows) (config `documents.permissions`).

## Events

`DocumentStored`, `DocumentFailed` (queued renders only).

## Testing in apps

`DocumentsFake::fake()` keeps validation and the totals check, returns `DocumentsFake::PDF`, records renders.
Use `SampleData::for('invoice')` for consistent data. Queue tests: bind a stub `AttachmentStore`.

## Invariants (do not break)

- Tenant templates never execute PHP or Blade: the language is a parser + interpreter over plain arrays (objects are
  never traversed, no function calls); values are always escaped; output always passes `Sanitizer::clean()`; saving
  rejects anything `violations()`/`cssViolations()` flags. Tests: `tests/Unit/SandboxSecurityTest.php` (write the
  failing test first for any grammar change).
- dompdf options: remote off, PHP off, JavaScript off, protocols `data://` + chroot-checked `file://`, chroot never `/`.
  Images reach dompdf as data URIs only. Browsershot blocks network requests.
- Money: bcmath decimal strings, never float; the package verifies totals and never computes tax rules or fixes numbers.
- Tenancy only through `TenantResolver` (`current()`; jobs use `runAs()`); every branding/template query is scoped by
  `tenant_id` (`''` = no tenant). Attachment logos must match the tenant and be downloadable (clean).
- Nothing from a request reaches a filesystem path, a shell or an outbound URL.
- ESC/POS text is printable ASCII only.
- Both envelope modes: off = `{data: …}` bodies and Laravel's error rendering; on = laravel-support envelope.
- Warm renders run no query; caches are invalidated on every write (branding `forget()`, template repository `forget()`,
  template version bump).

## Working on this repo

- `composer install`, `composer test` (PHPUnit + Testbench; performance group excluded), `composer bench`
  (`tests/Performance`), `composer analyse` (PHPStan level 8, no baseline), `vendor/bin/esol-lint readme README.md`,
  `vendor/bin/esol-lint money src/Data src/Support`, `composer validate --strict`, `composer audit`.
- `composer openapi` regenerates `docs/openapi.json` (dedoc/scramble via Testbench, `tools/openapi.php`);
  `composer openapi:check` fails if it is stale (CI, PHP 8.4/Laravel 13 cell). Rerun after changing routes,
  controllers, validation rules or models.
- `php tools/render-samples.php [dir]` renders every template to PDF; README screenshots are those PDFs as PNG
  (`pdftoppm -png -r 110`, thermal `-r 200`) in `docs/screenshots/`. Look at them after any template change.
- DB tests on MySQL/PostgreSQL: `DB_CONNECTION=mysql|pgsql DB_HOST=… vendor/bin/phpunit tests/Feature/BrandingApiTest.php tests/Feature/TemplateApiTest.php` (CI `databases` job).
- CI: PHP 8.3/8.4 × Laravel 12/13; checks in the 8.4/13 cell. CHANGELOG (Keep a Changelog), SemVer, tags without prefix.
