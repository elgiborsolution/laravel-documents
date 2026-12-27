<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Support;

/**
 * Realistic sample documents: template previews (API), screenshots, tests and benchmarks.
 * Every total is consistent (PPN 12% on DPP 11/12 of the subtotal, the 2025+ Indonesian convention).
 */
final class SampleData
{
    /** @return array<string, mixed> */
    public static function for(string $type): array
    {
        return match ($type) {
            'invoice' => self::invoice(),
            'receipt' => self::receipt(),
            'receipt-thermal' => self::thermal(),
            'quotation' => self::quotation(),
            'delivery-note' => self::deliveryNote(),
            'purchase-order' => self::purchaseOrder(),
            default => throw new \InvalidArgumentException("No sample for [{$type}]."),
        };
    }

    /** @return array<string, mixed> */
    public static function customer(): array
    {
        return [
            'name' => 'PT Sinar Abadi Logistik',
            'attention' => 'Ibu Ratna Wulandari (Finance)',
            'address' => "Kawasan Industri Pulogadung Blok C No. 12\nJakarta Timur 13920",
            'phone' => '021 4682 1190',
            'email' => 'finance@sinarabadi.co.id',
            'npwp' => '01.234.567.8-003.000',
        ];
    }

    /** @return array<string, mixed> */
    public static function invoice(): array
    {
        return [
            'number' => 'INV/2026/12/0042',
            'date' => '2026-12-27',
            'due_date' => '2027-01-26',
            'reference' => 'PO-SAL/2026/118',
            'customer' => self::customer(),
            'lines' => self::serviceLines(),
            'taxes' => [['name' => 'PPN', 'rate' => '12', 'base' => '38408333.33', 'amount' => '4609000.00']],
            'totals' => ['subtotal' => '41900000.00', 'tax_total' => '4609000.00', 'total' => '46509000.00',
                'paid' => '10000000.00', 'balance_due' => '36509000.00'],
            'payment' => [
                'terms' => 'Net 30 hari',
                'va_number' => '8808 0012 3456 7890',
                'va_bank' => 'BNI',
                'qris' => '00020101021226670016COM.NOBUBANK.WWW01189360050300000879140214510254120000370303UMI51440014ID.CO.QRIS.WWW0215ID20232921353400303UMI5204581253033605405150005802ID5914ELGIBOR SOLUSI6013JAKARTA PUSAT61051034062070703A0163041D2B',
                'bank_accounts' => [['bank' => 'BCA', 'account_number' => '527 0889 123', 'account_name' => 'PT Elgibor Solusi Digital']],
            ],
            'notes' => 'Mohon cantumkan nomor faktur pada berita transfer.',
            'signatures' => [['label' => 'Hormat kami,', 'name' => 'Ma\'ruf Agung', 'title' => 'Account Manager']],
        ];
    }

    /** @return array<string, mixed> */
    public static function quotation(): array
    {
        return [
            'number' => 'QUO/2026/12/0017',
            'date' => '2026-12-20',
            'valid_until' => '2027-01-03',
            'customer' => self::customer(),
            'lines' => self::serviceLines(),
            'taxes' => [['name' => 'PPN', 'rate' => '12', 'base' => '38408333.33', 'amount' => '4609000.00']],
            'totals' => ['subtotal' => '41900000.00', 'tax_total' => '4609000.00', 'total' => '46509000.00'],
            'payment' => ['terms' => 'DP 25% saat PO, pelunasan setelah go-live'],
            'terms' => "1. Harga belum termasuk biaya perjalanan di luar Jabodetabek.\n2. Jadwal implementasi disepakati setelah PO diterima.\n3. Penawaran berlaku 14 hari sejak tanggal di atas.",
            'signatures' => [['label' => 'Hormat kami,', 'name' => 'Ma\'ruf Agung', 'title' => 'Account Manager']],
        ];
    }

    /** @return array<string, mixed> */
    public static function receipt(): array
    {
        return [
            'number' => 'KW/2026/12/0108',
            'date' => '2026-12-27',
            'received_from' => ['name' => 'PT Sinar Abadi Logistik'],
            'amount' => '10000000.00',
            'purpose' => 'Uang muka 25% atas Faktur INV/2026/12/0042 (implementasi ERP Cloud)',
            'payment' => ['method' => 'Transfer BCA', 'reference' => 'BCA-27122026-88412', 'paid_at' => '2026-12-27'],
            'signatures' => [['label' => 'Penerima,', 'name' => 'Dewi Kartika', 'title' => 'Finance']],
        ];
    }

    /** @return array<string, mixed> */
    public static function thermal(): array
    {
        return [
            'number' => 'POS-0412-000981',
            'date' => '2026-12-27 14:32',
            'received_from' => ['name' => 'Umum'],
            'lines' => [
                ['description' => 'Kopi Susu Gula Aren', 'quantity' => '2', 'unit_price' => '28000', 'amount' => '56000.00'],
                ['description' => 'Croissant Butter', 'quantity' => '1', 'unit_price' => '32000', 'amount' => '32000.00'],
                ['description' => 'Air Mineral 600 ml', 'quantity' => '2', 'unit_price' => '8000', 'amount' => '16000.00'],
                ['description' => 'Cookies Coklat (promo)', 'quantity' => '1', 'unit_price' => '15000', 'discount' => '3000', 'amount' => '12000.00'],
            ],
            'taxes' => [['name' => 'PPN', 'rate' => '11', 'base' => '104504.50', 'amount' => '11495.50']],
            'totals' => ['subtotal' => '116000.00', 'tax_total' => '11495.50', 'tax_inclusive' => true, 'total' => '116000.00'],
            'amount' => '116000.00',
            'tendered' => '150000.00',
            'change' => '34000.00',
            'payment' => ['method' => 'Tunai'],
        ];
    }

    /** @return array<string, mixed> */
    public static function deliveryNote(): array
    {
        return [
            'number' => 'SJ/2026/12/0233',
            'date' => '2026-12-27',
            'reference' => 'SO/2026/12/0090',
            'customer' => self::customer(),
            'ship_to' => ['name' => 'Gudang PT Sinar Abadi Logistik', 'attention' => 'Bapak Hendra (Kepala Gudang)',
                'address' => "Jl. Raya Cakung Cilincing Km 3 No. 8\nJakarta Utara 14130", 'phone' => '0812 8890 4471'],
            'vehicle' => 'B 9123 KXT',
            'driver' => 'Slamet Riyadi',
            'lines' => [
                ['sku' => 'PRN-T82X', 'description' => 'Printer thermal Epson TM-T82X 80 mm (USB + LAN)', 'quantity' => '5', 'unit' => 'unit'],
                ['sku' => 'PPR-8080', 'description' => 'Kertas thermal 80 x 80 mm', 'quantity' => '50', 'unit' => 'roll'],
                ['sku' => 'SCN-1950', 'description' => 'Barcode scanner Honeywell Voyager 1450g', 'quantity' => '5', 'unit' => 'unit', 'note' => 'S/N terlampir'],
                ['sku' => 'CSH-410', 'description' => 'Cash drawer 5 bill / 8 coin', 'quantity' => '5', 'unit' => 'unit'],
            ],
            'notes' => 'Barang diperiksa saat diterima. Klaim kerusakan maksimal 1x24 jam.',
        ];
    }

    /** @return array<string, mixed> */
    public static function purchaseOrder(): array
    {
        return [
            'number' => 'PO/2026/12/0057',
            'date' => '2026-12-22',
            'delivery_date' => '2027-01-05',
            'reference' => 'PR/2026/12/0031',
            'supplier' => ['name' => 'CV Mitra Teknik Mandiri', 'attention' => 'Bapak Yusuf (Sales)',
                'address' => "Jl. Mangga Dua Raya Blok B2 No. 7\nJakarta Pusat 10730", 'phone' => '021 6230 5512',
                'email' => 'sales@mitrateknik.co.id', 'npwp' => '02.765.431.2-021.000'],
            'ship_to' => ['name' => 'PT Elgibor Solusi Digital', 'address' => "Gedung Graha Niaga Lt. 9\nJl. Jend. Sudirman Kav. 58, Jakarta Selatan 12190"],
            'lines' => [
                ['sku' => 'PRN-T82X', 'description' => 'Printer thermal Epson TM-T82X 80 mm', 'quantity' => '5', 'unit' => 'unit', 'unit_price' => '2850000', 'amount' => '14250000.00'],
                ['sku' => 'SCN-1950', 'description' => 'Barcode scanner Honeywell Voyager 1450g', 'quantity' => '5', 'unit' => 'unit', 'unit_price' => '1650000', 'discount' => '250000', 'amount' => '8000000.00'],
                ['sku' => 'PPR-8080', 'description' => 'Kertas thermal 80 x 80 mm (isi 50 roll)', 'quantity' => '2', 'unit' => 'dus', 'unit_price' => '425000', 'amount' => '850000.00'],
            ],
            'taxes' => [['name' => 'PPN', 'rate' => '12', 'base' => '21175000.00', 'amount' => '2541000.00']],
            'totals' => ['subtotal' => '23100000.00', 'shipping' => '150000.00', 'tax_total' => '2541000.00', 'total' => '25791000.00'],
            'payment' => ['terms' => 'Tempo 30 hari setelah barang dan faktur pajak diterima'],
            'terms' => "Barang dikirim lengkap dengan faktur pajak dan garansi resmi.\nCantumkan nomor PO pada surat jalan dan faktur.",
            'signatures' => [
                ['label' => 'Dibuat oleh,', 'name' => 'Rina Marlina', 'title' => 'Purchasing'],
                ['label' => 'Disetujui oleh,', 'name' => 'Tommy Hendrawan', 'title' => 'Direktur'],
            ],
        ];
    }

    /** @return list<array<string, string>> */
    private static function serviceLines(): array
    {
        return [
            ['description' => 'Lisensi ERP Cloud, paket Bisnis (12 bulan)', 'quantity' => '1', 'unit' => 'paket', 'unit_price' => '18000000', 'amount' => '18000000.00', 'note' => 'Periode 1 Januari - 31 Desember 2027'],
            ['description' => 'Implementasi dan migrasi data', 'quantity' => '40', 'unit' => 'jam', 'unit_price' => '350000', 'amount' => '14000000.00'],
            ['description' => 'Pelatihan pengguna (on-site, Jakarta)', 'quantity' => '2', 'unit' => 'hari', 'unit_price' => '2500000', 'discount' => '500000', 'amount' => '4500000.00'],
            ['description' => 'Hosting VPS 4 vCPU / 8 GB RAM', 'quantity' => '12', 'unit' => 'bulan', 'unit_price' => '450000', 'amount' => '5400000.00'],
        ];
    }
}
