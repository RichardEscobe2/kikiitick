<!DOCTYPE html>
<html lang="es"><head><meta charset="utf-8"><style>
body{font-family:'DejaVu Sans',sans-serif;color:#141b2b;font-size:11px}
h1{font-size:18px;color:#4f46e5;margin:0}.aviso{border:1px solid #b45309;background:#fef3c7;padding:8px;margin:12px 0}
table{width:100%;border-collapse:collapse;margin:8px 0}th,td{border-bottom:1px solid #c7c4d8;padding:5px;text-align:left}
.d{text-align:right}.mono{font-family:'DejaVu Sans Mono',monospace;font-size:9px;word-break:break-all}
</style></head><body>
<h1>KikiiTick · Pre-factura</h1>
<div class="aviso"><b>Documento informativo sin validez fiscal.</b> No es un CFDI ni sustituye a la factura timbrada ante el SAT.</div>
<table>
<tr><th>Folio</th><td>{{ $p->folio }}</td></tr>
<tr><th>Evento</th><td>{{ $venta->evento->titulo }}</td></tr>
<tr><th>RFC</th><td>{{ $p->rfc }}</td></tr>
<tr><th>Nombre o razón social</th><td>{{ $p->razon_social }}</td></tr>
<tr><th>Régimen fiscal</th><td>{{ $p->regimen_fiscal }} {{ config('catalogos.regimenes_fiscales')[$p->regimen_fiscal] ?? '' }}</td></tr>
<tr><th>Código postal fiscal</th><td>{{ $p->codigo_postal }}</td></tr>
<tr><th>Uso de CFDI</th><td>{{ $p->uso_cfdi }} {{ config('catalogos.usos_cfdi')[$p->uso_cfdi] ?? '' }}</td></tr>
</table>
<table>
<tr><th>Concepto</th><th class="d">Cantidad</th><th class="d">Precio</th><th class="d">Cargo por servicio</th><th class="d">Importe</th></tr>
@foreach ($lineas as $l)
<tr><td>Boleto {{ $l['zona_nombre'] }}</td><td class="d">{{ $l['cantidad'] }}</td><td class="d">${{ number_format($l['precio_unitario'], 2) }}</td><td class="d">${{ number_format($l['comision_unitaria'], 2) }}</td><td class="d">${{ number_format(($l['precio_unitario'] + $l['comision_unitaria']) * $l['cantidad'], 2) }}</td></tr>
@endforeach
<tr><th colspan="4" class="d">Total pagado (MXN)</th><th class="d">${{ number_format((float) $p->monto, 2) }}</th></tr>
</table>
<p><b>Marca de tiempo (UTC):</b> {{ $p->sellado_en }}<br><small>Reloj del servidor, sincronizado por NTP. No es un sello de tiempo emitido por un tercero certificado.</small></p>
<p><b>Huella SHA-256</b> de <span class="mono">venta_id|rfc|monto|marca_de_tiempo|folio</span> (venta {{ $p->venta_id }}):<br><span class="mono">{{ $p->hash }}</span><br>
<small>Verificación al generar el documento: {{ $integra ? 'coincide con los datos registrados' : 'NO COINCIDE con los datos registrados' }}.</small></p>
</body></html>
