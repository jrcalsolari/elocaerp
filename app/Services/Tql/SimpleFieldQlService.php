<?php

namespace App\Services\Tql;

use Illuminate\Database\Eloquent\Builder;

/**
 * Fachada do TQL genérico pra catálogos simples — mesma ideia de
 * TicketQueryService/TaskQueryService (liga lexer+parser reaproveitados a um
 * compilador), mas o compilador é montado na hora a partir do mapa de campos
 * do catálogo (SimpleFieldQlCompiler), já que cada catálogo tem seu próprio
 * conjunto de colunas em vez de um compilador fixo por domínio.
 */
class SimpleFieldQlService
{
    public function __construct(
        private readonly TqlLexer $lexer = new TqlLexer,
        private readonly TqlParser $parser = new TqlParser,
    ) {}

    /**
     * @param  array<string, array{column: string, kind: string, hasSlug?: bool}>  $fields
     */
    public function applySafely(Builder $base, ?string $tql, array $fields): Builder
    {
        $tql = trim((string) $tql);
        if ($tql === '') {
            return $base;
        }

        try {
            $tokens = $this->lexer->tokenize($tql);
            $ast = $this->parser->parse($tokens);

            return (new SimpleFieldQlCompiler($fields))->apply($base, $ast);
        } catch (TqlException $e) {
            return $base;
        }
    }

    /**
     * Igual a applySafely(), mas não engole erros de sintaxe — usada onde um
     * TQL inválido precisa virar uma mensagem de erro visível pro usuário em
     * vez de silenciosamente devolver a query sem filtro nenhum (ex.: filtro
     * de dados de um relatório, onde "sem filtro" e "filtro quebrado" não
     * podem parecer a mesma coisa).
     *
     * @param  array<string, array{column: string, kind: string, hasSlug?: bool}>  $fields
     * @return string|null mensagem de erro, ou null se o TQL é válido/vazio
     */
    public function validate(Builder $base, ?string $tql, array $fields): ?string
    {
        $tql = trim((string) $tql);
        if ($tql === '') {
            return null;
        }

        try {
            $tokens = $this->lexer->tokenize($tql);
            $ast = $this->parser->parse($tokens);
            (new SimpleFieldQlCompiler($fields))->apply(clone $base, $ast);

            return null;
        } catch (TqlException $e) {
            return $e->getMessage();
        }
    }
}
