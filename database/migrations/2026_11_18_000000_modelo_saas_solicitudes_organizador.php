<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modelo SaaS de renta anual por recinto.
 *
 * `solicitudes_organizador` deja de ser "una por usuario con un solo recinto" y pasa a ser el expediente de
 * contratación: datos fiscales, tipo (alta o ampliación), máquina de estados de cotización y N recintos
 * (`solicitud_recintos`) con su plano. Es ADITIVO: las columnas heredadas (`recinto_*`) se conservan
 * (ahora nullable) para no perder el histórico de solicitudes ya registradas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            // Un usuario puede tener varias solicitudes (alta + ampliaciones). MySQL exige un índice propio
            // para la FK antes de poder eliminar el único.
            $table->index('usuario_id', 'solicitudes_organizador_usuario_id_index');
        });
        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->dropUnique('solicitudes_organizador_usuario_id_unique');
        });

        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            // El recinto vive ahora en solicitud_recintos.
            $table->string('recinto_nombre')->nullable()->change();
            $table->string('recinto_direccion')->nullable()->change();
            $table->unsignedInteger('recinto_capacidad')->nullable()->change();

            $table->enum('tipo_solicitud', ['alta_organizador', 'ampliacion_recintos'])->default('alta_organizador')->after('usuario_id');
            $table->enum('estatus', ['pendiente_cotizacion', 'cotizada', 'en_espera_pago', 'aprobada', 'rechazada'])
                ->default('pendiente_cotizacion')->after('tipo_solicitud');

            // Datos legales/fiscales (nullable a nivel de tabla por las filas históricas; el negocio los exige).
            $table->string('razon_social')->nullable();
            $table->string('regimen_fiscal', 120)->nullable();
            $table->string('domicilio_fiscal')->nullable();
            $table->string('codigo_postal_fiscal', 5)->nullable();
            $table->string('representante_legal')->nullable();
            $table->string('correo_facturacion')->nullable();
            $table->string('constancia_fiscal_path')->nullable();
            $table->string('identificacion_oficial_path')->nullable();

            // Cotización y contratación.
            $table->decimal('monto_anual_cotizado', 12, 2)->nullable();
            $table->decimal('comision_por_boleto_cotizada', 10, 2)->nullable();
            $table->text('notas_cotizacion')->nullable();
            $table->timestamp('cotizada_at')->nullable();
            $table->text('datos_bancarios_pago')->nullable();
            $table->string('contrato_url', 500)->nullable();
            $table->timestamp('aceptada_cliente_at')->nullable();
            $table->timestamp('resuelta_at')->nullable();
            $table->text('motivo_rechazo')->nullable();

            $table->index(['usuario_id', 'estatus'], 'solicitudes_organizador_usuario_estatus_index');
            $table->index('estatus', 'solicitudes_organizador_estatus_index');
        });

        // Histórico: el estatus de las solicitudes previas refleja el resultado que ya tuvieron.
        DB::table('solicitudes_organizador')
            ->whereIn('usuario_id', DB::table('usuarios')->where('estatus_organizador', 'aprobado')->select('id'))
            ->update(['estatus' => 'aprobada']);
        DB::table('solicitudes_organizador')
            ->whereIn('usuario_id', DB::table('usuarios')->where('estatus_organizador', 'rechazado')->select('id'))
            ->update(['estatus' => 'rechazada']);

        Schema::create('solicitud_recintos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('solicitud_id')->constrained('solicitudes_organizador')->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('nombre');
            $table->string('ubicacion');
            $table->unsignedInteger('capacidad_declarada');
            $table->unsignedSmallInteger('filas');
            $table->unsignedSmallInteger('columnas');
            $table->string('tipo_escenario', 20)->default('frontal'); // frontal | centro
            $table->json('layout_json');                              // celdas {fila, columna, tipo}
            $table->enum('estatus_revision', ['pendiente', 'aprobado', 'rechazado'])->default('pendiente');
            $table->text('motivo_rechazo')->nullable();
            $table->foreignId('teatro_generado_id')->nullable()->constrained('teatros')->nullOnDelete();
            $table->timestamps();

            $table->index(['solicitud_id', 'estatus_revision'], 'solicitud_recintos_solicitud_revision_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitud_recintos');

        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->dropIndex('solicitudes_organizador_usuario_estatus_index');
            $table->dropIndex('solicitudes_organizador_estatus_index');
            $table->dropColumn([
                'tipo_solicitud', 'estatus', 'razon_social', 'regimen_fiscal', 'domicilio_fiscal', 'codigo_postal_fiscal',
                'representante_legal', 'correo_facturacion', 'constancia_fiscal_path', 'identificacion_oficial_path',
                'monto_anual_cotizado', 'comision_por_boleto_cotizada', 'notas_cotizacion', 'cotizada_at',
                'datos_bancarios_pago', 'contrato_url', 'aceptada_cliente_at', 'resuelta_at', 'motivo_rechazo',
            ]);
        });
        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->unique('usuario_id', 'solicitudes_organizador_usuario_id_unique');
        });
        Schema::table('solicitudes_organizador', function (Blueprint $table) {
            $table->dropIndex('solicitudes_organizador_usuario_id_index');
        });
    }
};
