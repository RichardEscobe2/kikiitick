<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><style>
body{font-family:'DejaVu Sans',sans-serif;color:#141b2b;font-size:12px}
.boleto{border:2px solid #4f46e5;border-radius:12px;padding:22px;text-align:center;page-break-after:always}
.boleto:last-child{page-break-after:auto}
h1{font-size:20px;margin:0 0 4px}.marca{color:#4f46e5;font-weight:bold;font-size:14px}
table{width:100%;margin:14px 0}td{text-align:center;font-size:13px}small{color:#464555}
img{width:260px;height:260px}
</style></head><body>
@foreach ($boletos as $b)
<div class="boleto">
  <p class="marca">KikiiTick · Boleto digital</p>
  <h1>{{ $venta->evento->titulo }}</h1>
  <p>{{ $venta->evento->teatro?->nombre }} · {{ $venta->evento->teatro?->ubicacion }}<br>
  {{ \Illuminate\Support\Carbon::parse($venta->evento->fecha_hora)->locale('es')->isoFormat('D [de] MMMM [de] YYYY, HH:mm [hrs]') }}</p>
  <table><tr>
    <td><small>Zona</small><br><b>{{ $b['acceso']->seccion_pasillo }}</b></td>
    <td><small>Fila</small><br><b>{{ $b['acceso']->fila_palco }}</b></td>
    <td><small>Asiento</small><br><b>{{ $b['acceso']->numero_asiento }}</b></td>
  </tr></table>
  <img src="{{ $b['qr'] }}" alt="Código QR">
  <p><small>Orden {{ $venta->folio }} · Número de control {{ $b['acceso']->numero_control }}</small></p>
  <p><small>Un solo ingreso. No compartas este documento: quien presente el código primero podrá entrar.</small></p>
</div>
@endforeach
</body></html>
