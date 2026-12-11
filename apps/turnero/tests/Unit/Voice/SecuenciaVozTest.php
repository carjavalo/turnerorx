<?php

namespace Tests\Unit\Voice;

use App\Modules\Voice\Services\SecuenciaVoz;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SecuenciaVozTest extends TestCase
{
    private string $raiz;

    protected function setUp(): void
    {
        parent::setUp();
        $this->raiz = sys_get_temp_dir().'/voz-'.bin2hex(random_bytes(4));
        foreach (['frases/turno', 'frases/dirigirse-caja-numero', 'letras/A', 'letras/C', 'numeros/3', 'numeros/7', 'numeros/37', 'numeros/100'] as $archivo) {
            $carpeta = dirname("{$this->raiz}/{$archivo}");
            if (! is_dir($carpeta)) {
                mkdir($carpeta, 0777, true);
            }
            touch("{$this->raiz}/{$archivo}.mp3");
        }
    }

    protected function tearDown(): void
    {
        foreach (glob("{$this->raiz}/*/*.mp3") ?: [] as $f) {
            unlink($f);
        }
        foreach (glob("{$this->raiz}/*") ?: [] as $d) {
            rmdir($d);
        }
        rmdir($this->raiz);
        parent::tearDown();
    }

    #[Test]
    public function deletrea_el_codigo_y_anuncia_numero_y_caja(): void
    {
        $this->assertSame(
            ['/audio/voz/frases/turno.mp3', '/audio/voz/letras/A.mp3', '/audio/voz/letras/C.mp3', '/audio/voz/numeros/7.mp3', '/audio/voz/frases/dirigirse-caja-numero.mp3', '/audio/voz/numeros/3.mp3'],
            (new SecuenciaVoz($this->raiz))->anuncio('ac', 7, 3),
        );
    }

    #[Test]
    public function arma_los_numeros_mayores_a_cien_con_centenas(): void
    {
        $voz = new SecuenciaVoz($this->raiz);

        $this->assertContains('/audio/voz/numeros/100.mp3', $voz->anuncio('A', 137, 3));
        $this->assertContains('/audio/voz/numeros/37.mp3', $voz->anuncio('A', 137, 3));
        $this->assertSame([], $voz->faltantes('A', 137, 3));
    }

    #[Test]
    public function omite_e_informa_los_audios_que_faltan(): void
    {
        $voz = new SecuenciaVoz($this->raiz);

        $this->assertSame(['letras/B.mp3', 'numeros/200.mp3', 'numeros/5.mp3'], $voz->faltantes('AB', 205, 3));
        $this->assertNotContains('/audio/voz/letras/B.mp3', $voz->anuncio('AB', 7, 3));
    }
}
