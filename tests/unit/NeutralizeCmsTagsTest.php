<?php

declare(strict_types=1);

/**
 * @suite unit
 * @covers core/function/handle.php neutralize_cms_tags()
 */

if (!defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

return TestAssert::runSuite(function () {
    echo "=== neutralize_cms_tags() covers generic pboot tags ===\n";

    $formlist = neutralize_cms_tags('{pboot:formlist fcode=2}[form:tel]{/pboot:formlist}');
    TestAssert::contains($formlist, 'pboot@formlist', 'formlist: tag neutralized');
    TestAssert::false((bool) preg_match('/pboot:formlist/i', $formlist), 'formlist: no active tag');

    $loop = neutralize_cms_tags('{pboot:loop start=1 end=10}X{/pboot:loop}');
    TestAssert::contains($loop, 'pboot@loop', 'loop: tag neutralized');
    TestAssert::false((bool) preg_match('/pboot:loop/i', $loop), 'loop: no active tag');

    $message = neutralize_cms_tags('{pboot:message num=10}[message:content]{/pboot:message}');
    TestAssert::contains($message, 'pboot@message', 'message: tag neutralized');

    $nested = neutralize_cms_tags('{pboot:2if(1==1)}Y{/pboot:2if}');
    TestAssert::contains($nested, 'pboot@2if', 'nested numeric if neutralized');
    TestAssert::false((bool) preg_match('/pboot:2if/i', $nested), 'nested numeric if inactive');

    $php = neutralize_cms_tags('{php}echo 1;{/php}');
    TestAssert::contains($php, '{@php}', 'php open neutralized');
    TestAssert::contains($php, '{/@php}', 'php close neutralized');

    $fun = neutralize_cms_tags('[fun=phpinfo()]{fun=md5(1)}');
    TestAssert::contains($fun, '[fun@=', 'bracket fun neutralized');
    TestAssert::contains($fun, '{fun@=', 'brace fun neutralized');

    echo "=== filter()/decode_string() keep admin-safe narrow rules ===\n";

    $adminTag = '{pboot:sitetel}{pboot:formlist fcode=1}X{/pboot:formlist}';
    $filtered = filter($adminTag, array());
    TestAssert::contains($filtered, '{pboot:sitetel}', 'filter: trusted site tag preserved');
    TestAssert::contains($filtered, '{pboot:formlist', 'filter: formlist not globally rewritten');
    TestAssert::contains(filter('{pboot:if(1==1)}T{/pboot:if}', array()), 'pboot@if', 'filter: still neutralizes if');

    $decoded = decode_string(escape_string('{pboot:sitetel}'));
    TestAssert::same('{pboot:sitetel}', $decoded, 'decode: trusted tag round-trip unchanged');
    TestAssert::contains(decode_string(escape_string('{pboot:if(1==1)}T{/pboot:if}')), 'pboot@if', 'decode: still neutralizes if');
});
