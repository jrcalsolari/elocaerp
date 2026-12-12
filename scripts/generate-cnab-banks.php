<?php

$libBanks = [
    ['Bb', '001', 'Banco do Brasil', 'Eduardokum\\LaravelBoleto\\Boleto\\Banco\\Bb', 'Eduardokum\\LaravelBoleto\\Cnab\\Remessa\\Banco\\Bb', ['convenio', 'wallet', 'wallet_variation']],
    ['Bradesco', '237', 'Bradesco', 'Eduardokum\\LaravelBoleto\\Boleto\\Banco\\Bradesco', 'Eduardokum\\LaravelBoleto\\Cnab\\Remessa\\Banco\\Bradesco', ['wallet']],
    ['Itau', '341', 'Itaú', 'Eduardokum\\LaravelBoleto\\Boleto\\Banco\\Itau', 'Eduardokum\\LaravelBoleto\\Cnab\\Remessa\\Banco\\Itau', ['wallet']],
    ['Santander', '033', 'Santander', 'Eduardokum\\LaravelBoleto\\Boleto\\Banco\\Santander', 'Eduardokum\\LaravelBoleto\\Cnab\\Remessa\\Banco\\Santander', ['beneficiary_code', 'wallet', 'ios']],
    ['Caixa', '104', 'Caixa Econômica', 'Eduardokum\\LaravelBoleto\\Boleto\\Banco\\Caixa', 'Eduardokum\\LaravelBoleto\\Cnab\\Remessa\\Banco\\Caixa', ['beneficiary_code', 'wallet']],
    ['Hsbc', '399', 'HSBC', 'Eduardokum\\LaravelBoleto\\Boleto\\Banco\\Hsbc', 'Eduardokum\\LaravelBoleto\\Cnab\\Remessa\\Banco\\Hsbc', ['wallet']],
];

$pendingBanks = [
    ['Sicoob', '756', 'Sicoob/Bancoob'],
    ['Sicredi', '748', 'Sicredi'],
    ['Banrisul', '041', 'Banrisul'],
    ['Bnb', '004', 'Banco do Nordeste'],
    ['Ailos', '085', 'Ailos'],
    ['Btg', '208', 'BTG Pactual'],
    ['Bv', '655', 'BV'],
    ['C6', '336', 'C6 Bank'],
    ['Cresol', '133', 'Cresol'],
    ['Daycoval', '707', 'Daycoval'],
    ['Delbank', '435', 'Delbank'],
    ['Fibra', '224', 'Fibra'],
    ['Grafeno', '274', 'Grafeno'],
    ['Inter', '077', 'Banco Inter'],
    ['Ourinvest', '712', 'Ourinvest'],
    ['Pine', '643', 'Pine'],
    ['Rendimento', '633', 'Rendimento'],
    ['Sisprime', '084', 'Sisprime'],
    ['Unicred', '136', 'Unicred'],
    ['Vortx', '310', 'Vortx'],
    ['Abc', '246', 'ABC Brasil'],
    ['Safra', '422', 'Safra'],
    ['Banestes', '021', 'Banestes'],
    ['Banese', '047', 'Banese'],
    ['Brb', '070', 'BRB'],
    ['Bmg', '318', 'BMG'],
    ['Mercantil', '389', 'Mercantil do Brasil'],
];

$base = dirname(__DIR__).'/app/Cnab/Banks';

foreach ($libBanks as [$slug, $code, $name, $boleto, $remessa, $fields]) {
    $dir = "$base/$slug";
    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $fieldsExport = var_export($fields, true);
    $content = <<<PHP
<?php

namespace App\\Cnab\\Banks\\{$slug};

use App\\Cnab\\BankCapability;
use App\\Cnab\\Banks\\AbstractBankAdapter;
use App\\Cnab\\Banks\\Concerns\\LaravelBoleto400Adapter;
use App\\Cnab\\Banks\\Concerns\\UsesLaravelBoleto;
use App\\Cnab\\Banks\\OccurrenceMap;

class Adapter extends AbstractBankAdapter
{
    use LaravelBoleto400Adapter;
    use UsesLaravelBoleto;

    public static function bankCode(): string
    {
        return '{$code}';
    }

    public static function slug(): string
    {
        return '{$slug}';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: '{$name}',
            layouts: ['cnab400'],
            features: ['boleto', 'remessa', 'retorno'],
            remittance: true,
            return: true,
            boleto: true,
            requiredAccountFields: {$fieldsExport},
        );
    }

    protected function boletoClass(): string
    {
        return {$boleto}::class;
    }

    protected function remessaClass(): string
    {
        return {$remessa}::class;
    }

    protected function occurrenceMap(): OccurrenceMap
    {
        return OccurrenceMap::febraban400();
    }
}

PHP;
    file_put_contents("$dir/Adapter.php", $content);
}

foreach ($pendingBanks as [$slug, $code, $name]) {
    $dir = "$base/$slug";
    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $content = <<<PHP
<?php

namespace App\\Cnab\\Banks\\{$slug};

use App\\Cnab\\BankCapability;
use App\\Cnab\\Banks\\AbstractBankAdapter;

class Adapter extends AbstractBankAdapter
{
    public static function bankCode(): string
    {
        return '{$code}';
    }

    public static function slug(): string
    {
        return '{$slug}';
    }

    public function capability(): BankCapability
    {
        return new BankCapability(
            bankCode: self::bankCode(),
            slug: self::slug(),
            name: '{$name}',
            layouts: [],
            features: [],
            remittance: false,
            return: false,
            boleto: false,
            pendingLayout: true,
            requiredAccountFields: ['wallet'],
        );
    }
}

PHP;
    file_put_contents("$dir/Adapter.php", $content);
}

echo 'Generated '.(count($libBanks) + count($pendingBanks))." bank adapters\n";
