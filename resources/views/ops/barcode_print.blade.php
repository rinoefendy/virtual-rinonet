<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Cetak Label Barcode - Virtual RinoNet</title>
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; margin: 16px; color: #0F172A; }
    .toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; }
    .btn { background: #052659; color: #fff; border: 0; border-radius: 10px; padding: 10px 18px; font-weight: 700; cursor: pointer; }
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
    .label { border: 1.5px dashed #64748B; border-radius: 10px; padding: 10px 12px; page-break-inside: avoid; }
    .brand { font-size: 10px; font-weight: 800; letter-spacing: 0.08em; color: #052659; text-transform: uppercase; }
    .name { font-size: 12px; font-weight: 700; margin: 2px 0 6px; }
    .bars { height: 34px; display: flex; align-items: stretch; gap: 1px; margin-bottom: 5px; }
    .code { font-family: ui-monospace, monospace; font-size: 12px; font-weight: 800; letter-spacing: 0.08em; text-align: center; }
    .meta { font-size: 10px; color: #475569; text-align: center; margin-top: 2px; }
    @media print { .toolbar { display: none; } body { margin: 4mm; } }
  </style>
</head>
<body>
  <div class="toolbar">
    <div>
      <strong>Cetak Label Barcode Nomor Seri ({{ count($serials) }} unit)</strong>
      <div style="font-size:12px;color:#475569;">Tempel pada unit modem/perangkat untuk scan masuk, serah tas, dan penarikan kembali.</div>
    </div>
    <button type="button" class="btn" onclick="window.print()">Cetak Label</button>
  </div>

  <div class="grid">
    @foreach ($serials as $s)
      @php
        $hash = md5($s->serial_code);
        $bits = str_split($hash);
      @endphp
      <div class="label">
        <div class="brand">RINO.NET ASSET</div>
        <div class="name">{{ $s->item_name }}</div>
        <div class="bars" aria-hidden="true">
          @foreach ($bits as $hex)
            @php $w = (hexdec($hex) % 3) + 1; @endphp
            <span style="flex:{{ $w }};background:#021024;"></span>
            <span style="flex:1;background:#fff;"></span>
          @endforeach
        </div>
        <div class="code">{{ $s->serial_code }}</div>
        <div class="meta">{{ strtoupper($s->condition) }} · {{ strtoupper($s->location) }}</div>
      </div>
    @endforeach
  </div>
</body>
</html>
