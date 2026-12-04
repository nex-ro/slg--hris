<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Reset Password MY-SLG</title>
    <style>
        body {
            font-family: Arial, Helvetica, sans-serif;
            color: #333333;
            background-color: #f7f9fa;
            margin: 0;
            padding: 24px;
        }
        .container {
            max-width: 600px;
            margin: 0 auto;
            background-color: #ffffff;
            border: 1px solid #e0e0e0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
        }
        .header {
            background: linear-gradient(135deg, #1e3a8a 0%, #2563eb 100%);
            color: #ffffff;
            padding: 28px 24px;
            text-align: center;
        }
        .header h2 {
            margin: 0;
            font-size: 22px;
            letter-spacing: 0.5px;
        }
        .header p {
            margin: 6px 0 0 0;
            font-size: 13px;
            opacity: 0.9;
        }
        .content {
            padding: 30px 24px;
            line-height: 1.6;
        }
        .btn-wrapper {
            text-align: center;
            margin: 30px 0;
        }
        .btn {
            display: inline-block;
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            color: #ffffff !important;
            text-decoration: none;
            font-weight: bold;
            font-size: 14px;
            padding: 14px 28px;
            border-radius: 8px;
            box-shadow: 0 4px 10px rgba(37,99,235,0.3);
        }
        .info-box {
            background-color: #f8fafc;
            border-left: 4px solid #3b82f6;
            padding: 12px 16px;
            border-radius: 4px;
            margin: 20px 0;
            font-size: 13px;
        }
        .footer {
            background-color: #f1f5f9;
            padding: 16px 24px;
            font-size: 12px;
            color: #64748b;
            text-align: center;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h2>Reset Password</h2>
            <p>MY-SLG &bull; Sawit Lestari Group</p>
        </div>

        <div class="content">
            <p>Halo <strong>{{ $nama }}</strong>,</p>
            <p>Kami menerima permintaan reset password untuk akun MY-SLG Anda.</p>

            <div class="info-box">
                <strong>Username (untuk login):</strong> {{ $username }}
            </div>

            <p>Klik tombol di bawah ini untuk membuat password baru:</p>

            <div class="btn-wrapper">
                <a href="{{ $resetUrl }}" class="btn" target="_blank">Buat Password Baru</a>
            </div>

            <p style="font-size: 12px; color: #64748b; margin-top: 24px;">
                Jika tombol di atas tidak dapat diklik, salin dan tempel tautan berikut ke browser Anda:<br>
                <a href="{{ $resetUrl }}" style="color: #2563eb; word-break: break-all;">{{ $resetUrl }}</a>
            </p>

            <p style="font-size: 12px; color: #64748b; margin-top: 15px;">
                Tautan ini berlaku {{ $menit }} menit. Jika Anda tidak meminta reset password, abaikan email ini.
            </p>
        </div>

        <div class="footer">
            &copy; {{ date('Y') }} Sawit Lestari Group. Seluruh hak cipta dilindungi undang-undang.
        </div>
    </div>
</body>
</html>
