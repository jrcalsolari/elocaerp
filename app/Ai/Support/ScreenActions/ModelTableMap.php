<?php

namespace App\Ai\Support\ScreenActions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ReflectionClass;
use Throwable;

/**
 * Tabela → model Eloquent, descoberto varrendo app/Models. Consultar pelo model mantém escopos globais
 * (filiais, tenant, soft delete, tipo do STI) que uma consulta crua à tabela perderia.
 */
class ModelTableMap
{
    /** @var array<string, class-string<Model>>|null */
    private static ?array $map = null;

    /**
     * @return class-string<Model>|null
     */
    public function modelFor(string $table): ?string
    {
        return $this->map()[$table] ?? null;
    }

    /**
     * @return array<string, class-string<Model>>
     */
    private function map(): array
    {
        if (self::$map !== null) {
            return self::$map;
        }

        $candidates = [];

        foreach (File::allFiles(app_path('Models')) as $file) {
            $relative = Str::of($file->getRelativePathname())->replace(['/', '.php'], ['\\', ''])->toString();
            $class = 'App\\Models\\'.$relative;

            try {
                if (! class_exists($class) || ! is_subclass_of($class, Model::class) || (new ReflectionClass($class))->isAbstract()) {
                    continue;
                }

                $candidates[(new $class)->getTable()][] = $class;
            } catch (Throwable) {
                continue;
            }
        }

        $map = [];

        foreach ($candidates as $table => $classes) {
            $expected = Str::studly(Str::singular($table));
            $map[$table] = collect($classes)->first(fn (string $class) => class_basename($class) === $expected)
                ?? collect($classes)->first(fn (string $class) => get_parent_class($class) === false || ! in_array(get_parent_class($class), $classes, true))
                ?? $classes[0];
        }

        return self::$map = $map;
    }
}
