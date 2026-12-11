<?php

namespace Tests\Unit;

use PhpToken;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Hace cumplir la matriz de dependencias entre módulos (ARCHITECTURE.md §4.3, ADR-07, P-04).
 *
 * Dentro de app/Modules/<Módulo> y app/Shared solo se puede referenciar, del espacio App\,
 * el propio módulo, App\Shared y los módulos permitidos por la matriz. Cualquier otro
 * espacio App\ (Http, Models, Providers, otros módulos) es una violación.
 */
class ArchitectureTest extends TestCase
{
    /**
     * Módulo => módulos de los que puede depender (además de sí mismo).
     * Cambiar esta matriz exige actualizar ARCHITECTURE.md §4.3 y registrar la decisión.
     *
     * @var array<string, list<string>>
     */
    private const MATRIX = [
        'Shared' => [],
        'Auth' => ['Shared'],
        'Catalog' => ['Shared', 'Auth'],
        'NonPresencial' => ['Shared', 'Auth'],
        'Queue' => ['Shared', 'Catalog'],
        'Voice' => ['Shared'],
        'Display' => ['Shared', 'Queue', 'Catalog', 'Voice'],
        'Reporting' => ['Shared', 'Auth', 'Catalog', 'Queue', 'NonPresencial'],
        'Support' => ['Shared', 'Auth'],
    ];

    #[Test]
    public function cada_carpeta_de_modulo_esta_declarada_en_la_matriz(): void
    {
        $folders = array_map(
            fn (string $path): string => basename($path),
            glob($this->appPath('Modules/*'), GLOB_ONLYDIR) ?: [],
        );
        sort($folders);

        $declared = array_values(array_diff(array_keys(self::MATRIX), ['Shared']));
        sort($declared);

        $this->assertSame($declared, $folders, 'Las carpetas de app/Modules deben coincidir con la matriz de dependencias.');
        $this->assertDirectoryExists($this->appPath('Shared'));
    }

    #[Test]
    public function la_matriz_solo_referencia_modulos_declarados_y_es_aciclica(): void
    {
        foreach (self::MATRIX as $module => $dependencies) {
            foreach ($dependencies as $dependency) {
                $this->assertArrayHasKey($dependency, self::MATRIX, "{$module} depende de un módulo no declarado: {$dependency}.");
                $this->assertNotSame($module, $dependency, "{$module} no debe declararse como dependencia de sí mismo.");
            }
        }

        $this->assertSame([], $this->findCycles(), 'La matriz de dependencias no debe tener ciclos.');
    }

    #[Test]
    public function los_modulos_solo_dependen_de_lo_que_permite_la_matriz(): void
    {
        $violations = [];

        foreach (array_keys(self::MATRIX) as $module) {
            $root = $module === 'Shared' ? $this->appPath('Shared') : $this->appPath("Modules/{$module}");

            foreach ($this->phpFilesIn($root) as $file) {
                $code = (string) file_get_contents($file);

                foreach ($this->violationsIn($module, $code) as $violation) {
                    $violations[] = $this->relativePath($file).': '.$violation;
                }
            }
        }

        $this->assertSame([], $violations, "Dependencias no permitidas entre módulos:\n".implode("\n", $violations));
    }

    #[Test]
    public function el_detector_reconoce_dependencias_prohibidas_y_permitidas(): void
    {
        $code = <<<'PHP'
            <?php

            namespace App\Modules\Queue\Actions;

            use App\Modules\Catalog\Models\Caja;
            use App\Modules\NonPresencial\Models\Sesion;
            use App\Shared\Contracts\AsesorAvailabilityContract;
            use App\Http\Controllers\Controller;
            use Illuminate\Support\Facades\DB;

            final class LlamarSiguiente
            {
                public function __invoke(): void
                {
                    \App\Models\User::query();
                    \App\Modules\Queue\Models\Turno::query();
                }
            }
            PHP;

        $this->assertSame([
            'App\Modules\NonPresencial\Models\Sesion (NonPresencial)',
            'App\Http\Controllers\Controller (fuera de módulos)',
            'App\Models\User (fuera de módulos)',
        ], $this->violationsIn('Queue', $code));

        $this->assertSame(
            ['App\Modules (import agrupado: usar un use por clase)'],
            $this->violationsIn('Display', "<?php\nuse App\\Modules\\{Queue\\Models\\Turno, Voice\\X};"),
        );

        $this->assertSame(
            ['App\Modules (import agrupado: usar un use por clase)'],
            $this->violationsIn('Queue', "<?php\nuse App\\{Modules\\NonPresencial\\Models\\Sesion};"),
        );

        $this->assertSame(
            ['App\Modules\NonPresencial\Support\fn_ayuda (NonPresencial)'],
            $this->violationsIn('Queue', "<?php\nuse function App\\Modules\\NonPresencial\\Support\\fn_ayuda;"),
        );
    }

    /**
     * @return list<string>
     */
    private function violationsIn(string $module, string $code): array
    {
        $allowed = [$module, ...self::MATRIX[$module]];
        $violations = [];

        foreach ($this->referencedAppNames($code) as $name) {
            $target = $this->moduleOf($name);

            if ($target === null) {
                $violations[] = "{$name} (fuera de módulos)";
            } elseif ($target === '') {
                $violations[] = "{$name} (import agrupado: usar un use por clase)";
            } elseif (! in_array($target, $allowed, true)) {
                $violations[] = "{$name} ({$target})";
            }
        }

        return array_values(array_unique($violations));
    }

    /**
     * Nombres calificados del espacio App\ que aparecen en el código (imports y nombres completos).
     *
     * @return list<string>
     */
    private function referencedAppNames(string $code): array
    {
        $names = [];
        $tokens = array_values(array_filter(
            PhpToken::tokenize($code),
            fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));

        foreach ($tokens as $i => $token) {
            // `use App\{Modules\X\Y, ...};` llega como "App" + "\" + "{": no se sabe a qué módulo apunta.
            if ($token->is(T_STRING) && $token->text === 'App'
                && ($tokens[$i + 1] ?? null)?->is(T_NS_SEPARATOR)
                && ($tokens[$i + 2] ?? null)?->text === '{') {
                $names[] = 'App\\Modules';

                continue;
            }

            if (! $token->is([T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED])) {
                continue;
            }

            $name = ltrim($token->text, '\\');

            if (str_starts_with($name, 'App\\')) {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Módulo al que pertenece un nombre: el nombre del módulo, 'Shared', '' si es ambiguo
     * (import agrupado sobre App\Modules) o null si está fuera de módulos.
     */
    private function moduleOf(string $name): ?string
    {
        $parts = explode('\\', $name);

        if (($parts[1] ?? null) === 'Shared') {
            return 'Shared';
        }

        if (($parts[1] ?? null) === 'Modules') {
            return $parts[2] ?? '';
        }

        return null;
    }

    /**
     * Ciclos encontrados, como texto "A -> B -> A" y sin repetir.
     *
     * @return list<string>
     */
    private function findCycles(): array
    {
        $cycles = [];

        $visit = function (string $module, array $path) use (&$visit, &$cycles): void {
            if (in_array($module, $path, true)) {
                $cycle = array_slice($path, (int) array_search($module, $path, true));
                sort($cycle);
                $cycles[implode(',', $cycle)] = implode(' -> ', [...array_slice($path, (int) array_search($module, $path, true)), $module]);

                return;
            }

            foreach (self::MATRIX[$module] ?? [] as $dependency) {
                $visit($dependency, [...$path, $module]);
            }
        };

        foreach (array_keys(self::MATRIX) as $module) {
            $visit($module, []);
        }

        return array_values($cycles);
    }

    /**
     * @return list<string>
     */
    private function phpFilesIn(string $root): array
    {
        if (! is_dir($root)) {
            return [];
        }

        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    private function appPath(string $path): string
    {
        return dirname(__DIR__, 2).'/app/'.$path;
    }

    private function relativePath(string $file): string
    {
        return str_replace('\\', '/', substr($file, strlen(dirname(__DIR__, 2)) + 1));
    }
}
