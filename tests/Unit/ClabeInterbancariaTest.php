<?php

namespace Tests\Unit;

use App\Rules\ClabeInterbancaria;
use PHPUnit\Framework\TestCase;

class ClabeInterbancariaTest extends TestCase
{
    public function test_acepta_una_clabe_con_digito_verificador_correcto(): void
    {
        $this->assertTrue(ClabeInterbancaria::esValida('002010077777777771'), 'ejemplo oficial de Banxico');
        $this->assertTrue(ClabeInterbancaria::esValida('012180001234567899'));
    }

    public function test_rechaza_longitud_caracteres_y_digito_verificador_incorrectos(): void
    {
        foreach (['', '00201007777777777', '0020100777777777712', '00201007777777777A', '002010077777777772', '012180001234567891'] as $mala) {
            $this->assertFalse(ClabeInterbancaria::esValida($mala), "«{$mala}» no debería ser válida");
        }
    }
}
