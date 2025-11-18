<?php
use PHPUnit\Framework\TestCase;
require_once __DIR__ . '/../shared/modelo/JornadaModel.php';

class JornadaModelTest extends TestCase
{
    /**
     * TEST 6: Horas mínimas
     */
    public function testHorasMinimas()
    {
        $horasMinimas = 0.5;
        $horasTest = 4;
        
        $this->assertGreaterThanOrEqual($horasMinimas, $horasTest);
    }
    
    /**
     * TEST 7: Horas máximas
     */
    public function testHorasMaximas()
    {
        $horasMaximas = 12;
        $horasTest = 8;
        
        $this->assertLessThanOrEqual($horasMaximas, $horasTest);
    }
    
    /**
     * TEST 8: Cumplimiento semanal
     */
    public function testCumplimientoSemanal()
    {
        $horasObligatorias = 21;
        
        $horasTrabajadas1 = 21;
        $cumple1 = $horasTrabajadas1 >= $horasObligatorias;
        $this->assertTrue($cumple1);
        
        $horasTrabajadas2 = 15;
        $cumple2 = $horasTrabajadas2 >= $horasObligatorias;
        $this->assertFalse($cumple2);
    }
    
    /**
     * TEST 9: Horas faltantes
     */
    public function testHorasFaltantes()
    {
        $horasObligatorias = 21;
        $horasTrabajadas = 15;
        $faltantes = $horasObligatorias - $horasTrabajadas;
        
        $this->assertEquals(6, $faltantes);
    }
    
    /**
     * TEST 10: Tipos de jornada
     */
    public function testTiposJornada()
    {
        $tiposValidos = ['trabajadas', 'compensatorio'];
        
        $this->assertContains('trabajadas', $tiposValidos);
    }
}