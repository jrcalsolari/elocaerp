<?php

namespace Database\Seeders\Demo;

use App\Enums\PartnerType;
use App\Models\Partner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DemoPartnersVolumeSeeder extends Seeder
{
    use GeneratesBrazilianDemoDocuments;

    /** @var list<string> */
    private array $clientPjPrefixes = [
        'Construtora', 'Edifica', 'Incorporadora', 'Engenharia', 'Obras', 'Reformas', 'Projetos',
        'Urban', 'Civil', 'Mega Obra', 'Horizonte', 'Fundacao', 'Estrutura', 'Concreto', 'Alvenaria',
    ];

    /** @var list<string> */
    private array $clientPjSuffixes = [
        'Horizonte', 'Norte', 'Sul', 'Leste', 'Oeste', 'Prime', 'Max', 'Pro', 'Master', 'Total',
        'Brasil', 'Paulista', 'Campinas', 'Guarulhos', 'Alpha', 'Beta', 'Gamma', 'Delta', 'Sigma',
    ];

    /** @var list<string> */
    private array $personFirstNames = [
        'João', 'Maria', 'Carlos', 'Ana', 'Pedro', 'Lucia', 'Roberto', 'Fernanda', 'Marcos', 'Juliana',
        'Ricardo', 'Patricia', 'Felipe', 'Camila', 'André', 'Beatriz', 'Paulo', 'Renata', 'Lucas', 'Amanda',
    ];

    /** @var list<string> */
    private array $personLastNames = [
        'Silva', 'Santos', 'Oliveira', 'Souza', 'Lima', 'Pereira', 'Costa', 'Ferreira', 'Almeida', 'Ribeiro',
        'Carvalho', 'Gomes', 'Martins', 'Araújo', 'Barbosa', 'Rocha', 'Dias', 'Nunes', 'Mendes', 'Freitas',
    ];

    /** @var list<string> */
    private array $cities = [
        'São Paulo', 'Campinas', 'Guarulhos', 'Sorocaba', 'Ribeirão Preto', 'Santos', 'Osasco', 'Santo André',
    ];

    public function run(DemoConstructionRentalContext $context): void
    {
        $this->ensureRoleCount('is_client', 40, fn (int $i) => $this->clientRecord($i), $context->clients);
        $this->ensureRoleCount('is_lead', 25, fn (int $i) => $this->leadRecord($i), $context->leads);
        $this->ensureRoleCount('is_supplier', 25, fn (int $i) => $this->supplierRecord($i), $context->suppliers);
        $this->ensureRoleCount('is_carrier', 20, fn (int $i) => $this->carrierRecord($i), $context->carriers);
        $this->ensureRoleCount('is_employee', 20, fn (int $i) => $this->employeeRecord($i), $context->employees);
        $this->ensureRoleCount('is_representative', 20, fn (int $i) => $this->representativeRecord($i), $context->representatives);

        Partner::query()->where('is_client', true)->each(fn (Partner $partner) => $this->ensurePartnerDetails($partner));
        Partner::query()->where('is_supplier', true)->each(fn (Partner $partner) => $this->ensurePartnerDetails($partner));
    }

    /**
     * @param  Collection<int, Partner>  $collection
     */
    private function ensureRoleCount(string $flag, int $target, callable $factory, $collection): void
    {
        $existing = Partner::query()->where($flag, true)->get();
        $collection->push(...$existing);

        $index = Partner::query()->count() + 100;

        while ($existing->count() < $target) {
            $data = $factory($index);
            $document = $data['document'] ?? null;

            if ($document && Partner::query()->where('document_digits', preg_replace('/\D/', '', $document))->exists()) {
                $index++;

                continue;
            }

            $partner = Partner::query()->create(array_merge($data, [
                'uuid' => (string) Str::uuid(),
                $flag => true,
            ]));

            $this->ensurePartnerDetails($partner);
            $existing->push($partner);
            $collection->push($partner);
            $index++;
        }
    }

    /** @return array<string, mixed> */
    private function clientRecord(int $index): array
    {
        if ($index % 3 === 0) {
            $name = $this->personFirstNames[$index % count($this->personFirstNames)]
                .' '.$this->personLastNames[$index % count($this->personLastNames)];

            return [
                'type' => PartnerType::Pf,
                'name' => $name,
                'legal_name' => $name,
                'document' => $this->demoCpf(2000 + $index),
                'email' => 'cliente.pf'.$index.'@demo.obrafacil.test',
                'phone' => '119'.str_pad((string) (70000000 + $index), 8, '0', STR_PAD_LEFT),
                'status' => $index % 11 === 0 ? 'inactive' : 'active',
                'is_client' => true,
            ];
        }

        $prefix = $this->clientPjPrefixes[$index % count($this->clientPjPrefixes)];
        $suffix = $this->clientPjSuffixes[($index + 3) % count($this->clientPjSuffixes)];
        $trade = $prefix.' '.$suffix;

        return [
            'type' => PartnerType::Pj,
            'name' => $trade.' Ltda',
            'legal_name' => $trade.' Ltda',
            'trade_name' => $trade,
            'document' => $this->demoCnpj(100 + $index),
            'email' => 'contato'.($index).'@'.strtolower(str_replace(' ', '', $suffix)).'.demo.test',
            'phone' => '113'.str_pad((string) (3000000 + $index), 7, '0', STR_PAD_LEFT),
            'status' => $index % 13 === 0 ? 'inactive' : 'active',
            'is_client' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function leadRecord(int $index): array
    {
        $name = 'Lead Obra '.($index);

        return [
            'type' => PartnerType::Pj,
            'name' => $name,
            'legal_name' => $name,
            'email' => 'lead'.$index.'@demo.obrafacil.test',
            'phone' => '119'.str_pad((string) (80000000 + $index), 8, '0', STR_PAD_LEFT),
            'status' => 'active',
            'is_lead' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function supplierRecord(int $index): array
    {
        $names = [
            'Máquinas Pesadas SP', 'Andaimes Brasil', 'Ferramentas Pro', 'Geradores Max',
            'Compactação Total', 'Bombeamento Express', 'Escoras Nacional', 'Betoneiras Center',
            'EPI Obra Segura', 'Peças Betoneira', 'Motores Industrial', 'Hidráulica Obra',
        ];
        $name = $names[$index % count($names)].' '.($index % 5 + 1);

        return [
            'type' => PartnerType::Pj,
            'name' => $name,
            'legal_name' => $name,
            'document' => $this->demoCnpj(500 + $index),
            'email' => 'fornecedor'.$index.'@demo.obrafacil.test',
            'phone' => '114'.str_pad((string) (4000000 + $index), 7, '0', STR_PAD_LEFT),
            'status' => 'active',
            'is_supplier' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function carrierRecord(int $index): array
    {
        $name = 'Transportes Obra '.($index);

        return [
            'type' => PartnerType::Pj,
            'name' => $name,
            'legal_name' => $name,
            'document' => $this->demoCnpj(700 + $index),
            'email' => 'transporte'.$index.'@demo.obrafacil.test',
            'phone' => '115'.str_pad((string) (5000000 + $index), 7, '0', STR_PAD_LEFT),
            'status' => 'active',
            'is_carrier' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function employeeRecord(int $index): array
    {
        $name = $this->personFirstNames[$index % count($this->personFirstNames)]
            .' '.$this->personLastNames[($index + 5) % count($this->personLastNames)];

        return [
            'type' => PartnerType::Pf,
            'name' => $name,
            'legal_name' => $name,
            'document' => $this->demoCpf(3000 + $index),
            'email' => 'funcionario'.$index.'@obrafacil.com.br',
            'phone' => '116'.str_pad((string) (6000000 + $index), 7, '0', STR_PAD_LEFT),
            'status' => 'active',
            'is_employee' => true,
        ];
    }

    /** @return array<string, mixed> */
    private function representativeRecord(int $index): array
    {
        $name = 'Rep. '.$this->personFirstNames[$index % count($this->personFirstNames)]
            .' '.$this->personLastNames[$index % count($this->personLastNames)];

        return [
            'type' => PartnerType::Pf,
            'name' => $name,
            'legal_name' => $name,
            'document' => $this->demoCpf(4000 + $index),
            'email' => 'rep'.$index.'@demo.obrafacil.test',
            'phone' => '117'.str_pad((string) (7000000 + $index), 7, '0', STR_PAD_LEFT),
            'status' => 'active',
            'is_representative' => true,
        ];
    }

    private function ensurePartnerDetails(Partner $partner): void
    {
        if ($partner->contacts()->exists()) {
            return;
        }

        $partner->contacts()->create([
            'name' => $partner->name,
            'role' => 'Principal',
            'email' => $partner->email,
            'phone' => $partner->phone,
            'is_primary' => true,
        ]);

        if ($partner->addresses()->exists()) {
            return;
        }

        $city = $this->cities[crc32($partner->id) % count($this->cities)];

        $partner->addresses()->create([
            'type' => $partner->is_client ? 'Obra' : 'Comercial',
            'street' => 'Rua das Obras',
            'number' => (string) ((crc32($partner->id) % 900) + 100),
            'neighborhood' => 'Centro',
            'city' => $city,
            'state' => 'SP',
            'zip_code' => '01310100',
            'ibge_code' => '3550308',
            'country' => 'BR',
            'is_primary' => true,
        ]);
    }
}
