@php($rows = array_filter([
    'Nombre' => $lead->full_name,
    // OJO: `company` es también el nombre de la relación tenant company(). En un
    // lead recién creado sin esa columna, $lead->company devuelve el MODELO de la
    // empresa (se volcaba como JSON en el correo). Leemos la columna cruda.
    'Empresa' => $lead->getRawOriginal('company'),
    'Email' => $lead->email,
    'Teléfono' => $lead->phone,
    'País' => $lead->country?->name,
    'Tipo de proyecto' => $lead->projectType?->name,
    'Descripción del proyecto' => $lead->description,
]))
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body style="margin:0;padding:0;background:#eef2f5;font-family:Arial,Helvetica,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f5;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;">
                    <tr>
                        <td align="center" style="padding:10px 0 22px;">
                            @include('mail.partials.brand-header')
                        </td>
                    </tr>
                    <tr>
                        <td style="background:#ffffff;border-radius:14px;padding:32px 30px;">
                            <p style="margin:0 0 26px;text-align:center;font-size:15px;font-weight:bold;line-height:1.5;color:#374151;text-transform:uppercase;">
                                Esta información fue enviada desde la página web.<br>Por favor ponte en contacto a la brevedad posible.
                            </p>
                            @foreach ($rows as $label => $value)
                                <p style="margin:0 0 16px;font-size:15px;line-height:1.5;color:#1f2937;">
                                    <strong>{{ $label }}:</strong> {{ $value }}
                                </p>
                            @endforeach
                            @if ($lead->landing)
                                <p style="margin:18px 0 0;padding-top:16px;border-top:1px solid #eef2f5;font-size:15px;line-height:1.5;color:#1f2937;">
                                    <strong>Formulario enviado desde:</strong><br>
                                    <a href="{{ $lead->landing }}" style="color:#0e7490;word-break:break-all;">{{ $lead->landing }}</a>
                                </p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:18px 10px 6px;color:#9ca3af;font-size:12px;line-height:1.6;word-break:break-all;">
                            @if ($lead->source?->name)
                                {{ $lead->source->name }}<br>
                            @endif
                            {{ $lead->created_at?->timezone(config('app.timezone'))->translatedFormat('d \d\e F \d\e Y, g:i a') }}
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
