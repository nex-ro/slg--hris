<?php

namespace App\Mail;

use App\Models\SuratDinas;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SuratDinasPemohon extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public SuratDinas $suratDinas;
    public ?string $userTtd;
    public string $nomorSurat;
    public string $namaPegawai;
    public string $tujuan;
    public string $keperluan;
    public string $tanggalBerangkat;
    public string $tanggalKembali;

    public function __construct(SuratDinas $suratDinas, ?string $userTtd = null)
    {
        $this->suratDinas = $suratDinas;
        $this->userTtd = $userTtd;
        $this->nomorSurat = $suratDinas->nomor_surat ?: 'Menunggu Penetapan HRD';
        $this->namaPegawai = $suratDinas->nama_lengkap;
        $this->tujuan = $suratDinas->tujuan ?: '-';
        $this->keperluan = $suratDinas->keperluan ?: '-';

        $this->tanggalBerangkat = $suratDinas->tanggal_berangkat
            ? Carbon::parse($suratDinas->tanggal_berangkat)->translatedFormat('d F Y')
            : '-';

        if ($suratDinas->keterangan_kembali === 'Selesai' || !$suratDinas->tanggal_kembali) {
            $this->tanggalKembali = 'Selesai';
        } else {
            $this->tanggalKembali = Carbon::parse($suratDinas->tanggal_kembali)->translatedFormat('d F Y');
        }
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Salinan Pengajuan Surat Perjalanan Dinas (SPD) - ' . $this->namaPegawai,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.surat-dinas-pemohon',
        );
    }

    public function attachments(): array
    {
        $pdf = Pdf::loadView('pdf.surat-dinas', [
            'surat' => $this->suratDinas,
            'userTtd' => $this->userTtd,
            'atasanTtd' => null,
            'hrdTtd' => null,
        ])->setPaper('a4', 'portrait');

        $filename = 'SPD_' . str_replace(['/', '\\', ' '], '_', $this->nomorSurat) . '.pdf';

        return [
            Attachment::fromData(fn () => $pdf->output(), $filename)
                ->withMime('application/pdf'),
        ];
    }
}
