<?php

namespace App\Services;

use App\Models\SuratDinas;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Tanda tangan dokumen absensi: staf HRD yang mengunduh (pengaju) dan Head of HRD.
 */
class AbsensiSignature
{
    /** @return array{pengaju: array, head: array} */
    public function signers(): array
    {
        $pengaju = Auth::user();
        $flow = app(DinasApproval::class);
        $head = $flow->signerFor('hrd', new SuratDinas());
        $divisi = $flow->divisionFor('hrd');
        $kosong = $divisi ? "(Belum ada head di divisi {$divisi})" : '(Divisi HRD belum diatur)';

        return [
            'pengaju' => $this->person('Diajukan Oleh,', $pengaju, $pengaju?->jabatan ?: 'Staff HRD'),
            'head' => $this->person('Mengetahui,', $head, 'Head of HRD', $kosong),
        ];
    }

    private function person(string $judul, ?User $user, string $jabatan, string $kosong = '-'): array
    {
        $file = $user?->ttd ? 'ttd/' . basename($user->ttd) : null;
        $path = $file && Storage::disk('public')->exists($file) ? Storage::disk('public')->path($file) : null;

        return [
            'judul' => $judul,
            'nama' => $user?->name ?? $kosong,
            'jabatan' => $jabatan,
            'path' => $path && @getimagesize($path) ? $path : null,
        ];
    }

    public function dataUri(?string $path): ?string
    {
        return $path ? 'data:' . mime_content_type($path) . ';base64,' . base64_encode(file_get_contents($path)) : null;
    }

    /** Tempel gambar tanda tangan pada sel tertentu. */
    public function draw(Worksheet $sheet, ?string $path, string $cell, int $height = 55): void
    {
        if (!$path) {
            return;
        }

        $drawing = new Drawing();
        $drawing->setPath($path);
        $drawing->setHeight($height);
        if ($drawing->getWidth() > 150) {
            $drawing->setWidth(150);
        }
        $drawing->setCoordinates($cell);
        $drawing->setOffsetX(8);
        $drawing->setOffsetY(3);
        $drawing->setWorksheet($sheet);
    }

    /** Blok tanda tangan dua kolom di bawah isi sheet. */
    public function appendTo(Worksheet $sheet): void
    {
        $signers = $this->signers();
        $top = $sheet->getHighestRow() + 3;
        $last = Coordinate::columnIndexFromString($sheet->getHighestColumn());

        // Gabungkan kolom sampai cukup lebar, supaya kolom sempit (tanggal) tetap terbaca
        $span = function (int $start) use ($sheet): int {
            $width = 0;
            for ($col = $start; $col < $start + 12; $col++) {
                $w = $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($col))->getWidth();
                $width += $w > 0 ? $w : 12;
                if ($width >= 28) {
                    return $col;
                }
            }

            return $start + 11;
        };

        $leftEnd = $span(2);
        $rightStart = max($leftEnd + 2, min($last - 2, $leftEnd + 4));
        $blocks = [
            'pengaju' => [2, $leftEnd],
            'head' => [$rightStart, $span($rightStart)],
        ];

        foreach ($blocks as $key => [$from, $to]) {
            $signer = $signers[$key];
            $a = Coordinate::stringFromColumnIndex($from);
            $b = Coordinate::stringFromColumnIndex($to);

            foreach ([0 => $signer['judul'], 1 => '', 5 => $signer['nama'], 6 => $signer['jabatan']] as $offset => $text) {
                $row = $top + $offset;
                $end = $offset === 1 ? $top + 4 : $row;
                $sheet->mergeCells("{$a}{$row}:{$b}{$end}");
                $sheet->setCellValue("{$a}{$row}", $text);
                $sheet->getStyle("{$a}{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $sheet->getStyle("{$a}" . ($top + 5))->getFont()->setBold(true)->setUnderline(true);

            $this->draw($sheet, $signer['path'], $a . ($top + 1));
        }

        foreach (range($top + 1, $top + 4) as $row) {
            $sheet->getRowDimension($row)->setRowHeight(17);
        }
    }
}
