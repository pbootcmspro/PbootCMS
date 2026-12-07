<?php

declare(strict_types=1);

/**
 * @suite unit
 * @covers apps/home/controller/ParserController.php parserLoopLabel()
 */

if (!defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

return TestAssert::runSuite(function () {
    echo "=== parserLoopLabel enforces max iterations ===\n";

    ConfigStub::reset();
    ConfigStub::set(array('pagesize' => 10));

    $h = ParserControllerHarness::create();
    $out = $h->parser->parserLoopLabel('{pboot:loop start=1 end=20000}Y{/pboot:loop}');
    TestAssert::same(10000, substr_count($out, 'Y'), 'loop: capped at 10000');
    TestAssert::notContains($out, '{pboot:loop', 'loop: tag consumed');

    $normal = $h->parser->parserLoopLabel('{pboot:loop start=1 end=3}A{/pboot:loop}');
    TestAssert::same(3, substr_count($normal, 'A'), 'loop: normal range preserved');

    echo "=== parserLoopLabel keeps base boundary semantics ===\n";

    $emptyEnd = $h->parser->parserLoopLabel('{pboot:loop start=1 end=0}B{/pboot:loop}');
    TestAssert::same(0, substr_count($emptyEnd, 'B'), 'loop: end below start outputs nothing');

    $fromZero = $h->parser->parserLoopLabel('{pboot:loop start=0 end=4}[loop:index],{/pboot:loop}');
    TestAssert::same('0,1,2,3,4,', $fromZero, 'loop: start=0 keeps zero-based index');

    $inverted = $h->parser->parserLoopLabel('{pboot:loop start=5 end=3}C{/pboot:loop}');
    TestAssert::same(0, substr_count($inverted, 'C'), 'loop: inverted range outputs nothing');

    $years = $h->parser->parserLoopLabel('{pboot:loop start=1900 end=2026}Y{/pboot:loop}');
    TestAssert::same(127, substr_count($years, 'Y'), 'loop: year dropdown range intact');

    ConfigStub::reset();
});
