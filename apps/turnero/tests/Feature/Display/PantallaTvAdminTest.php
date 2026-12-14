<?php

namespace Tests\Feature\Display;

use App\Modules\Auth\Models\User;
use App\Modules\Display\Models\ConfiguracionTv;
use App\Modules\Display\Models\Multimedia;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * F4-D03 y F4-D04: barra de avisos y multimedia de la TV.
 */
class PantallaTvAdminTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->conSesionUnica(User::factory()->administrador()->create());
    }

    private function subir(string $nombre, ?UploadedFile $archivo = null): void
    {
        $this->post('/admin/tv/multimedia', [
            // PNG real de 1×1: el tipo se detecta por el contenido (este PHP no trae GD).
            'archivo' => $archivo ?? UploadedFile::fake()->createWithContent("{$nombre}.png", (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==')),
            'nombre' => $nombre,
            'duracion' => 8,
        ])->assertSessionHasNoErrors();
    }

    #[Test]
    public function guarda_la_barra_de_avisos_y_la_tv_la_recibe(): void
    {
        $this->get('/admin/tv')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Tv/Index')
            ->where('barra.mensaje', ConfiguracionTv::MENSAJE_POR_DEFECTO));

        $this->put('/admin/tv/avisos', ['activo' => true, 'mensaje' => '  Horario: 6 a 18  ', 'velocidad' => 40])->assertSessionHasNoErrors();
        $this->put('/admin/tv/avisos', ['activo' => true, 'mensaje' => '', 'velocidad' => 2])->assertSessionHasErrors(['mensaje', 'velocidad']);

        $this->getJson('/tv/estado')
            ->assertJsonPath('data.pantalla.aviso.mensaje', 'Horario: 6 a 18')
            ->assertJsonPath('data.pantalla.aviso.velocidad', 40);
    }

    #[Test]
    public function sube_ordena_pausa_y_elimina_multimedia(): void
    {
        $this->subir('Lavado de manos');
        $this->subir('Horarios');
        [$primero, $segundo] = Multimedia::query()->orderBy('orden')->get()->all();
        Storage::disk('local')->assertExists($primero->archivo);

        $this->post("/admin/tv/multimedia/{$segundo->id}/orden", ['direccion' => 'arriba']);
        $this->assertSame(['Horarios', 'Lavado de manos'], Multimedia::query()->orderBy('orden')->pluck('nombre')->all());

        $this->put("/admin/tv/multimedia/{$primero->id}", ['nombre' => 'Lavado de manos', 'duracion' => 8, 'activo' => false]);
        $this->getJson('/tv/estado')->assertJsonCount(1, 'data.pantalla.multimedia')->assertJsonPath('data.pantalla.multimedia.0.nombre', 'Horarios');
        $this->get("/tv/multimedia/{$primero->id}")->assertNotFound();
        $this->get("/tv/multimedia/{$segundo->id}")->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->delete("/admin/tv/multimedia/{$primero->id}");
        // A la Papelera: deja la TV pero el archivo se conserva para poder restaurarlo.
        Storage::disk('local')->assertExists($primero->archivo);
        $this->assertSoftDeleted($primero);
        $this->assertSame(1, Multimedia::query()->count());
        $this->getJson('/tv/estado')->assertJsonCount(1, 'data.pantalla.multimedia');
    }

    #[Test]
    public function rechaza_formatos_que_la_tv_no_reproduce(): void
    {
        $this->post('/admin/tv/multimedia', ['archivo' => UploadedFile::fake()->create('video.avi', 100, 'video/x-msvideo'), 'nombre' => 'X', 'duracion' => 8])
            ->assertSessionHasErrors('archivo');
        $this->assertSame(0, Multimedia::query()->count());
    }

    #[Test]
    public function solo_el_administrador_configura_la_tv(): void
    {
        $this->conSesionUnica(User::factory()->asesor()->create());

        $this->get('/admin/tv')->assertForbidden();
    }
}
