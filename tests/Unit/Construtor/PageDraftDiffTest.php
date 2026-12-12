<?php

use App\Construtor\Runtime\PageDraft;

test('diff conta linhas repetidas adicionadas e removidas', function () {
    expect(PageDraft::lineDelta(['<div>', '</div>'], ['<div>', '</div>', '<div>', '</div>']))->toBe([2, 0])
        ->and(PageDraft::lineDelta(['a', 'b', 'c'], ['a', 'x', 'c']))->toBe([1, 1])
        ->and(PageDraft::lineDelta([], ['a']))->toBe([1, 0]);
});
