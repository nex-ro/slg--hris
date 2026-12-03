@php($service = app(\App\Services\AbsensiSignature::class))
<table style="width: 100%; margin-top: 24px; border: none; page-break-inside: avoid;">
    <tr style="background: none;">
        @foreach($service->signers() as $signer)
            <td style="width: 50%; border: none; text-align: center; font-size: 10pt;">
                {{ $signer['judul'] }}
                <div style="height: 62px; margin: 4px 0;">
                    @if($signer['path'])
                        <img src="{{ $service->dataUri($signer['path']) }}" style="max-height: 60px; max-width: 160px;">
                    @endif
                </div>
                <strong style="text-decoration: underline;">{{ $signer['nama'] }}</strong><br>
                {{ $signer['jabatan'] }}
            </td>
        @endforeach
    </tr>
</table>
