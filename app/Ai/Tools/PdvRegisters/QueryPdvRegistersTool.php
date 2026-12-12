<?php

namespace App\Ai\Tools\PdvRegisters;

use App\Ai\Tools\Concerns\AuthorizesErpTool;
use App\Models\PdvRegister;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class QueryPdvRegistersTool implements Tool
{
    use AuthorizesErpTool;

    public function description(): Stringable|string
    {
        return 'Lista caixas PDV cadastrados.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->checkPermission('settings.pdv_registers.view')) {
            return $error;
        }

        $search = trim((string) $request->string('search'));
        $query = PdvRegister::query()->with(['branch', 'financialAccount'])->orderBy('name');

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        $registers = $query->limit(25)->get();

        return $this->json([
            'total' => $registers->count(),
            'registers' => $registers->map(fn (PdvRegister $register) => [
                'id' => $register->id,
                'name' => $register->name,
                'code' => $register->code,
                'branch' => $register->branch?->name,
                'financial_account' => $register->financialAccount?->name,
                'active' => (bool) $register->active,
            ])->all(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Filtrar por nome ou código'),
        ];
    }
}
