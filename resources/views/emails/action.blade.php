@extends('emails.layout')

@section('content')
    @php
        $isRtl = (bool) ($rtl ?? false);
        $dirValue = $dir ?? ($isRtl ? 'rtl' : 'ltr');
        $alignStart = $align ?? ($isRtl ? 'right' : 'left');
    @endphp

    <p dir="{{ $dirValue }}" style="margin:0 0 12px;direction:{{ $dirValue }};text-align:{{ $alignStart }};font-size:15px;line-height:1.85;color:{{ $colors['textPrimary'] }};unicode-bidi:embed;">
        {!! \App\Support\Mail\BookeMailTheme::formatInlineHtml($greeting) !!}
    </p>

    @foreach($lines as $line)
        <p dir="{{ $dirValue }}" style="margin:0 0 12px;direction:{{ $dirValue }};text-align:{{ $alignStart }};font-size:15px;line-height:1.85;color:{{ $colors['textSecondary'] }};unicode-bidi:embed;">
            {!! \App\Support\Mail\BookeMailTheme::formatInlineHtml($line) !!}
        </p>
    @endforeach

    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" dir="{{ $dirValue }}" style="margin:8px 0 20px;direction:{{ $dirValue }};">
        <tr>
            <td align="{{ $alignStart }}" dir="{{ $dirValue }}" style="direction:{{ $dirValue }};text-align:{{ $alignStart }};">
                <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                    <tr>
                        <td bgcolor="{{ $colors['primary'] }}" style="background-color:{{ $colors['primary'] }};border-radius:12px;">
                            <a href="{{ $actionUrl }}" style="display:inline-block;padding:13px 22px;font-size:14px;font-weight:700;color:#FFFFFF;text-decoration:none;">
                                {{ $actionLabel }}
                            </a>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <p dir="{{ $dirValue }}" style="margin:0 0 10px;direction:{{ $dirValue }};text-align:{{ $alignStart }};font-size:14px;line-height:1.75;color:{{ $colors['textSecondary'] }};unicode-bidi:embed;">
        {!! \App\Support\Mail\BookeMailTheme::formatInlineHtml($expiresLine) !!}
    </p>

    <p dir="{{ $dirValue }}" style="margin:0 0 16px;direction:{{ $dirValue }};text-align:{{ $alignStart }};font-size:14px;line-height:1.75;color:{{ $colors['textSecondary'] }};unicode-bidi:embed;">
        {!! \App\Support\Mail\BookeMailTheme::formatInlineHtml($ignoreLine) !!}
    </p>

    <p dir="{{ $dirValue }}" style="margin:0 0 8px;direction:{{ $dirValue }};text-align:{{ $alignStart }};font-size:13px;line-height:1.7;color:{{ $colors['textSecondary'] }};unicode-bidi:embed;">
        {{ $fallbackLine }}
    </p>
    <p dir="ltr" style="margin:0;direction:ltr;text-align:{{ $alignStart }};font-size:13px;line-height:1.7;unicode-bidi:isolate;">
        <a dir="ltr" href="{{ $actionUrl }}" style="color:{{ $colors['primary'] }};text-decoration:underline;word-break:break-all;">{{ $actionUrl }}</a>
    </p>
@endsection
