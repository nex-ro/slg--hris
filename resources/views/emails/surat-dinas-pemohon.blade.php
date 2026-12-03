<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Salinan Pengajuan Surat Perjalanan Dinas (SPD)</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #333333;
            background-color: #f7f9fa;
            margin: 0;
            padding: 20px;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background-color: #ffffff;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            overflow: hidden;
        }
        .header {
            background-color: #1e3a8a;
            color: #ffffff;
            padding: 20px;
            text-align: center;
        }
        .header h2 {
            margin: 0;
            font-size: 18px;
            letter-spacing: 0.4px;
        }
        .header p {
            margin: 5px 0 0 0;
            font-size: 13px;
            opacity: 0.9;
        }
        .content {
            padding: 24px;
            font-size: 14px;
            line-height: 1.6;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            margin: 16px 0;
        }
        table.data-table th, table.data-table td {
            padding: 8px 12px;
            border-bottom: 1px solid #eeeeee;
            vertical-align: top;
            text-align: left;
        }
        table.data-table th {
            width: 35%;
            color: #555555;
            background-color: #fafafa;
        }
        .footer {
            background-color: #f1f3f4;
            padding: 15px 20px;
            font-size: 12px;
            color: #70757a;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h2>Salinan Pengajuan Surat Perjalanan Dinas (SPD)</h2>
            <p>Sawit Lestari Group &bull; Sistem Informasi HRIS</p>
        </div>

        <div class="content">
            <p>Halo <strong>{{ $namaPegawai }}</strong>,</p>
            <p>
                Pengajuan Surat Perjalanan Dinas (SPD) Anda telah kami terima. Bersama email ini kami lampirkan
                dokumen PDF Surat Perjalanan Dinas Anda.
            </p>

            <table class="data-table">
                <tr>
                    <th>Nomor Surat</th>
                    <td><strong>{{ $nomorSurat }}</strong></td>
                </tr>
                <tr>
                    <th>Tujuan</th>
                    <td>{{ $tujuan }}</td>
                </tr>
                <tr>
                    <th>Keperluan</th>
                    <td>{{ $keperluan }}</td>
                </tr>
                <tr>
                    <th>Tanggal Berangkat</th>
                    <td>{{ $tanggalBerangkat }}</td>
                </tr>
                <tr>
                    <th>Tanggal Kembali</th>
                    <td>{{ $tanggalKembali }}</td>
                </tr>
            </table>

            <p style="font-size: 13px; color: #555555;">
                Silakan cek lampiran PDF pada email ini untuk melihat detail lengkap formulir SPD Anda.
            </p>
        </div>

        <div class="footer">
            Email ini dikirim secara otomatis oleh Sistem Informasi HRIS Sawit Lestari Group.
        </div>
    </div>
</body>
</html>
