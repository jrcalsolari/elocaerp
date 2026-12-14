<?php

namespace App\Support\Http;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * QA2-X-018: a busca de Baixas acha pelo que a lista mostra: observação da baixa, descrição do título, parceiro
 * (nome ou CPF/CNPJ) e número do documento de origem (ex.: "VEN-46", "Venda VEN-46", "Civil Sul").
 */
final class FinancialSettlementListSearch
{
    public static function apply(Builder $query, Request $request): void
    {
        $search = trim((string) $request->input('search', ''));

        if ($search === '') {
            return;
        }

        $like = '%'.$search.'%';
        $digits = preg_replace('/\D/', '', $search) ?? '';

        $query->where(function (Builder $q) use ($like, $digits) {
            $q->where('notes', 'like', $like)
                ->orWhereHas('title', function (Builder $title) use ($like, $digits) {
                    $title->where('description', 'like', $like)
                        ->orWhereHas('partner', function (Builder $partner) use ($like, $digits) {
                            $partner->where('name', 'like', $like)
                                ->orWhere('document', 'like', $like);

                            if (strlen($digits) >= 3) {
                                // QA2-FIN-007: o documento do parceiro está gravado com pontuação; compara só os dígitos.
                                $partner->orWhereRaw(self::documentDigitsSql().' like ?', ['%'.$digits.'%']);
                            }
                        })
                        ->orWhereHas('commercialDocument', fn (Builder $document) => $document->where('number', 'like', $like));
                });
        });
    }

    /**
     * `partners.document` só com dígitos (sem ponto, traço, barra, espaço e parênteses), portável entre MySQL e SQLite.
     */
    private static function documentDigitsSql(): string
    {
        $sql = 'COALESCE(partners.document, \'\')';

        foreach (['.', '-', '/', ' ', '(', ')'] as $character) {
            $sql = "REPLACE({$sql}, '{$character}', '')";
        }

        return $sql;
    }
}
