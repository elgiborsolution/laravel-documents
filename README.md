# laravel-documents

Invoice, receipt and business document rendering for Laravel: HTML, PDF and ESC/POS thermal output, with
per-tenant branding.

- Built-in templates for the Indonesian business documents an app usually needs: invoice (faktur), receipt
  (kwitansi), quotation (penawaran harga), delivery note (surat jalan), purchase order and a 58/80 mm thermal
  receipt (struk). Labels are in Bahasa Indonesia (default) or English.
- Data goes in as typed DTOs (or arrays, validated into them). Money is bcmath strings, and the package **verifies**
  your totals (lines, subtotal, tax, total). It never computes tax rules for you.
- PDF via dompdf (bundled; remote resources, PHP and JavaScript off, chroot set) or Browsershot (optional; network
  blocked).
- Helpers: terbilang (amount in words, up to 999 triliun), IDR formatting, Indonesian dates, QRIS QR codes.
- Optional per-tenant branding table and sandboxed, tenant-editable templates (never Blade), both with an API.
- `->store()` / `->queue()` save PDFs privately through
  [laravel-attachments](https://github.com/elgiborsolution/laravel-attachments).

| Invoice (A4) | Quotation (A4) | Purchase order (A4) |
|---|---|---|
| ![Invoice](docs/screenshots/invoice.png) | ![Quotation](docs/screenshots/quotation.png) | ![Purchase order](docs/screenshots/purchase-order.png) |

| Delivery note (A4) | Kwitansi (A5 landscape) | Thermal 80 mm | Thermal 58 mm |
|---|---|---|---|
| ![Delivery note](docs/screenshots/delivery-note.png) | ![Kwitansi](docs/screenshots/receipt.png) | ![Thermal 80 mm](docs/screenshots/receipt-thermal-80.png) | ![Thermal 58 mm](docs/screenshots/receipt-thermal-58.png) |

The screenshots are rendered with dompdf from `SampleData` by `php tools/render-samples.php` (PNG with `pdftoppm`).

## Installation

```bash
composer require elgibor-solution/laravel-documents
php artisan documents:install     # publishes config/documents.php, prints the permissions and next steps
php artisan migrate               # document_brandings, document_templates (loaded from the package)
```

PHP ^8.3 (ext-bcmath, ext-dom, ext-mbstring; ext-gd for QR codes in tenant templates), Laravel 12 or 13. The service
provider and the `Documents` facade are auto-discovered. dompdf needs a writable font cache (default
`storage/fonts/documents`); it is filled once and reused by every render.

Optional:

```bash
composer require elgibor-solution/laravel-attachments   # ->store(), ->queue(), branding logos by attachment id
composer require spatie/browsershot                      # DOCUMENTS_PDF_DRIVER=browsershot (needs Node + Chromium)
php artisan vendor:publish --tag=documents-views         # edit the Blade templates (developer-controlled)
php artisan vendor:publish --tag=documents-lang          # edit the labels
```

### Usage

```php
use ElgiborSolution\Documents\Facades\Documents;

$doc = Documents::make('invoice', [
    'number' => 'INV/2026/12/0042',          // e.g. from laravel-support's Sequence::next()
    'date' => '2026-12-27',
    'due_date' => '2027-01-26',
    'customer' => ['name' => 'PT Sinar Abadi Logistik', 'address' => "Jl. ...\nJakarta", 'npwp' => '01.234.567.8-003.000'],
    'lines' => [
        ['description' => 'Implementasi', 'quantity' => '40', 'unit' => 'jam', 'unit_price' => '350000', 'amount' => '14000000.00'],
    ],
    'taxes' => [['name' => 'PPN', 'rate' => '12', 'base' => '12833333.33', 'amount' => '1540000.00']],
    'totals' => ['subtotal' => '14000000.00', 'tax_total' => '1540000.00', 'total' => '15540000.00'],
    'payment' => ['va_number' => '8808001234567890', 'va_bank' => 'BNI', 'qris' => $qrisPayload,
        'bank_accounts' => [['bank' => 'BCA', 'account_number' => '5270889123', 'account_name' => 'PT Contoh']]],
], ['paper' => 'a4', 'locale' => 'id']);

$doc->html();                        // string
$doc->pdf();                         // PDF bytes
return $doc->download();             // or ->stream(); filename from the document number: INV-2026-12-0042.pdf
$doc->store($invoice, 'invoices');   // laravel-attachments: private disk, signed URLs; returns the Attachment
$pending = $doc->queue($invoice);    // render + store in a queued job; DocumentStored carries $pending->id
$doc->shouldQueue();                 // true above queue.above_lines (100) lines: render those with ->queue()

Documents::make('receipt', $receipt, ['paper' => 'thermal-80'])->escpos(); // raw ESC/POS bytes for the printer
```

| Type | DTO | Counterparty key | Default paper |
|---|---|---|---|
| `invoice` | `InvoiceData` | `customer` (+ optional `ship_to`, `due_date`) | a4 |
| `quotation` | `QuotationData` | `customer` (+ `valid_until`) | a4 |
| `purchase-order` | `PurchaseOrderData` | `supplier` (+ optional `ship_to`, `delivery_date`) | a4 |
| `delivery-note` | `DeliveryNoteData` | `customer` (+ `ship_to`, `vehicle`, `driver`); quantities only | a4 |
| `receipt` | `ReceiptData` | `received_from`, `amount`, `purpose` (+ optional lines/totals, `tendered`/`change`) | a5 (landscape) |
| `receipt-thermal` | `ReceiptData` | same; `receipt` on thermal paper uses it too | thermal-80 |

Every type also takes `number`, `date`, `reference`, `notes`, `terms`, `payment` (`method`, `terms`, `va_number`,
`va_bank`, `qris`, `bank_accounts`, `paid_at`, `reference`), `signatures` (`label`, `name`, `title`) and `currency`
(default `IDR`). Arrays are validated with Laravel's validator (`ValidationException`, 422). You can also build the
DTOs yourself (`new InvoiceData(...)`); `make()` verifies their totals either way.

**Totals check** (`TotalsVerifier`, at `documents.money.scale`, default 2): line amount = quantity × unit price −
discount; subtotal = sum of line amounts; tax amount = base × rate / 100 when a rate is given (any rounding
direction, off by less than one unit); tax total = sum of taxes; total = subtotal − discount + shipping + tax total
(not added when `tax_inclusive`) + rounding; balance due = total − paid; change = tendered − amount; a receipt with
totals receives its total (amount = total). Every money value must be exact at the scale (`10.019` at scale 2 is
rejected, never truncated), and money is displayed at that scale. A mismatch throws `InconsistentTotalsException`
(`ApiException`, 422, code `DOCUMENTS_INCONSISTENT_TOTALS`) listing every problem. Floats are rejected: pass decimal
strings (or ints). Dates are ISO 8601 (`2026-12-27`, `2026-12-27T14:30:00+07:00`).

Helpers you can use directly: `Terbilang::make('1500000.50', rupiah: true)` → "satu juta lima ratus ribu rupiah
lima puluh sen" (`locale: 'en'` for English), `Money::format('1500000')` → "Rp 1.500.000", `Dates::format('2026-12-27')`
→ "27 Desember 2026", `Qr::svg($payload)` / `Qr::dataUri($payload)`.

## Configuration

`config/documents.php` (key `documents`):

| Key | Default | Meaning |
|---|---|---|
| `locale` | `id` (`DOCUMENTS_LOCALE`) | Labels, dates and terbilang: `id` or `en`. |
| `paper.<type>` | see table above | Default paper per type: `a4`, `a5`, `thermal-58`, `thermal-80`. |
| `money.scale` / `money.currency` | `2` / `IDR` | Decimals of money values (checked and displayed); default currency. |
| `pdf.driver` | `dompdf` (`DOCUMENTS_PDF_DRIVER`) | `dompdf` or `browsershot`. |
| `pdf.font_cache` | `storage/fonts/documents` | Writable dir for dompdf font metrics and subsets. |
| `pdf.chroot` | `[]` | Extra local dirs dompdf may read (package views and published views are always allowed). |
| `branding.driver` | `config` (`DOCUMENTS_BRANDING_DRIVER`) | `config` = `branding.default` for everyone; `database` = per-tenant row, else the default. |
| `branding.default` | app name | `name`, `address`, `npwp`, `phone`, `email`, `logo` (absolute path to a PNG/JPEG), `primary_color` (`#rrggbb`), `footer`, `bank_accounts`. |
| `branding.cache_ttl` / `branding.max_logo_bytes` | `3600` / `512 KB` | Branding cache lifetime (writes invalidate it); logo size cap. |
| `templates.enabled` | `false` (`DOCUMENTS_TENANT_TEMPLATES`) | Tenant-editable templates and their API. |
| `templates.max_bytes`, `max_css_bytes`, `max_depth`, `max_iterations`, `max_output_bytes`, `max_render_ms`, `preview_per_minute` | `64 KB`, `16 KB`, `8`, `10000`, `2 MB`, `250`, `30` | Sandbox limits and the preview rate limit. |
| `templates.pdf_max_html_bytes` / `pdf_max_elements` | `200 KB` / `5000` | Largest tenant-template HTML rendered as PDF (422 above). |
| `templates.pdf_isolation`, `pdf_timeout`, `pdf_memory`, `pdf_php_binary` | `true`, `15`, `256M`, auto | Tenant-template PDFs render in a child PHP process with this time (s) and memory budget (needs `proc_open`). |
| `templates.cache_ttl` | `3600` | Lifetime of the cached active template and compiled templates. |
| `multi_tenant` | `null` = detect (`DOCUMENTS_MULTI_TENANT`) | In multi-tenant mode a user without a tenant gets 403 on the API unless they hold `permissions.central`. `null`: multi-tenant once any branding or template row belongs to a tenant; `true` / `false` force it. |
| `cache.store` | default store (`DOCUMENTS_CACHE_STORE`) | Store for branding, compiled templates and rendered PDFs. |
| `cache.pdf` / `cache.pdf_ttl` | `false` / `86400` | Cache rendered PDFs by sha256(package version + template version + data + branding version + paper + locale). Clear it after editing published views. |
| `queue.connection` / `queue.queue` | default / `default` | Where `->queue()` jobs go. |
| `queue.above_lines` | `100` | `shouldQueue()` is true above this many lines (a 500-line A4 invoice takes several seconds); `null` = never. |
| `migrations` | `true` | Load the package migrations (publish with `--tag=documents-migrations` to edit them). |
| `routes.enabled` / `prefix` / `middleware` | `true` / `api/documents` / `['api', 'auth:api']` | API routes (registered through `PackageRoutes::api()`). |
| `permissions.*` | see below | Ability names (rename them here if your app uses others). |

### Branding

`BrandingResolver` (`resolve(?string $tenant): Branding`, `forget(?string $tenant)`) decides the letterhead. The
default reads config; with `branding.driver = database` each tenant can have a row in `document_brandings`, managed
through the API. Logos are embedded as data URIs (PNG/JPEG only, sniffed from the bytes, size-capped): from the config
path, or from a laravel-attachments id that must belong to the same tenant and be scanned clean. Bind your own
resolver to take branding from elsewhere. The tenant always comes from laravel-support's `TenantResolver`; queued
work uses `runAs()` (the package's own job does). A user without a tenant manages the shared rows (tenant `''`); in
multi-tenant apps only users with `Documents.Central` may do that. The mode is detected (`multi_tenant = null`: as soon
as any branding or template row belongs to a tenant); set `true` or `false` to force it.

### Tenant-editable templates (sandboxed)

Off by default. When on, a tenant can store one active template per document type; renders for that tenant use it
instead of the built-in Blade view. The language is implemented in the package and parsed into data, never executed:

```html
<h1>{{ title | upper }} {{ number }}</h1>
<p>{{ customer.name }} · {{ date | date }}</p>
<table>
  {{#each lines as line}}
    <tr><td>{{ loop.index }}</td><td>{{ line.description }}</td><td>{{ line.amount | money }}</td></tr>
  {{/each}}
</table>
<p>{{ totals.total | money }} ({{ totals.total | terbilang }})</p>
{{#if payment.va_number}}<p>VA {{ payment.va_number }}</p>{{else}}<p>Transfer</p>{{/if}}
{{#if qris}}<img src="{{ qris }}" width="120">{{/if}}
<img src="{{ branding.logo }}" height="48">
```

- Grammar: `{{ path }}`, `{{ path | money | date | terbilang | upper }}`, `{{#each list as item}}…{{/each}}` (with
  `loop.index`, `loop.first`, `loop.last`), `{{#if path}}…{{else}}…{{/if}}` and `{{#if not path}}`. Anything else
  between `{{ }}` is a syntax error. There is no PHP, no Blade, no function or method call, and values are read from
  plain arrays only.
- The context is the document's fields (`number`, `customer`, `lines`, `totals`, `payment`, …) plus `branding`,
  `labels`, `title` and `qris` (the QRIS payload as a PNG QR data URI).
- Every value is HTML-escaped. The rendered HTML then goes through an allow-list sanitizer (symfony/html-sanitizer):
  layout and text elements only, no scripts, event handlers, `<style>`/`<link>`, forms or frames; images only as
  PNG/JPEG/GIF data URIs; links only `https:`, `mailto:`, `tel:`. Tenant CSS is a separate field, rejected if it holds
  `@import`, `url()` other than data images, `image-set()`, expressions or HTML. Placeholders are not allowed inside
  `style` attributes (use classes and `{{#if}}`).
- Saving or previewing a template that the sanitizer would change is rejected with a 422 that says why. Size, nesting,
  loop iterations, output size and render time are limited (`templates.*`).
- As PDF, a tenant template's HTML is limited in size and element count, and dompdf runs in a child PHP process with a
  wall-clock and memory budget (`templates.pdf_*`); over budget is a 422. Previews return HTML unless `format=pdf`.
- Compiled templates are cached by the sha256 of their body.

## Routes

Machine-readable spec: [`docs/openapi.json`](docs/openapi.json) (OpenAPI 3.1, generated by `composer openapi`; each
operation lists its required permission in `x-permission`). Paths use the default prefix `api/documents`; the template
routes exist only when `templates.enabled` is true. Every route is tenant-scoped through `TenantResolver`: another
tenant's template id is a 404, and naming a tenant you do not belong to (`X-Tenant`) is a 403.

| Method | URI | Permission | Purpose |
|---|---|---|---|
| GET | `branding` | `Documents.Brandings.View` | The current tenant's branding (404 when it uses the config default). |
| PUT | `branding` | `Documents.Brandings.Edit` | Create or replace it (201 / 200). |
| DELETE | `branding` | `Documents.Brandings.Edit` | Remove it (204). |
| GET | `templates` | `Documents.Templates.View` | List (paginated, no bodies; `?type=`). |
| POST | `templates` | `Documents.Templates.Edit` | Create (422 on grammar or sanitizer findings). |
| GET / PUT / DELETE | `templates/{id}` | `View` / `Edit` / `Edit` | Show (with body) / update / delete. |
| POST | `templates/{id}/preview` | `Documents.Templates.Preview` | Render with sample data or `data`: `{html}`, or PDF with `format=pdf` (budgeted). Rate-limited. |
| POST | `templates/preview` | `Documents.Templates.Preview` | Same for an unsaved `type` + `body` + `css`. Rate-limited. |

Responses: with `ELGIBOR_RESPONSE_ENVELOPE=false` (default) bodies are `{"data": …}` (lists: Laravel's paginator
JSON) and errors use Laravel's rendering. With `ELGIBOR_RESPONSE_ENVELOPE=true` they use the envelope
`{status, message, data, errors}` (lists with `meta`). PDF previews are `application/pdf` with
`Content-Security-Policy: sandbox` and `X-Content-Type-Options: nosniff`.

## Permissions

| Permission (config key) | Allows |
|---|---|
| `Documents.Brandings.View` (`brandings_view`) | Read the tenant's branding. |
| `Documents.Brandings.Edit` (`brandings_edit`) | Create, replace and delete the tenant's branding. |
| `Documents.Templates.View` (`templates_view`) | List and read the tenant's templates. |
| `Documents.Templates.Edit` (`templates_edit`) | Create, update, activate and delete the tenant's templates. |
| `Documents.Templates.Preview` (`templates_preview`) | Render previews of templates. |
| `Documents.Central` (`central`) | In multi-tenant mode: lets a user without a tenant manage the shared branding and templates. |

```bash
php artisan authentication:sync-permissions Documents.Brandings.View Documents.Brandings.Edit \
    Documents.Templates.View Documents.Templates.Edit Documents.Templates.Preview
```

Rendering through the PHP API (`Documents::make`) checks no permission: authorize your own routes that show or
download documents.

## Events

| Event | When | Payload |
|---|---|---|
| `Events\DocumentStored` | A `->queue()` job stored the PDF | `pendingId`, `template`, `number`, `tenantId`, `attachment` |
| `Events\DocumentFailed` | A `->queue()` job failed after its last try | `pendingId`, `template`, `number`, `tenantId`, `error` (exception class only) |

## Security

- dompdf runs with `isRemoteEnabled=false`, `isPhpEnabled=false`, `isJavascriptEnabled=false`, allowed protocols
  `data://` and chroot-checked `file://` only, and a chroot of the package resources, the published views dir, the
  font cache and `pdf.chroot`. Logos and QR codes are data URIs, so nothing is fetched while rendering.
- Browsershot (optional, 5.5 or later) runs with JavaScript disabled; it serves the HTML as the page itself and aborts
  every other `file:` request, and requests with a network scheme are aborted too, so only the page and inline data
  URIs load.
- Tenant-template PDFs are size- and element-capped and rendered in a child process with a time and memory budget.
- Built-in and published templates are developer Blade; document values are escaped there by Blade. Tenants never
  get Blade: only the sandboxed language above.
- ESC/POS output reduces every value to printable ASCII, so document data cannot inject printer commands.
- Nothing from a request reaches a filesystem path: logos come from config paths or attachment ids checked for tenant
  and scan status; download names are derived from the document number and reduced to `[A-Za-z0-9._-]`.

## Performance

Measured with `composer bench` (`tests/Performance`, 30 timed runs after one warm-up) on an Intel Xeon Gold 6138 @
2.0 GHz (2 vCPU), PHP 8.4.25 CLI in a container, Laravel 13, sample data from `SampleData`:

| Case | p50 | p95 | Target |
|---|---|---|---|
| HTML, invoice (Blade) | 7.8 ms | 15.9 ms | < 20 ms |
| HTML, tenant template (sandbox + sanitizer) | 0.6 ms | 1.1 ms | < 20 ms |
| PDF, 1-page A4 invoice (dompdf) | 123 ms | 144 ms | < 400 ms |
| PDF, 1-page A4 tenant template (dompdf in the budgeted child process) | 110 ms | 156 ms | < 400 ms |
| PDF, thermal-80 receipt (dompdf) | 46 ms | 57 ms | < 100 ms |
| ESC/POS, thermal-80 receipt | 3.3 ms | 4.8 ms | < 100 ms |

The host was shared with other jobs (load average about 1.3 on 2 vCPU during the run), so these are upper bounds. On
GitHub Actions (`ubuntu-latest`, PHP 8.4.29, CI `checks` cell) the same cases measured 2.8 / 0.2 / 52 / 62 / 17 / 1.6 ms
(p50). A first render in a fresh process with an empty font cache (view compilation, font metrics, QR) took 260-300 ms for
the A4 invoice. How it stays fast:

- The built-in templates use the PDF core font Helvetica (no font file to embed). Custom TTF fonts in published views
  are subsetted (`isFontSubsettingEnabled`) and their metrics cached in `pdf.font_cache`.
- Thermal receipts are laid out once on a long page, then the page is cropped to the content (no second render).
- Branding (with the logo data URI) is cached per tenant; the active tenant template is cached per tenant and type, and
  its compiled AST by the body's sha256. A warm render runs no database query (tested); a cold branding lookup is one
  indexed query.
- Optional PDF cache (`cache.pdf`) keyed on package version, template version, data, branding version, paper and locale.
- `->queue()` moves rendering and storage off the request; use it above `queue.above_lines` lines (`shouldQueue()`).
- A tenant-template PDF also pays for starting the child PHP process (about 10 ms on CI) on top of the dompdf time.

## Testing

```php
use ElgiborSolution\Documents\Data\InvoiceData;
use ElgiborSolution\Documents\Testing\DocumentsFake;

public function test_invoice_pdf_is_sent(): void
{
    $fake = DocumentsFake::fake();          // only in APP_ENV=testing

    $this->post('/orders/42/invoice')->assertOk();

    $fake->assertRendered('invoice', fn (InvoiceData $d) => $d->number === 'INV/2026/12/0042');
    $fake->assertRenderedCount(1);
}
```

The fake still validates the data and verifies totals (so broken documents fail your tests), but `pdf()` returns the
stub `DocumentsFake::PDF` and nothing is rendered. `SampleData::for('invoice')` gives a consistent document for your
own tests. Package tests: `composer test`; timings: `composer bench`.

## Upgrading

First release (1.0.0). See [UPGRADE.md](UPGRADE.md) for future major versions.

## Libraries

| Library | Why |
|---|---|
| [dompdf/dompdf](https://github.com/dompdf/dompdf) 3.1.6+ | Pure-PHP PDF engine already used by report-builder; used directly (not the Laravel wrapper) to control every security option. |
| [chillerlan/php-qrcode](https://github.com/chillerlan/php-qrcode) 5.x | Maintained, dependency-free QR encoder with SVG and PNG output. |
| [symfony/html-sanitizer](https://github.com/symfony/html-sanitizer) 7.4+/8 | Maintained allow-list sanitizer for tenant template output. |
| [symfony/process](https://github.com/symfony/process) 7.2+/8 | Runs tenant-template PDFs in a child PHP process with a timeout (already installed with Laravel). |

ESC/POS is written by the package (a few documented commands); `mike42/escpos-php` was not used because it is no
longer maintained.

## License

Apache-2.0. See [LICENSE](LICENSE).
