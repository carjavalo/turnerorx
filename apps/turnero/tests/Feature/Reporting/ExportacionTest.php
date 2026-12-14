<?php

namespace Tests\Feature\Reporting;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\NonPresencial\Models\SesionNoPresencial;
use App\Modules\Queue\Enums\EstadoTurno;
use App\Modules\Queue\Models\Turno;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * Exportación de reportes a Excel (F4-R04) y PDF (F4-R03).
 */
class ExportacionTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private Servicio $citas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-11 08:00'));
        $this->citas = Servicio::factory()->create(['codigo' => 'AC', 'nombre' => 'Citas']);
        $asesor = User::factory()->asesor()->create(['nombre_completo' => 'Ana Asesora']);
        $caja = Caja::factory()->create(['numero_caja' => 3]);

        Turno::factory()->create([
            'servicio_id' => $this->citas->id, 'numero' => 1, 'estado' => EstadoTurno::Atendido,
            'asesor_id' => $asesor->id, 'caja_id' => $caja->id, 'fecha_llamado' => now()->addMinutes(10),
            'fecha_finalizacion' => now()->addMinutes(14), 'duracion_atencion' => 240,
            'observaciones' => '=HYPERLINK("http://malo.test","clic")',
        ]);
        Turno::factory()->create(['servicio_id' => $this->citas->id, 'numero' => 2, 'prioridad' => 5]);
        SesionNoPresencial::query()->create([
            'user_id' => $asesor->id, 'actividad' => 'Correo', 'gmail_message_id' => 'm1', 'asunto' => 'Solicitud de cita',
            'fecha_recepcion_correo' => now()->subMinutes(20), 'inicio' => now(), 'fin' => now()->addMinutes(5),
            'duracion_segundos' => 300, 'espera_segundos' => 1200, 'resolucion_segundos' => 1500,
        ]);
        $this->conSesionUnica(User::factory()->administrador()->create());
    }

    #[Test]
    public function el_excel_trae_las_hojas_del_reporte_con_tiempos_y_texto_seguro(): void
    {
        $respuesta = $this->get('/admin/reportes/exportar/excel?desde=2026-12-11&hasta=2026-12-11')->assertOk();
        $this->assertInstanceOf(BinaryFileResponse::class, $respuesta->baseResponse);
        $this->assertStringContainsString('reporte-turnos_2026-12-11_2026-12-11.xlsx', (string) $respuesta->headers->get('Content-Disposition'));

        $libro = IOFactory::load($respuesta->baseResponse->getFile()->getPathname());
        $this->assertSame(['Resumen', 'Por día', 'Por servicio', 'Por asesor', 'No presencial', 'Correos', 'Turnos'], $libro->getSheetNames());

        $resumen = $libro->getSheetByName('Resumen');
        $this->assertNotNull($resumen);
        $this->assertSame('Turnos', $resumen->getCell('A6')->getValue());
        $this->assertSame(2, $resumen->getCell('B6')->getValue());
        $this->assertSame('Atendidos', $resumen->getCell('A7')->getValue());

        $turnos = $libro->getSheetByName('Turnos');
        $this->assertNotNull($turnos);
        $this->assertSame(3, $turnos->getHighestDataRow());
        $this->assertSame('AC-001', $turnos->getCell('A2')->getValue());
        $this->assertSame('Ana Asesora', $turnos->getCell('D2')->getValue());
        $this->assertSame('Caja 3', $turnos->getCell('E2')->getValue());
        $this->assertEqualsWithDelta(600 / 86400, $turnos->getCell('K2')->getValue(), 1e-9);
        $this->assertSame('[h]:mm:ss', $turnos->getStyle('L2')->getNumberFormat()->getFormatCode());
        $this->assertSame('Sí', $turnos->getCell('G3')->getValue());
        $this->assertSame(DataType::TYPE_STRING, $turnos->getCell('M2')->getDataType(), 'Una observación con «=» no es fórmula.');

        $correos = $libro->getSheetByName('Correos');
        $this->assertNotNull($correos);
        $this->assertSame('Llegó a la bandeja', $correos->getCell('C1')->getValue());
        $this->assertSame('Solicitud de cita', $correos->getCell('B2')->getValue());
        $this->assertEqualsWithDelta(1200 / 86400, $correos->getCell('F2')->getValue(), 1e-9);
        $this->assertEqualsWithDelta(300 / 86400, $correos->getCell('G2')->getValue(), 1e-9);
        $this->assertEqualsWithDelta(1500 / 86400, $correos->getCell('H2')->getValue(), 1e-9);
        $this->assertSame('dd/mm/yyyy hh:mm', $correos->getStyle('C2')->getNumberFormat()->getFormatCode());

        $porAsesor = $libro->getSheetByName('Por asesor');
        $this->assertSame('Ana Asesora', $porAsesor?->getCell('A2')->getValue());
        $libro->disconnectWorksheets();
    }

    #[Test]
    public function el_pdf_se_descarga_con_el_mismo_filtro(): void
    {
        $respuesta = $this->get("/admin/reportes/exportar/pdf?desde=2026-12-11&hasta=2026-12-11&servicios[]={$this->citas->id}")->assertOk();

        $this->assertSame('application/pdf', $respuesta->headers->get('Content-Type'));
        $this->assertStringContainsString('reporte-turnos_2026-12-11_2026-12-11.pdf', (string) $respuesta->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', (string) $respuesta->getContent());
    }

    #[Test]
    public function solo_el_administrador_exporta_y_solo_en_excel_o_pdf(): void
    {
        $this->get('/admin/reportes/exportar/csv')->assertNotFound();

        $this->conSesionUnica(User::factory()->asesor()->create());
        $this->get('/admin/reportes/exportar/excel')->assertForbidden();
    }
}
