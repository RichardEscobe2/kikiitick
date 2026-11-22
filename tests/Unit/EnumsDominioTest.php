<?php

namespace Tests\Unit;

use App\Enums\CategoriaEvento;
use App\Enums\EstatusSolicitud;
use App\Enums\Rol;
use App\Enums\TipoDocumento;
use App\Models\SolicitudOrganizador;
use PHPUnit\Framework\TestCase;

class EnumsDominioTest extends TestCase
{
    public function test_rol_incluye_acceso_y_coincide_con_los_valores_persistidos(): void
    {
        $this->assertSame(['admin', 'organizador', 'cliente', 'vendedor', 'acceso'], Rol::values());
        $this->assertTrue(Rol::Acceso->puedeValidarAccesos());
        $this->assertFalse(Rol::Vendedor->puedeValidarAccesos());
        $this->assertTrue(Rol::Vendedor->puedeVenderEnTaquilla());
        $this->assertFalse(Rol::Acceso->puedeVenderEnTaquilla());
    }

    public function test_estatus_solicitud_coincide_con_las_constantes_del_modelo(): void
    {
        $this->assertSame(SolicitudOrganizador::PENDIENTE_COTIZACION, EstatusSolicitud::PendienteCotizacion->value);
        $this->assertSame(SolicitudOrganizador::COTIZADA, EstatusSolicitud::Cotizada->value);
        $this->assertSame(SolicitudOrganizador::EN_ESPERA_PAGO, EstatusSolicitud::EnEsperaPago->value);
        $this->assertSame(SolicitudOrganizador::APROBADA, EstatusSolicitud::Aprobada->value);
        $this->assertSame(SolicitudOrganizador::RECHAZADA, EstatusSolicitud::Rechazada->value);
        $this->assertSame(SolicitudOrganizador::ABIERTAS, array_map(fn ($e) => $e->value, EstatusSolicitud::abiertas()));
    }

    public function test_transiciones_de_solicitud_replican_las_reglas_del_servicio(): void
    {
        $this->assertTrue(EstatusSolicitud::PendienteCotizacion->puedePasarA(EstatusSolicitud::Cotizada));
        $this->assertTrue(EstatusSolicitud::Cotizada->puedePasarA(EstatusSolicitud::Cotizada), 're-cotizar');
        $this->assertTrue(EstatusSolicitud::Cotizada->puedePasarA(EstatusSolicitud::EnEsperaPago));
        $this->assertTrue(EstatusSolicitud::EnEsperaPago->puedePasarA(EstatusSolicitud::Aprobada));
        $this->assertFalse(EstatusSolicitud::PendienteCotizacion->puedePasarA(EstatusSolicitud::Aprobada));
        $this->assertFalse(EstatusSolicitud::Cotizada->puedePasarA(EstatusSolicitud::Aprobada));
        foreach ([EstatusSolicitud::Aprobada, EstatusSolicitud::Rechazada] as $final) {
            $this->assertTrue($final->esFinal());
            $this->assertFalse($final->puedePasarA(EstatusSolicitud::Cotizada));
            $this->assertFalse($final->puedePasarA(EstatusSolicitud::Rechazada));
        }
        foreach (EstatusSolicitud::abiertas() as $abierto) {
            $this->assertTrue($abierto->puedePasarA(EstatusSolicitud::Rechazada));
        }
    }

    public function test_tipos_de_documento_y_categorias(): void
    {
        $this->assertSame(
            ['constancia_fiscal', 'identificacion_oficial', 'acta_constitutiva', 'contrato', 'comprobante_pago', 'firma_digital'],
            TipoDocumento::values()
        );
        $this->assertContains('StandUp', CategoriaEvento::values(), 'valor persistido por el wizard actual');
        $this->assertSame('Stand Up', CategoriaEvento::StandUp->etiqueta());
        $this->assertSame('Teatro', CategoriaEvento::Teatro->etiqueta());
        foreach (['Concierto', 'Teatro', 'Deportes', 'Conferencia', 'Otro'] as $existente) {
            $this->assertContains($existente, CategoriaEvento::values(), 'categorías ya usadas por datos y pruebas');
        }
    }
}
