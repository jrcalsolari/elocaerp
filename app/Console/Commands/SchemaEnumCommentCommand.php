<?php

namespace App\Console\Commands;

use App\Support\Schema\ColumnCommentBuilder;
use Illuminate\Console\Command;
use ReflectionEnum;

class SchemaEnumCommentCommand extends Command
{
    protected $signature = 'schema:enum-comment
                            {enum : Classe enum fully-qualified (ex.: App\\Enums\\PartnerType)}
                            {purpose? : Propósito de negócio em uma frase}';

    protected $description = 'Gera texto de comentário de coluna a partir de um BackedEnum PHP (dry-run)';

    public function handle(): int
    {
        $enumClass = $this->argument('enum');
        $purpose = $this->argument('purpose') ?? 'Valor codificado';

        if (! enum_exists($enumClass)) {
            $this->error("Enum [{$enumClass}] não encontrado.");

            return self::FAILURE;
        }

        $reflection = new ReflectionEnum($enumClass);
        $labelMethod = method_exists($enumClass, 'label') ? 'label' : '';

        $comment = $labelMethod !== ''
            ? ColumnCommentBuilder::forEnum($purpose, $enumClass, $labelMethod)
            : ColumnCommentBuilder::make($purpose)->enum($enumClass)->ref($enumClass)->build();

        $this->line($comment);
        $this->newLine();
        $this->comment('Cole em ->comment(...) na migration que cria a coluna.');

        return self::SUCCESS;
    }
}
