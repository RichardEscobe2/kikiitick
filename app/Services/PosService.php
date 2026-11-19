<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Rol;
use App\Models\AsientoEvento;
use App\Models\Evento;
use App\Models\Taquilla;
use App\Models\Teatro;
use App\Models\User;
use App\Models\ZonaEvento;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;

/**
 * Punto de venta: qué puede vender cada quien. Un cajero (`vendedor`) opera desde UNA taquilla activa y vende
 * los eventos de su organizador (venta cruzada entre recintos del mismo organizador); el organizador vende
 * los suyos y el admin cualquiera.
 */
class PosService
{
    /** @throws AuthorizationException */
    public function exigirAlcance(User $user, Evento $evento): void
    {
        $this->exigirPuedeVender($user);

        $duenoId = Teatro::withTrashed()->whereKey($evento->teatro_id)->value('usuario_id');

        match (true) {
            $user->esAdmin() => null,
            $user->rol === Rol::Organizador->value => $this->exigir($user->esOrganizadorAprobado() && $duenoId === $user->id, 'Este evento no pertenece a tus recintos.'),
            default => $this->exigirCajeroOperativo($user, $duenoId),
        };
    }

    /**
     * @return array{taquilla:?array<string,mixed>, organizador_id:?int, eventos:Collection<int,array<string,mixed>>}
     *
     * @throws AuthorizationException
     */
    public function contexto(User $user): array
    {
        $this->exigirPuedeVender($user);

        $taquilla = null;
        $organizadorId = null;
        if ($user->rol === Rol::Vendedor->value) {
            $taquilla = $this->exigirCajeroOperativo($user, null);
            $organizadorId = (int) $user->organizador_padre_id;
        } elseif ($user->rol === Rol::Organizador->value) {
            $this->exigir($user->esOrganizadorAprobado(), 'Tu cuenta de organizador no está aprobada.');
            $organizadorId = $user->id;
        }

        $eventos = Evento::query()->with('teatro:id,nombre,ubicacion')
            ->where('estatus', 'activo')->where('fecha_hora', '>=', now()->startOfDay())
            ->whereHas('teatro', fn ($q) => $organizadorId ? $q->where('usuario_id', $organizadorId) : $q)
            ->orderBy('fecha_hora')->get();

        $ids = $eventos->pluck('id');
        $disponibles = AsientoEvento::whereIn('evento_id', $ids)->where('estado', 'disponible')->selectRaw('evento_id, COUNT(*) total')->groupBy('evento_id')->pluck('total', 'evento_id');
        $desde = ZonaEvento::whereIn('evento_id', $ids)->where('precio_base', '>', 0)->selectRaw('evento_id, MIN(precio_base) minimo')->groupBy('evento_id')->pluck('minimo', 'evento_id');

        return [
            'taquilla' => $taquilla ? [
                'id' => $taquilla->id, 'nombre' => $taquilla->nombre, 'activa' => (bool) $taquilla->activa,
                'recinto' => ['id' => $taquilla->teatro_id, 'nombre' => Teatro::withTrashed()->whereKey($taquilla->teatro_id)->value('nombre')],
            ] : null,
            'organizador_id' => $organizadorId,
            'eventos' => $eventos->map(fn (Evento $e) => [
                'id' => $e->id, 'titulo' => $e->titulo, 'categoria' => $e->categoria, 'imagen_url' => $e->imagen_url,
                'fecha_hora' => $e->fecha_hora->toIso8601String(),
                'recinto' => ['id' => $e->teatro->id, 'nombre' => $e->teatro->nombre, 'ubicacion' => $e->teatro->ubicacion],
                'disponibles' => (int) ($disponibles[$e->id] ?? 0),
                'precio_desde' => isset($desde[$e->id]) ? (float) $desde[$e->id] : null,
                'en_recinto_de_taquilla' => $taquilla !== null && $e->teatro_id === $taquilla->teatro_id,
            ])->values(),
        ];
    }

    // ── helpers ──────────────────────────────────────────────────────────────────

    private function exigirPuedeVender(User $user): void
    {
        $this->exigir(Rol::tryFrom($user->rol)?->puedeVenderEnTaquilla() === true, 'Acceso denegado. Se requiere una cuenta de taquilla, organizador o administrador.');
    }

    /** El cajero debe pertenecer a un organizador, tener taquilla asignada y activa, y (si se indica) vender solo lo de su organizador. */
    private function exigirCajeroOperativo(User $user, ?int $duenoDelEvento): Taquilla
    {
        $this->exigir($user->organizador_padre_id !== null, 'Tu cuenta de taquilla no está vinculada a un organizador.');
        $taquilla = $user->taquilla_id ? Taquilla::find($user->taquilla_id) : null;
        $this->exigir($taquilla !== null, 'Tu cuenta no tiene una taquilla asignada.');
        $this->exigir((bool) $taquilla->activa, 'Tu taquilla está inactiva. Contacta a tu organizador.');
        if ($duenoDelEvento !== null) {
            $this->exigir((int) $user->organizador_padre_id === $duenoDelEvento, 'Este evento no pertenece a tu organizador.');
        }

        return $taquilla;
    }

    private function exigir(bool $condicion, string $mensaje): void
    {
        if (! $condicion) {
            throw new AuthorizationException($mensaje);
        }
    }
}
