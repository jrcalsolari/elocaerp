<?php

use App\Support\Activation\ActivationPublicError;
use Illuminate\Database\QueryException;

test('mensagem pública da importação omite o SQL e o XML', function () {
    $xml = str_repeat('<det nItem="1"><xProd>CIMENTO</xProd></det>', 40);
    $exception = new QueryException(
        'tenant',
        'insert into `fiscal_documents` (`xml_content`) values (?)',
        [$xml],
        new PDOException('SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column \'xml_content\' at row 1'),
    );

    $message = ActivationPublicError::message($exception);

    expect($message)
        ->toContain('Data too long for column')
        ->not->toContain('insert into')
        ->not->toContain('<det')
        ->and(strlen($message))->toBeLessThan(500);
});
