<?php

/** Invariantes de dinero e inventario. Imprime un JSON; `ok` es false si cualquiera se incumple. Solo lectura. */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require '/var/www/html/vendor/autoload.php';
$app = require '/var/www/html/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$uno = fn (string $sql) => (int) DB::selectOne($sql)->n;
$violaciones = [
    // Un boleto está vivo si su orden está pagada, o pendiente y todavía dueña de la butaca. Una orden con tarjeta cuyo
    // apartado venció sigue «pendiente» hasta 15 minutos aunque otra persona ya haya apartado esa butaca: no cuenta.
    'butaca_con_dos_boletos_vivos' => $uno("SELECT COUNT(*) n FROM (SELECT a.asiento_evento_id FROM accesos a JOIN ventas v ON v.id=a.venta_id JOIN asientos_evento s ON s.id=a.asiento_evento_id WHERE a.estatus<>'revocado' AND (v.estatus_pago='pagado' OR (v.estatus_pago='pendiente' AND s.venta_id=v.id)) GROUP BY a.asiento_evento_id HAVING COUNT(*)>1) t"),
    'pagada_sin_todas_sus_butacas' => $uno("SELECT COUNT(*) n FROM ventas v WHERE v.estatus_pago='pagado' AND (SELECT COUNT(*) FROM detalles_venta d WHERE d.venta_id=v.id) <> (SELECT COUNT(*) FROM asientos_evento s WHERE s.venta_id=v.id AND s.estado='vendido') AND v.fecha_venta >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)"),
    'butaca_vendida_sin_venta_pagada' => $uno("SELECT COUNT(*) n FROM asientos_evento s LEFT JOIN ventas v ON v.id=s.venta_id WHERE s.estado='vendido' AND (v.id IS NULL OR v.estatus_pago NOT IN ('pagado','reembolso_pendiente'))"),
    'venta_sin_lineas' => $uno('SELECT COUNT(*) n FROM ventas v WHERE NOT EXISTS (SELECT 1 FROM detalles_venta d WHERE d.venta_id=v.id)'),
    'linea_sin_boleto' => $uno('SELECT COUNT(*) n FROM detalles_venta d WHERE NOT EXISTS (SELECT 1 FROM accesos a WHERE a.detalle_venta_id=d.id)'),
    'total_distinto_a_sus_lineas' => $uno('SELECT COUNT(*) n FROM ventas v WHERE ABS(v.monto_total - (SELECT COALESCE(SUM((d.precio_unitario + d.comision_unitaria) * d.cantidad),0) FROM detalles_venta d WHERE d.venta_id=v.id)) > 0.01'),
    'reembolso_doble_por_pago' => $uno('SELECT COUNT(*) n FROM (SELECT payment_id FROM reembolsos WHERE payment_id IS NOT NULL GROUP BY payment_id HAVING COUNT(*)>1) t'),
    'tope_por_persona_excedido' => $uno("SELECT COUNT(*) n FROM (SELECT v.usuario_id, v.evento_id FROM ventas v JOIN detalles_venta d ON d.venta_id=v.id JOIN eventos e ON e.id=v.evento_id WHERE v.vendido_por_usuario_id IS NULL AND v.estatus_pago IN ('pagado','pendiente') AND e.titulo LIKE 'Ola 3%' GROUP BY v.usuario_id, v.evento_id HAVING SUM(d.cantidad) > 7) t"),
];
$resumen = [
    'ventas_por_estado' => DB::table('ventas')->selectRaw('estatus_pago, COUNT(*) n')->groupBy('estatus_pago')->pluck('n', 'estatus_pago'),
    'butacas_por_estado' => DB::table('asientos_evento')->selectRaw('estado, COUNT(*) n')->groupBy('estado')->pluck('n', 'estado'),
    'accesos_validados' => DB::table('accesos')->where('estatus', 'validado')->count(),
    'trabajos_pendientes' => DB::table('jobs')->count(),
    'trabajos_fallidos' => DB::table('failed_jobs')->count(),
];
echo json_encode(['ok' => array_sum($violaciones) === 0, 'violaciones' => $violaciones, 'resumen' => $resumen])."\n";
