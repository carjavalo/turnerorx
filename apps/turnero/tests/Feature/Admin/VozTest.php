<?php

namespace Tests\Feature\Admin;

use App\Modules\Auth\Models\User;
use App\Modules\Catalog\Models\Caja;
use App\Modules\Catalog\Models\Servicio;
use App\Modules\Voice\Services\AudiosVoz;
use App\Modules\Voice\Services\SecuenciaVoz;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithSesionUnica;
use Tests\TestCase;

/**
 * Panel de voz (F4-V03). Trabaja sobre una copia mínima de los audios, nunca sobre
 * public/audio/voz.
 */
class VozTest extends TestCase
{
    use InteractsWithSesionUnica;
    use RefreshDatabase;

    private string $raiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->raiz = sys_get_temp_dir().'/voz-'.uniqid();
        foreach (['frases/turno', 'frases/dirigirse-caja-numero', 'letras/A', 'letras/C', 'numeros/1', 'numeros/2', 'numeros/3'] as $a) {
            File::ensureDirectoryExists(dirname("{$this->raiz}/{$a}.mp3"));
            File::put("{$this->raiz}/{$a}.mp3", 'ID3');
        }
        $this->app->instance(SecuenciaVoz::class, $voz = new SecuenciaVoz($this->raiz));
        $this->app->instance(AudiosVoz::class, new AudiosVoz($voz, $this->raiz));

        Servicio::factory()->create(['codigo' => 'AC']);
        Caja::factory()->create(['numero_caja' => 2]);
        $this->conSesionUnica(User::factory()->administrador()->create());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->raiz);
        parent::tearDown();
    }

    #[Test]
    public function informa_los_audios_que_faltan_hasta_el_numero_pedido(): void
    {
        $this->get('/admin/voz?hasta=3')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Admin/Voz/Index')
            ->where('faltantes', [])
            ->where('codigos', ['AC'])
            ->where('cajas', [2])
            ->where('conteo', ['frases' => 2, 'letras' => 2, 'numeros' => 3]));

        $this->get('/admin/voz?hasta=5')->assertInertia(fn (Assert $p) => $p->where('faltantes', ['numeros/4.mp3', 'numeros/5.mp3']));
    }

    #[Test]
    public function el_anuncio_de_prueba_devuelve_la_secuencia_y_lo_que_falta(): void
    {
        $this->getJson('/admin/voz/anuncio?codigo=AC&numero=4&caja=2')->assertOk()
            ->assertJsonPath('data.audio', ['/audio/voz/frases/turno.mp3', '/audio/voz/letras/A.mp3', '/audio/voz/letras/C.mp3', '/audio/voz/frases/dirigirse-caja-numero.mp3', '/audio/voz/numeros/2.mp3'])
            ->assertJsonPath('data.faltantes', ['numeros/4.mp3']);

        $this->getJson('/admin/voz/anuncio?codigo=<x>&numero=0&caja=2')->assertUnprocessable();
    }

    #[Test]
    public function sube_o_reemplaza_un_audio_solo_con_nombres_del_anuncio(): void
    {
        $mp3 = fn () => UploadedFile::fake()->createWithContent('grabacion.mp3', "ID3\x03\x00\x00\x00\x00\x00\x00".str_repeat("\xFF\xFB\x90\x00", 64));

        $this->post('/admin/voz/audios', ['ruta' => 'numeros/4.mp3', 'archivo' => $mp3()])->assertRedirect()->assertInertiaFlash('exito', 'Se agregó numeros/4.mp3.');
        $this->assertFileExists("{$this->raiz}/numeros/4.mp3");
        $this->post('/admin/voz/audios', ['ruta' => 'letras/A.mp3', 'archivo' => $mp3()])->assertInertiaFlash('exito', 'Se reemplazó letras/A.mp3.');

        foreach (['../../index.php', 'numeros/../x.mp3', 'letras/AB.mp3', 'otros/a.mp3', 'numeros/0.mp3'] as $ruta) {
            $this->post('/admin/voz/audios', ['ruta' => $ruta, 'archivo' => $mp3()])->assertSessionHasErrors('ruta');
        }
        $this->post('/admin/voz/audios', ['ruta' => 'numeros/5.mp3', 'archivo' => UploadedFile::fake()->createWithContent('x.php', '<?php echo 1;')])
            ->assertSessionHasErrors('archivo');
        $this->assertFileDoesNotExist("{$this->raiz}/numeros/5.mp3");
    }

    #[Test]
    public function solo_el_administrador(): void
    {
        $this->conSesionUnica(User::factory()->asesor()->create());
        $this->get('/admin/voz')->assertForbidden();
        $this->post('/admin/voz/audios', ['ruta' => 'numeros/4.mp3'])->assertForbidden();
    }
}
