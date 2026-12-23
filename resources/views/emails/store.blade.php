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
                            {{-- Loaded from the store's site and not attached, or Gmail offers it as a file. As a background it leaves no broken picture where images are blocked, such as in Spam. --}}
                            @if ($logo)
                                <table role="presentation" cellpadding="0" cellspacing="0" style="margin: 0 auto 12px;">
                                    <tr>
                                        <td width="88" height="88" style="width: 88px; height: 88px; font-size: 0; line-height: 0; background-image: url('{{ $logo }}'); background-position: center; background-repeat: no-repeat; background-size: 88px 88px;">&nbsp;</td>
                                    </tr>
                                </table>
                            @endif
                            <p style="margin: 0; font-size: 17px; line-height: 1.3; font-weight: bold; color: #cc2a64;">Wear Me Maanyag</p>
                            <h1 style="margin: 14px 0 0; font-size: 22px; line-height: 1.3; color: #24151d;">{{ $heading }}</h1>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding: 10px 28px 28px;">
                            @foreach ($lines as $line)
                                <p style="margin: 10px 0 0; font-size: 15px; line-height: 1.6; color: #5b4753;">{{ $line }}</p>
                            @endforeach

                            @if ($code)
                                {{-- The same space on both sides of every digit keeps the code centred. A zero gets a slash drawn inside it, and is still copied as a plain 0. --}}
                                <p style="margin: 22px 0 0; padding: 16px 10px; background-color: #ffe7ef; border-radius: 14px; font-size: 32px; line-height: 1.2; font-weight: bold; text-align: center; white-space: nowrap; color: #a81f52;">@foreach (str_split($code) as $digit)<span style="padding: 0 5px;{{ $digit === '0' ? ' background-image: linear-gradient(to bottom right, transparent 43%, #a81f52 43%, #a81f52 57%, transparent 57%); background-position: center 47%; background-repeat: no-repeat; background-size: 9px 15px;' : '' }}">{{ $digit }}</span>@endforeach</p>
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
