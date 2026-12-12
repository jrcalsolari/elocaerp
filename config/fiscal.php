<?php

return [
    'use_sefaz_adapter' => env('FISCAL_USE_SEFAZ_ADAPTER', false),

    'sync_transmission' => env('FISCAL_SYNC_TRANSMISSION', true),

    'schemes' => env('FISCAL_SCHEMES', 'PL_010_V1'),

    'versao' => env('FISCAL_VERSAO', '4.00'),

    'ver_aplic' => env('FISCAL_VER_APLIC', 'GestaoHub/1.0'),

    'soap_timeout' => (int) env('FISCAL_SOAP_TIMEOUT', 30),

    /*
    | Limite local antes de chamar a SEFAZ. A primeira nota de cada CNPJ sai
    | na hora. O teto por minuto evita rajada no IP compartilhado; a janela
    | da mesma nota impede o reenvio que gera cStat 656. Depois do 656 o
    | CNPJ fica em cooldown e só há um reenvio automático no fim dele.
    | Os contadores ficam no cache global, comum a todas as empresas.
    */
    'consumption' => [
        'per_cnpj_per_minute' => (int) env('FISCAL_SEFAZ_PER_CNPJ_PER_MINUTE', 20),
        'global_per_minute' => (int) env('FISCAL_SEFAZ_GLOBAL_PER_MINUTE', 60),
        'same_payload_seconds' => (int) env('FISCAL_SEFAZ_SAME_PAYLOAD_SECONDS', 180),
        'double_click_seconds' => (int) env('FISCAL_SEFAZ_DOUBLE_CLICK_SECONDS', 15),
        'cooldown_minutes' => (int) env('FISCAL_SEFAZ_COOLDOWN_MINUTES', 60),
    ],

    'sefaz' => [
        'fake' => filter_var(env('FISCAL_SEFAZ_FAKE', true), FILTER_VALIDATE_BOOLEAN),
        'endpoint' => env('FISCAL_SEFAZ_ENDPOINT', 'https://homologacao.sefaz.example.gov.br'),
        'environment' => env('FISCAL_ENVIRONMENT', 'homologation'),
    ],

    /*
    | Complemento ao xMotivo oficial — cStat frequentes no Gestão Hub (assistente IA).
    */
    'sefaz_status_hints' => [
        '573' => [
            'title' => 'Duplicidade de NF-e',
            'summary' => 'A SEFAZ já registrou uma NF-e com a mesma chave ou numeração/conteúdo considerado duplicado.',
            'erp_actions' => [
                'Não reenvie a mesma numeração em rajada; aguarde ou consulte o monitor fiscal.',
                'Se a nota anterior foi autorizada, cancele ou inutilize antes de emitir outra com o mesmo fato.',
                'Revise sequência de numeração da filial e se há documento pendente/rejeitado ocupando o número.',
            ],
            'specialist_agents' => ['fiscal-nfe-rejection'],
        ],
        '656' => [
            'title' => 'Consumo indevido (656)',
            'summary' => 'Reenvio da mesma NF-e em intervalo menor que o permitido pela SEFAZ.',
            'erp_actions' => [
                'Aguarde o cooldown configurado antes de transmitir novamente.',
                'Evite cliques duplos em Faturar/Reenviar NF-e.',
            ],
            'specialist_agents' => ['fiscal-nfe-rejection'],
        ],
        '1037' => [
            'title' => 'Alíquota CBS inválida',
            'summary' => 'A SEFAZ rejeitou o percentual ou a combinação CBS/IBS do item (layout NF-e IBS/CBS).',
            'erp_actions' => [
                'Abra Fiscal → Grupos tributários → grupo do produto → regras IBS/CBS.',
                'Confira CST + cClassTrib (RN-FAT-15) e alíquotas CBS/IBS coerentes com o ano (2026: CBS 0,9% + IBS UF 0,1% — RN-FAT-11).',
                'Verifique se a base IBS/CBS no XML respeita exclusões de ICMS/PIS/COFINS (RN-FAT-10).',
                'Reenvie a NF-e após salvar o grupo; CC-e não corrige alíquota do item.',
            ],
            'specialist_agents' => ['fiscal-nfe-rejection'],
        ],
        '1069' => [
            'title' => 'IBS/CBS — classificação tributária',
            'summary' => 'Rejeição relacionada a CST/cClassTrib ou regras IBS/CBS na NF-e.',
            'erp_actions' => [
                'Revise o grupo tributário dos itens (CST + cClassTrib para ano ≥ 2026).',
                'Confira parametrização RN-FAT-04 no faturamento.',
            ],
            'specialist_agents' => ['tax-groups', 'fiscal-nfe-rejection'],
        ],
        '206' => [
            'title' => 'NF-e já autorizada',
            'summary' => 'Tentativa de autorizar documento que a SEFAZ considera já existente/autorizado.',
            'erp_actions' => [
                'Consulte o status no monitor fiscal antes de retransmitir.',
                'Alinhe o status do documento no ERP com a consulta SEFAZ.',
            ],
            'specialist_agents' => ['fiscal-nfe-rejection'],
        ],
    ],
];
