<?php

namespace App\Services\Tql;

/**
 * Parser recursivo-descendente do TQL. Produz uma AST em arrays.
 *
 * Gramática (subconjunto):
 *   query      := orExpr? (ORDER BY orderList)? EOF
 *   orExpr     := andExpr (OR andExpr)*
 *   andExpr    := unary (AND unary)*
 *   unary      := NOT unary | '(' orExpr ')' | condition
 *   condition  := IDENT operator (value | list)?
 *   operator   := = | != | > | < | >= | <= | ~ | ^ | $ | IN | NOT IN | BETWEEN | IS [NOT] EMPTY
 *   value      := string | number | ident | func
 *   func       := IDENT '(' ')'
 */
class TqlParser
{
    /** @var array<int, array{type:string, value:mixed, pos:int}> */
    private array $tokens = [];

    private int $pos = 0;

    /**
     * @param  array<int, array{type:string, value:mixed, pos:int}>  $tokens
     * @return array{where: ?array, order: array<int, array{field:string, dir:string}>}
     */
    public function parse(array $tokens): array
    {
        $this->tokens = $tokens;
        $this->pos = 0;

        $where = null;
        if (! $this->isOrderBy() && ! $this->check('eof')) {
            $where = $this->parseOr();
        }

        $order = [];
        if ($this->isOrderBy()) {
            $order = $this->parseOrder();
        }

        $this->expect('eof');

        return ['where' => $where, 'order' => $order];
    }

    private function parseOr(): array
    {
        $node = $this->parseAnd();
        while ($this->checkKeyword('OR')) {
            $this->next();
            $node = ['type' => 'or', 'left' => $node, 'right' => $this->parseAnd()];
        }

        return $node;
    }

    private function parseAnd(): array
    {
        $node = $this->parseUnary();
        while ($this->checkKeyword('AND')) {
            $this->next();
            $node = ['type' => 'and', 'left' => $node, 'right' => $this->parseUnary()];
        }

        return $node;
    }

    private function parseUnary(): array
    {
        if ($this->checkKeyword('NOT')) {
            $this->next();

            return ['type' => 'not', 'expr' => $this->parseUnary()];
        }

        if ($this->check('lparen')) {
            $this->next();
            $node = $this->parseOr();
            $this->expect('rparen');

            return $node;
        }

        return $this->parseCondition();
    }

    private function parseCondition(): array
    {
        $fieldTok = $this->expect('ident');
        $field = strtolower($fieldTok['value']);

        // IS [NOT] EMPTY
        if ($this->checkKeyword('IS')) {
            $this->next();
            $negated = false;
            if ($this->checkKeyword('NOT')) {
                $this->next();
                $negated = true;
            }
            $this->expectKeyword('EMPTY');

            return ['type' => 'cond', 'field' => $field, 'op' => $negated ? 'IS NOT EMPTY' : 'IS EMPTY', 'value' => null];
        }

        // NOT IN
        if ($this->checkKeyword('NOT')) {
            $this->next();
            $this->expectKeyword('IN');

            return ['type' => 'cond', 'field' => $field, 'op' => 'NOT IN', 'value' => $this->parseList()];
        }

        // IN | IN MONTH (...)
        if ($this->checkKeyword('IN')) {
            $this->next();

            if ($this->checkKeyword('MONTH')) {
                $this->next();
                $list = $this->parseList();
                if (count($list['items']) !== 1) {
                    throw new TqlException("IN MONTH exige exatamente um valor para '{$field}'.");
                }

                return ['type' => 'cond', 'field' => $field, 'op' => 'IN MONTH', 'value' => $list];
            }

            return ['type' => 'cond', 'field' => $field, 'op' => 'IN', 'value' => $this->parseList()];
        }

        // BETWEEN (start, end)
        if ($this->checkKeyword('BETWEEN')) {
            $this->next();
            $list = $this->parseList();
            if (count($list['items']) !== 2) {
                throw new TqlException("BETWEEN exige exatamente dois valores para '{$field}'.");
            }

            return ['type' => 'cond', 'field' => $field, 'op' => 'BETWEEN', 'value' => $list];
        }

        // Operadores simples
        $opTok = $this->expect('op');

        return ['type' => 'cond', 'field' => $field, 'op' => $opTok['value'], 'value' => $this->parseValue()];
    }

    private function parseList(): array
    {
        $this->expect('lparen');
        $items = [$this->parseValue()];
        while ($this->check('comma')) {
            $this->next();
            $items[] = $this->parseValue();
        }
        $this->expect('rparen');

        return ['kind' => 'list', 'items' => $items];
    }

    private function parseValue(): array
    {
        $tok = $this->peek();

        if ($tok['type'] === 'string') {
            $this->next();

            return ['kind' => 'string', 'value' => $tok['value']];
        }

        if ($tok['type'] === 'number') {
            $this->next();

            return ['kind' => 'number', 'value' => $tok['value']];
        }

        if ($tok['type'] === 'ident') {
            $this->next();
            // Função: ident '(' ')'
            if ($this->check('lparen')) {
                $this->next();
                $this->expect('rparen');

                return ['kind' => 'func', 'name' => strtolower($tok['value'])];
            }

            return ['kind' => 'string', 'value' => $tok['value']];
        }

        throw new TqlException("Valor esperado na posição {$tok['pos']}.");
    }

    private function parseOrder(): array
    {
        $this->expectKeyword('ORDER');
        $this->expectKeyword('BY');

        $items = [$this->parseOrderItem()];
        while ($this->check('comma')) {
            $this->next();
            $items[] = $this->parseOrderItem();
        }

        return $items;
    }

    private function parseOrderItem(): array
    {
        $field = strtolower($this->expect('ident')['value']);
        $dir = 'asc';
        if ($this->checkKeyword('ASC') || $this->checkKeyword('DESC')) {
            $dir = strtolower($this->next()['value']);
        }

        return ['field' => $field, 'dir' => $dir];
    }

    // --- Helpers de cursor ---

    private function peek(): array
    {
        return $this->tokens[$this->pos];
    }

    private function next(): array
    {
        return $this->tokens[$this->pos++];
    }

    private function check(string $type): bool
    {
        return $this->peek()['type'] === $type;
    }

    private function checkKeyword(string $kw): bool
    {
        $t = $this->peek();

        return $t['type'] === 'keyword' && $t['value'] === $kw;
    }

    private function isOrderBy(): bool
    {
        return $this->checkKeyword('ORDER');
    }

    private function expect(string $type): array
    {
        if (! $this->check($type)) {
            $t = $this->peek();

            throw new TqlException("Esperado '{$type}' mas veio '{$t['type']}' na posição {$t['pos']}.");
        }

        return $this->next();
    }

    private function expectKeyword(string $kw): array
    {
        if (! $this->checkKeyword($kw)) {
            $t = $this->peek();

            throw new TqlException("Esperada palavra-chave '{$kw}' na posição {$t['pos']}.");
        }

        return $this->next();
    }
}
