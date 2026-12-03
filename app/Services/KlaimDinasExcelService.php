<?php

namespace App\Services;

use App\Models\KlaimDinas;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class KlaimDinasExcelService
{
    /** Format akuntansi: "Rp" rata kiri, angka rata kanan */
    private const FORMAT_RP = '_("Rp"* #,##0_);_("Rp"* \(#,##0\);_("Rp"* "-"_);_(@_)';

    /** Format tanggal item: 11-Oct-23 */
    private const FORMAT_TANGGAL = 'dd-mmm-yy';

    /**
     * Generate file Excel Klaim Dinas berdasarkan data KlaimDinas
     */
    public function generate(KlaimDinas $klaim): string
    {
        $templatePath = storage_path('app/templates/Template_Klaim_SDinas.xlsx');

        if (file_exists($templatePath)) {
            $spreadsheet = IOFactory::load($templatePath);
            $sheet = $spreadsheet->getActiveSheet();

            // Bersihkan merge cells, isi contoh, dan style lama pada template mulai baris 6 ke bawah
            foreach (array_keys($sheet->getMergeCells()) as $mergeRange) {
                if (preg_match('/^[A-Z]+(\d+):/', $mergeRange, $m) && (int) $m[1] >= 6) {
                    $sheet->unmergeCells($mergeRange);
                }
            }
            $highestTemplateRow = max(60, $sheet->getHighestRow());
            for ($r = 6; $r <= $highestTemplateRow; $r++) {
                foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $col) {
                    $sheet->setCellValue($col . $r, null);
                }
            }
            $sheet->getStyle("A6:G{$highestTemplateRow}")->applyFromArray([
                'font' => [
                    'bold' => false,
                    'italic' => false,
                    'underline' => Font::UNDERLINE_NONE,
                ],
                'fill' => ['fillType' => Fill::FILL_NONE],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_NONE]],
            ]);
        } else {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Klaim Dinas');
        }

        // Logo S.L.G
        $logoSlgPath = storage_path('app/templates/logo_slg.png');
        if (file_exists($logoSlgPath)) {
            $sheet->getDrawingCollection()->exchangeArray([]);
            $drawing = new Drawing();
            $drawing->setName('Logo SLG');
            $drawing->setDescription('Logo S.L.G');
            $drawing->setPath($logoSlgPath);
            $drawing->setCoordinates('B2');
            $drawing->setOffsetX(32);
            $drawing->setOffsetY(4);
            $drawing->setResizeProportional(true);
            $drawing->setHeight(80);
            $drawing->setWorksheet($sheet);
        }

        // ===== Title & Header info (bold, rata tengah di C:E) =====
        $sheet->setCellValue('C2', 'Realisasi Klaim Dinas');
        $sheet->setCellValue('C3', $klaim->kegiatan ?: 'Kegiatan Perjalanan Dinas');

        $periodeText = 'Periode dinas: ';
        if ($klaim->periode_awal && $klaim->periode_akhir) {
            $periodeText .= Carbon::parse($klaim->periode_awal)->translatedFormat('d F Y')
                . ' - ' . Carbon::parse($klaim->periode_akhir)->translatedFormat('d F Y');
        } elseif ($klaim->periode_awal) {
            $periodeText .= Carbon::parse($klaim->periode_awal)->translatedFormat('d F Y');
        } else {
            $periodeText .= '-';
        }
        $sheet->setCellValue('C4', $periodeText);

        foreach (['C2:E2', 'C3:E3', 'C4:E4'] as $range) {
            $this->safeMerge($sheet, $range);
        }
        $sheet->getStyle('C2:E4')->applyFromArray([
            'font' => ['bold' => true],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        // ===== Header Tabel (baris 5): abu-abu, bold, rata tengah =====
        $sheet->setCellValue('B5', 'Tanggal');
        $sheet->setCellValue('C5', 'Rincian Biaya');
        $sheet->setCellValue('E5', 'Nominal');
        $this->safeMerge($sheet, 'C5:D5');

        $sheet->getStyle('B5:E5')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'D9D9D9'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        // ===== Item Rincian Biaya mulai baris 6 =====
        $items = $klaim->items;
        $startRow = 6;
        $currentRow = $startRow;

        if ($items->count() > 0) {
            foreach ($items as $index => $item) {
                $currentRow = $startRow + $index;

                // Tanggal sebagai nilai tanggal Excel asli, tampil 11-Oct-23
                if ($item->tanggal) {
                    $sheet->setCellValue('B' . $currentRow, ExcelDate::PHPToExcel(Carbon::parse($item->tanggal)));
                    $sheet->getStyle('B' . $currentRow)->getNumberFormat()->setFormatCode(self::FORMAT_TANGGAL);
                } else {
                    $sheet->setCellValue('B' . $currentRow, '-');
                }
                $sheet->getStyle('B' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                $sheet->setCellValue('C' . $currentRow, $item->rincian_biaya);
                $sheet->mergeCells("C{$currentRow}:D{$currentRow}");
                $sheet->getStyle("C{$currentRow}:D{$currentRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

                $sheet->setCellValue('E' . $currentRow, (float) $item->nominal);
                $sheet->getStyle('E' . $currentRow)->getNumberFormat()->setFormatCode(self::FORMAT_RP);
            }
        } else {
            $sheet->setCellValue('B6', '-');
            $sheet->getStyle('B6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->setCellValue('C6', 'Tidak ada rincian biaya');
            $sheet->mergeCells('C6:D6');
            $sheet->setCellValue('E6', 0);
            $sheet->getStyle('E6')->getNumberFormat()->setFormatCode(self::FORMAT_RP);
            $currentRow = 6;
        }

        $endItemRow = $currentRow;

        // ===== Ringkasan Total (label rata tengah, hanya "Total Sisa Kurang" bold) =====
        $totalRow = $endItemRow + 1;
        $caRow = $totalRow + 1;
        $sisaRow = $caRow + 1;

        $sheet->setCellValue('B' . $totalRow, 'Total Realisasi Biaya');
        $sheet->mergeCells("B{$totalRow}:D{$totalRow}");
        $sheet->setCellValue('E' . $totalRow, "=SUM(E{$startRow}:E{$endItemRow})");

        $sheet->setCellValue('B' . $caRow, 'Cash Advance');
        $sheet->mergeCells("B{$caRow}:D{$caRow}");
        $sheet->setCellValue('E' . $caRow, (float) $klaim->cash_advance);

        $sheet->setCellValue('B' . $sisaRow, 'Total Sisa Kurang');
        $sheet->mergeCells("B{$sisaRow}:D{$sisaRow}");
        $sheet->setCellValue('E' . $sisaRow, "=E{$totalRow}-E{$caRow}");

        $sheet->getStyle("E{$totalRow}:E{$sisaRow}")->getNumberFormat()->setFormatCode(self::FORMAT_RP);
        $sheet->getStyle("B{$totalRow}:D{$sisaRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$sisaRow}:E{$sisaRow}")->getFont()->setBold(true);

        // Border seluruh tabel
        $sheet->getStyle("B5:E{$sisaRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle("B5:E{$sisaRow}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);

        // ===== Tanggal & Tanda Tangan =====
        $dateRow = $sisaRow + 2;
        $labelRow = $dateRow + 1;
        $signSpace = $labelRow + 5;
        $titleRow = $signSpace + 1;
        $codeRow = $titleRow + 1;
        $transferStart = $codeRow + 2;

        $tglPengajuanStr = Carbon::parse($klaim->tanggal_pengajuan ?: now())->translatedFormat('d F Y');
        $kotaTgl = ($klaim->kota_penandatangan ?: 'Jakarta') . ', ' . $tglPengajuanStr;
        $sheet->setCellValue('B' . $dateRow, $kotaTgl);
        $sheet->getStyle('B' . $dateRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        // Label tanda tangan
        $sheet->setCellValue('B' . $labelRow, 'Dibuat oleh,');
        $sheet->setCellValue('D' . $labelRow, 'Disetujui oleh,');

        // Pemohon
        $sheet->setCellValue('B' . $signSpace, $klaim->nama_lengkap);
        $sheet->setCellValue('B' . $titleRow, $klaim->jabatan ?: ($klaim->divisi ?: 'Pegawai'));

        // HRD
        $pemeriksaNama = trim($klaim->diperiksa_oleh_nama ?: \App\Models\Setting::getValue('dinas_ttd_hrd_nama', 'Jupiter'));
        $pemeriksaJabatan = $klaim->diperiksa_oleh_jabatan ?: \App\Models\Setting::getValue('dinas_ttd_hrd_jabatan', 'Head Of IAD & HRD');
        $sheet->setCellValue('D' . $signSpace, $pemeriksaNama);
        $sheet->setCellValue('D' . $titleRow, $pemeriksaJabatan);

        // Rata tengah untuk kolom B dan D
        $sheet->getStyle("B{$labelRow}:B{$titleRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("D{$labelRow}:D{$titleRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Nama: bold + garis bawah, jabatan: normal
        foreach (['B', 'D'] as $col) {
            $sheet->getStyle($col . $signSpace)->getFont()
                ->setBold(true)
                ->setUnderline(Font::UNDERLINE_SINGLE);
            $sheet->getStyle($col . $signSpace)->getAlignment()->setVertical(Alignment::VERTICAL_BOTTOM);
        }

        // Form code: kecil, bold, rata kanan
        $sheet->setCellValue('B' . $codeRow, 'FORMHR02/OFL/III/2022');
        $sheet->mergeCells("B{$codeRow}:E{$codeRow}");
        $sheet->getStyle("B{$codeRow}:E{$codeRow}")->applyFromArray([
            'font' => ['bold' => true, 'italic' => true, 'size' => 8],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
        ]);

        // ===== Info Rekening Transfer (kotak border B:C) =====
        $transferEnd = $transferStart + 2;

        $sheet->setCellValue('B' . $transferStart, 'Transfer ke :');
        $sheet->mergeCells("B{$transferStart}:B{$transferEnd}");
        $sheet->getStyle('B' . $transferStart)->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->setCellValue('C' . $transferStart, 'No Rek : ' . ($klaim->no_rekening ?: '-'));
        $sheet->setCellValue('C' . ($transferStart + 1), 'Bank ' . ($klaim->nama_bank ?: '-'));
        $sheet->setCellValue('C' . ($transferStart + 2), 'An. ' . ($klaim->nama_rekening ?: $klaim->nama_lengkap));
        $sheet->getStyle("C{$transferStart}:C{$transferEnd}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        $sheet->getStyle("B{$transferStart}:C{$transferEnd}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        // ===== Simpan ke file sementara =====
        $tempDir = storage_path('app/temp_excel');
        if (!file_exists($tempDir)) {
            mkdir($tempDir, 0755, true);
        }

        $safeNum = str_replace(['/', '\\'], '_', $klaim->nomor_klaim ?: 'Klaim_Dinas_' . $klaim->id);
        $filePath = $tempDir . '/' . $safeNum . '.xlsx';

        $writer = new Xlsx($spreadsheet);
        $writer->save($filePath);

        return $filePath;
    }

    /**
     * Merge hanya jika range tersebut belum ter-merge (menghindari overlap pada template)
     */
    private function safeMerge(Worksheet $sheet, string $range): void
    {
        if (!isset($sheet->getMergeCells()[$range])) {
            $sheet->mergeCells($range);
        }
    }
}