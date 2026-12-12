<?php

use App\Construtor\Api\ApiContextBuilder;
use App\Construtor\Api\ApiDomainGuide;

it('domain guide documents partner paths and commercial types', function () {
    $guide = ApiDomainGuide::toPrompt();

    expect($guide)
        ->toContain('/api/v1/partners/leads')
        ->toContain('/api/v1/partners/carriers')
        ->toContain('/api/v1/partners/representatives')
        ->toContain('/api/v1/services')
        ->toContain('/api/v1/stock-balances')
        ->toContain('/api/v1/commercial-documents')
        ->toContain('| ticket |')
        ->toContain('sale_price')
        ->toContain('status_label')
        ->not->toContain('/api/v1/partners/guarantors')
        ->toContain('impossible=true')
        ->toContain("type: 'payable'")
        ->toContain('due_date_from')
        ->toContain('partner_name')
        ->toContain('product_name')
        ->toContain('type_label')
        ->toContain('construtor/connections');
});

it('api context builder includes domain guide and component catalog for the agent', function () {
    $context = app(ApiContextBuilder::class)->build();

    expect($context['context'])
        ->toHaveKey('domainGuide')
        ->toHaveKey('componentCatalog')
        ->and($context['context']['domainGuide'])
        ->toContain('/api/v1/partners/clients')
        ->and($context['context']['componentCatalog'])
        ->toContain('DataTable')
        ->toContain('AppTopBar');
});
