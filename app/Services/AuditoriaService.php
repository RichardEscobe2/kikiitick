<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditoriaEvento;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Punto único de auditoría: escribe en la tabla `auditoria_eventos` (consultable, filtrable, paginada) y espeja
 * la misma línea al canal de archivo `auditoria` (formato `TAG: descripción {contexto}`) como respaldo operativo.
 */
class AuditoriaService
{
    /** Prefijo del tag → [clave de categoría, etiqueta]. Se evalúa del prefijo más largo al más corto. */
    public const CATEGORIAS = [
        'AUDITORIA_AUTH_PASSWORD' => ['cambio_password', 'Cambio de contraseña'],
        'AUDITORIA_AUTH' => ['autenticacion', 'Autenticación'],
        'AUDITORIA_SOLICITUD' => ['solicitud_organizador', 'Solicitud de organizador'],
        'AUDITORIA_SUSCRIPCION' => ['suscripcion', 'Suscripción'],
        'AUDITORIA_RECINTO' => ['gestion_recinto', 'Gestión de recintos'],
        'AUDITORIA_EVENTO' => ['gestion_evento', 'Gestión de eventos'],
        'AUDITORIA_TAQUILLA' => ['gestion_taquilla', 'Taquillas y cajeros'],
        'AUDITORIA_PERFIL' => ['perfil', 'Perfil'],
        'AUDITORIA_USUARIO' => ['gestion_usuario', 'Gestión de usuarios'],
        'AUDITORIA_RESERVA' => ['apartado_boleto', 'Apartado de boletos'],
        'AUDITORIA_VENTA_POS' => ['venta_pos', 'Venta en taquilla'],
        'AUDITORIA_VENTA_PREFACTURA' => ['compra_boleto', 'Compra de boletos'],
        'AUDITORIA_VENTA_CONFLICTO' => ['conflicto_venta', 'Conflicto de venta'],
        'AUDITORIA_VENTA' => ['compra_boleto', 'Compra de boletos'],
        'AUDITORIA_ACCESO' => ['acceso', 'Control de acceso'],
        'AUDITORIA_PAGO' => ['pagos', 'Pagos y reembolsos'],
        'AUDITORIA_SEGURIDAD' => ['seguridad', 'Seguridad'],
    ];

    private const NIVELES_LOG = ['INFO' => 'info', 'WARN' => 'warning', 'CRIT' => 'critical'];

    /** Claves de categoría válidas (incluye `otro`) para validar filtros. */
    public static function claves(): array
    {
        return array_values(array_unique(array_merge(array_column(self::CATEGORIAS, 0), ['otro'])));
    }

    public static function etiqueta(string $categoria): string
    {
        foreach (self::CATEGORIAS as [$clave, $etiqueta]) {
            if ($clave === $categoria) {
                return $etiqueta;
            }
        }

        return 'Otro';
    }

    /**
     * @param  array<string,mixed>  $contexto  detalles; nunca contraseñas ni tokens completos
     * @param  'INFO'|'WARN'|'CRIT'  $nivel
     */
    public function registrar(
        string $tag,
        string $descripcion,
        array $contexto = [],
        string $nivel = 'INFO',
        ?User $usuario = null,
        ?string $entidadTipo = null,
        ?int $entidadId = null,
    ): ?AuditoriaEvento {
        $nivel = isset(self::NIVELES_LOG[$nivel]) ? $nivel : 'INFO';

        // El id puede venir de un contexto que no controlamos (p. ej. un intento contra un usuario ya borrado): si no
        // existe, la FK rompería la operación que se está auditando. El id original sigue en `contexto`.
        $usuarioId = $usuario?->id
            ?? $contexto['usuario_id'] ?? $contexto['vendedor_usuario_id'] ?? $contexto['attempted_by'] ?? null;
        if ($usuarioId !== null && ! User::withTrashed()->whereKey($usuarioId)->exists()) {
            $usuarioId = null;
        }

        $evento = null;
        try {
            $evento = AuditoriaEvento::create([
                'ocurrido_en' => now(),
                'nivel' => $nivel,
                'categoria' => $this->categoriaDe($tag),
                'accion' => mb_substr($descripcion, 0, 120),
                'usuario_id' => $usuarioId,
                'rol' => $usuario?->rol,
                'ip' => $contexto['ip'] ?? (app()->runningInConsole() ? null : request()->ip()),
                'entidad_tipo' => $entidadTipo,
                'entidad_id' => $entidadId,
                'contexto' => $contexto ?: null,
            ]);
        } catch (\Throwable $e) {
            // Auditar jamás debe tumbar una venta, un login o una aprobación: se avisa en el log y se sigue.
            Log::error('No se pudo escribir en auditoria_eventos: '.$e->getMessage(), ['tag' => $tag, 'accion' => $descripcion]);
        }

        Log::channel('auditoria')->{self::NIVELES_LOG[$nivel]}("{$tag}: {$descripcion}", $contexto);

        return $evento;
    }

    private function categoriaDe(string $tag): string
    {
        $prefijos = array_keys(self::CATEGORIAS);
        usort($prefijos, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($prefijos as $prefijo) {
            if (str_starts_with($tag, $prefijo)) {
                return self::CATEGORIAS[$prefijo][0];
            }
        }

        return 'otro';
    }
}
