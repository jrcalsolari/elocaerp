<?php

declare(strict_types=1);

const ACTIVATION_GEDORE_ACCESS_KEY = '43250396736350001242550000001734511486716475';

function activationNfeXmlBranchAsIssuer(string $purchaseXml): string
{
    if (! preg_match('/<emit>\s*<CNPJ>(\d+)<\/CNPJ>/s', $purchaseXml, $emit)
        || ! preg_match('/<dest>\s*<CNPJ>(\d+)<\/CNPJ>/s', $purchaseXml, $dest)) {
        throw new InvalidArgumentException('XML de fixture sem emit/dest CNPJ esperados.');
    }

    $emitDoc = $emit[1];
    $destDoc = $dest[1];
    $xml = $purchaseXml;

    $xml = preg_replace(
        '/(<emit>\s*)<CNPJ>'.preg_quote($emitDoc, '/').'<\/CNPJ>/',
        '$1<CNPJ>'.$destDoc.'</CNPJ>',
        $xml,
        1,
    );

    return preg_replace(
        '/(<dest>\s*)<CNPJ>'.preg_quote($destDoc, '/').'<\/CNPJ>/',
        '$1<CNPJ>'.$emitDoc.'</CNPJ>',
        $xml,
        1,
    );
}

function activationNfeXmlWithAccessKey(string $xml, string $accessKey44): string
{
    if (strlen($accessKey44) !== 44) {
        throw new InvalidArgumentException('Chave de acesso deve ter 44 dígitos.');
    }

    return activationNfeXmlRetargetAccessKey($xml, ACTIVATION_GEDORE_ACCESS_KEY, $accessKey44);
}

function activationNfeXmlRetargetAccessKey(string $xml, string $fromKey, string $toKey): string
{
    if (strlen($fromKey) !== 44 || strlen($toKey) !== 44) {
        throw new InvalidArgumentException('Chaves de acesso devem ter 44 dígitos.');
    }

    $xml = str_replace('NFe'.$fromKey, 'NFe'.$toKey, $xml);
    $xml = str_replace('#NFe'.$fromKey, '#NFe'.$toKey, $xml);
    $xml = str_replace('<chNFe>'.$fromKey.'</chNFe>', '<chNFe>'.$toKey.'</chNFe>', $xml);

    return $xml;
}

function activationNfeXmlAsDevolucao(
    string $issuerXml,
    string $documentAccessKey,
    string $newAccessKey44,
    string $referencedAccessKey44,
): string {
    $xml = str_replace('<finNFe>1</finNFe>', '<finNFe>4</finNFe>', $issuerXml);
    $xml = str_replace(
        '<ide>',
        '<ide><NFref><refNFe>'.$referencedAccessKey44.'</refNFe></NFref>',
        $xml,
    );

    if ($documentAccessKey !== $newAccessKey44) {
        $xml = activationNfeXmlRetargetAccessKey($xml, $documentAccessKey, $newAccessKey44);
    }

    return $xml;
}
