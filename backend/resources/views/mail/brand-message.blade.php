<!doctype html>
<html lang="es">
<head><meta charset="utf-8"><title>{{ $title }}</title></head>
<body style="margin:0;background:#f5f5f4;font-family:Arial,Helvetica,sans-serif;color:#1c1917">
<table width="100%" cellpadding="0" cellspacing="0" style="padding:24px 0">
  <tr><td align="center">
    <table width="560" cellpadding="0" cellspacing="0" style="background:#fff;border-radius:8px;overflow:hidden">
      <tr><td style="background:{{ $brand->primary_color }};color:#fff;padding:16px 24px;font-size:18px;font-weight:bold">{{ $brand->name }}</td></tr>
      <tr><td style="padding:24px">
        <h1 style="font-size:20px;margin:0 0 16px">{{ $title }}</h1>
        @if($highlight)
          <p style="font-size:28px;letter-spacing:6px;font-weight:bold;margin:8px 0 16px">{{ $highlight }}</p>
        @endif
        @foreach($paragraphs as $p)
          <p style="font-size:14px;line-height:1.5;margin:0 0 12px;white-space:pre-line">{{ $p }}</p>
        @endforeach
        @if($actionUrl)
          <p style="margin:24px 0"><a href="{{ $actionUrl }}" style="background:{{ $brand->primary_color }};color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none">{{ $actionText ?? 'Ver' }}</a></p>
        @endif
      </td></tr>
      <tr><td style="padding:16px 24px;font-size:12px;color:#78716c;border-top:1px solid #e7e5e4">
        {{ $brand->name }}@if($brand->support_email) · Soporte: {{ $brand->support_email }}@endif @if($brand->support_phone) · {{ $brand->support_phone }}@endif
      </td></tr>
    </table>
  </td></tr>
</table>
</body>
</html>
