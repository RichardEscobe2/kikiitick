<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dinero e inventario: estados de reembolso y contracargo, cancelación de eventos, registro de reembolsos y memoria de
 * los apartados por butaca (para limitar las renovaciones). Solo añade columnas y valores: no cambia datos existentes.
 */
return new class extends Migration
{
    /** En SQLite, cambiar una columna reconstruye la tabla: dentro de una transacción borraría en cascada a sus hijas. */
    public $withinTransaction = false;

    public function up(): void
    {
        $this->enumerar('ventas', 'estatus_pago', ['pendiente', 'pagado', 'fallido', 'cancelado', 'reembolso_pendiente', 'reembolsado', 'contracargo'], 'pendiente');
        $this->enumerar('eventos', 'estatus', ['borrador', 'activo', 'finalizado', 'cancelado'], 'borrador');

        Schema::table('eventos', function (Blueprint $table) {
            $table->timestamp('cancelado_at')->nullable();
            $table->string('motivo_cancelacion', 500)->nullable();
        });

        Schema::table('ventas', function (Blueprint $table) {
            $table->string('pago_id', 40)->nullable()->index();
            $table->timestamp('pago_revisado_at')->nullable();
            $table->text('correo_comprador')->nullable();   // cifrado: comprador de mostrador, para avisarle
        });

        Schema::table('asientos_evento', function (Blueprint $table) {
            $table->unsignedBigInteger('hold_usuario_id')->nullable();
            $table->timestamp('hold_hasta')->nullable();
            $table->unsignedTinyInteger('hold_consecutivos')->default(0);
        });

        Schema::create('reembolsos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('venta_id')->constrained('ventas')->restrictOnDelete();
            $table->string('payment_id', 40)->nullable()->unique();
            $table->decimal('monto', 10, 2);
            $table->string('motivo', 40);
            $table->string('metodo', 20);               // mercado_pago | taquilla
            $table->string('estado', 20)->index();      // pendiente | completado | manual
            $table->string('referencia_externa', 40)->nullable();
            $table->unsignedSmallInteger('intentos')->default(0);
            $table->string('ultimo_error', 255)->nullable();
            $table->timestamp('bloqueado_hasta')->nullable();
            $table->timestamp('completado_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reembolsos');
        Schema::table('asientos_evento', fn (Blueprint $t) => $t->dropColumn(['hold_usuario_id', 'hold_hasta', 'hold_consecutivos']));
        Schema::table('ventas', function (Blueprint $t) {
            $t->dropIndex(['pago_id']);
            $t->dropColumn(['pago_id', 'pago_revisado_at', 'correo_comprador']);
        });
        Schema::table('eventos', fn (Blueprint $t) => $t->dropColumn(['cancelado_at', 'motivo_cancelacion']));
        // Los valores añadidos a los ENUM se conservan: retirarlos podría truncar datos.
    }

    /** @param list<string> $valores */
    private function enumerar(string $tabla, string $columna, array $valores, string $defecto): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            Schema::table($tabla, fn (Blueprint $t) => $t->enum($columna, $valores)->default($defecto)->change());

            return;
        }

        $lista = implode(', ', array_map(fn (string $v) => "'{$v}'", $valores));
        DB::statement("ALTER TABLE {$tabla} MODIFY {$columna} ENUM({$lista}) NOT NULL DEFAULT '{$defecto}'");
    }
};
