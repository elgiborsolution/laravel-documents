# Changelog

All notable changes to this package are documented here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), versioning: [SemVer](https://semver.org/).

## [1.0.0] - 2026-12-27

### Added
- `Documents::make($type, $data, ['paper' => …, 'locale' => …])` → `RenderedDocument` with `html()`, `pdf()`, `stream()`,
  `download()`, `escpos()` (thermal only), `store($model, $collection)` and `queue($model, $collection)` (laravel-attachments).
- Typed DTOs `InvoiceData`, `ReceiptData`, `QuotationData`, `DeliveryNoteData`, `PurchaseOrderData` (lines, party, totals,
  taxes, notes, payment info with VA number / QRIS payload, signatures); arrays are validated into them (422).
- Totals verification with bcmath (`TotalsVerifier`, `InconsistentTotalsException`, scale `documents.money.scale`).
- Built-in templates: invoice, receipt (kwitansi), quotation, delivery note (surat jalan), purchase order and
  receipt-thermal (58/80 mm), Indonesian and English labels; papers a4, a5, thermal-58, thermal-80.
- Hardened PDF rendering: dompdf with remote access, PHP and JavaScript off, a chroot and data-URI images only;
  optional browsershot driver with network requests blocked and JavaScript off.
- Branding: `BrandingResolver` contract, config default, optional per-tenant `document_brandings` table with API
  (`Documents.Brandings.View` / `Documents.Brandings.Edit`).
- Tenant-editable templates (off by default): sandboxed placeholder language (variables, `each`, `if`/`else`,
  `money`/`date`/`terbilang`/`upper`), allow-list HTML sanitizer, CSS filter, size and render limits, CRUD and
  preview API (`Documents.Templates.View` / `.Edit` / `.Preview`); tenant-template PDFs are size- and element-capped
  and rendered in a child PHP process with a time and memory budget; previews return HTML unless `format=pdf`.
- Multi-tenant mode (`multi_tenant`, detected by default): users without a tenant need `Documents.Central` for the
  shared branding and templates.
- `RenderedDocument::shouldQueue()` (above `queue.above_lines`, default 100 lines).
- Helpers: `Terbilang` (Indonesian up to 999 triliun, rupiah/sen, English fallback), `Money` (IDR formatting),
  `Dates` (Indonesian dates), `Qr` (QRIS QR as SVG or PNG data URI via chillerlan/php-qrcode).
- ESC/POS encoder for 58/80 mm printers (native QR command, control bytes stripped from data).
- Caching: branding per tenant, active template per tenant and type (TTL), compiled templates by body sha256,
  optional rendered-PDF cache.
- `documents:install`, `DocumentsFake`, events `DocumentStored` / `DocumentFailed`, OpenAPI spec (`docs/openapi.json`).
