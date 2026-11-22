<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Suscripcion extends Model
{
    use HasFactory;

    protected $table = 'suscripciones';

    protected $fillable = ['usuario_id', 'solicitud_id', 'monto_anual', 'comision_por_boleto', 'comision_porcentaje', 'meses_contrato', 'vigente_desde', 'vigente_hasta', 'estatus'];

    protected $casts = [
        'monto_anual' => 'decimal:2',
        'comision_por_boleto' => 'decimal:2',
        'comision_porcentaje' => 'decimal:2',
        'vigente_desde' => 'date',
        'vigente_hasta' => 'date',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudOrganizador::class, 'solicitud_id');
    }

    public function recintos(): HasMany
    {
        return $this->hasMany(Teatro::class, 'suscripcion_id');
    }
}
