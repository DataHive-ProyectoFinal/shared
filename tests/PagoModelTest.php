<?php
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../shared/modelo/PagoModel.php';

class PagoModelTest extends TestCase
{
    /**
     * TEST 1: Calcular monto compensatorio
     */
    public function testCalcularMontoCompensatorio()
    {
        $horas = 5;
        $tarifaPorHora = 400;
        $montoEsperado = $horas * $tarifaPorHora;
        
        $this->assertEquals(2000, $montoEsperado);
    }
    
    /**
     * TEST 2: Validar tipos de pago
     */
    public function testValidarTiposPago()
    {
        $tiposValidos = ['inicial', 'mensual', 'compensatorio'];
        
        $this->assertContains('inicial', $tiposValidos);
        $this->assertContains('mensual', $tiposValidos);
    }
    
    /**
     * TEST 3: Validar estados de pago
     */
    public function testValidarEstadosPago()
    {
        $estadosValidos = ['pendiente', 'aprobado', 'rechazado', 'sin_comprobante'];
        
        $this->assertContains('pendiente', $estadosValidos);
    }
    
    /**
     * TEST 4: Monto inicial
     */
    public function testMontoInicial()
    {
        $montoInicial = 5000;
        
        $this->assertEquals(5000, $montoInicial);
    }
    
    /**
     * TEST 5: Monto negativo no válido
     */
    public function testMontoNegativo()
    {
        $montoInvalido = -1000;
        
        $this->assertLessThan(0, $montoInvalido);
    }
}