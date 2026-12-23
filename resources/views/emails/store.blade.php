@inject('images', 'App\Services\ReportChartImage')
{{-- Email apps ignore most CSS, so this uses tables and inline styles only. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $heading }}</title>
</head>
<body style="margin: 0; padding: 0; background-color: #fff6f9;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color: #fff6f9;">
        <tr>
            <td align="center" style="padding: 32px 16px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 480px; background-color: #ffffff; border: 1px solid #fccfdf; border-radius: 20px; font-family: Arial, Helvetica, sans-serif; color: #24151d;">
                    <tr>
                        <td align="center" style="padding: 28px 28px 0;">
                            @isset($message)
                                <img src="{{ $message->embedData(base64_decode($images->logo()), 'wear-me-maanyag.png', 'image/png') }}" alt="Wear Me Maanyag" width="84" height="84" style="display: block; border: 0;">
                            @endisset
                            <h1 style="margin: 18px 0 0; font-size: 22px; line-height: 1.3; color: #24151d;">{{ $heading }}</h1>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding: 10px 28px 28px;">
                            @foreach ($lines as $line)
                                <p style="margin: 10px 0 0; font-size: 15px; line-height: 1.6; color: #5b4753;">{{ $line }}</p>
                            @endforeach

                            @if ($code)
                                <p style="margin: 22px 0 0; padding: 16px 10px; background-color: #ffe7ef; border-radius: 14px; font-size: 32px; line-height: 1.2; font-weight: bold; letter-spacing: 8px; color: #a81f52;">{{ $code }}</p>
                            @endif

                            @if ($action)
                                <table role="presentation" cellpadding="0" cellspacing="0" style="margin: 24px auto 0;">
                                    <tr>
                                        <td align="center" bgcolor="#cc2a64" style="border-radius: 999px;">
                                            <a href="{{ $action['url'] }}" style="display: inline-block; padding: 14px 30px; font-size: 15px; font-weight: bold; color: #ffffff; text-decoration: none;">{{ $action['label'] }}</a>
                                        </td>
                                    </tr>
                                </table>
                                <p style="margin: 20px 0 0; font-size: 12px; line-height: 1.5; color: #7b6674;">Button not working? Open this link:<br><a href="{{ $action['url'] }}" style="color: #a81f52; word-break: break-all;">{{ $action['url'] }}</a></p>
                            @endif

                            <p style="margin: 24px 0 0; padding-top: 18px; border-top: 1px solid #f6e2ea; font-size: 13px; line-height: 1.6; color: #7b6674;">{{ $footnote }}</p>
                        </td>
                    </tr>
                </table>
                <p style="margin: 18px 0 0; font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #7b6674;">Wear Me Maanyag Thrift Store</p>
            </td>
        </tr>
    </table>
</body>
</html>
