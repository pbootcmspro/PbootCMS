<?php

declare(strict_types=1);

/**
 * @suite contract
 * @covers Comment/Message/Form 用户内容禁止二次模板解析
 *
 * CVE-PBOOTCMS-F21：评论等用户字段写入页面后不得再进入 parserAfter 可执行标签
 */

if (!defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

return TestAssert::runSuite(function () {
    echo "=== filter/decode keep narrow rules; neutralize is explicit ===\n";
    $helper = file_get_contents(CORE_PATH . '/function/helper.php');
    TestAssert::false($helper === false, 'helper.php readable');
    TestAssert::contains($helper, "preg_replace_r('/pboot:if/i', 'pboot@if', \$data)", 'filter: pboot:if');
    TestAssert::contains($helper, "preg_replace_r('/pboot:sql/i', 'pboot@sql', \$data)", 'filter: pboot:sql');
    TestAssert::notContains($helper, 'neutralize_cms_tags($data)', 'filter does not globally neutralize');

    $handle = file_get_contents(CORE_PATH . '/function/handle.php');
    TestAssert::false($handle === false, 'handle.php readable');
    TestAssert::contains($handle, 'function neutralize_cms_tags(', 'neutralize_cms_tags defined');
    TestAssert::contains($handle, "preg_match('/pboot:(\\w+)/i'", 'neutralize matches word tags incl. 2if');
    TestAssert::contains($handle, "preg_replace_r('/pboot:if/i', 'pboot@if', \$string)", 'decode_string only neutralizes if');
    TestAssert::false((bool) preg_match('/decode_string[\s\S]*?neutralize_cms_tags\(/', $handle), 'decode_string not full neutralize');

    echo "=== comment/message/form/member output uses savelabel ===\n";
    $parser = file_get_contents(APP_PATH . '/home/controller/ParserController.php');
    TestAssert::false($parser === false, 'ParserController readable');
    TestAssert::true(
        (bool) preg_match('/\$data->\{\$label\},\s*\$label,\s*true\)/', $parser),
        'comment default adjustLabelData(..., true)'
    );
    TestAssert::true(
        (bool) preg_match('/\$value->\{\$matches2\[1\]\[\$j\]\},\s*\$matches2\[1\]\[\$j\],\s*true\)/', $parser),
        'message/form default adjustLabelData(..., true)'
    );
    TestAssert::true(
        (bool) preg_match('/\$data->\{\$matches\[1\]\[\$i\]\},\s*\$matches\[1\]\[\$i\],\s*true\)/', $parser),
        'member default adjustLabelData(..., true)'
    );
    TestAssert::contains($parser, 'function getMemberUser(', 'member user hook for tests');
    TestAssert::contains($parser, '$maxLoop = 10000', 'loop max iterations present');
    TestAssert::contains($parser, 'getForm($table, (int) $num, $page, $start)', 'form num cast at call site');
    TestAssert::notContains($parser, 'if ($num > 100)', 'formlist num not hard-capped at 100');

    echo "=== comment page still runs parserAfter after inserting comments ===\n";
    $comment = file_get_contents(APP_PATH . '/home/controller/CommentController.php');
    TestAssert::false($comment === false, 'CommentController readable');
    TestAssert::contains($comment, 'neutralize_cms_tags(post(\'comment\'))', 'comment ingest neutralized');
    TestAssert::contains($comment, 'parserMyCommentLabel($content)', 'my() inserts comments');
    TestAssert::contains($comment, 'parserAfter($content)', 'my() still calls parserAfter');

    $index = file_get_contents(APP_PATH . '/home/controller/IndexController.php');
    TestAssert::false($index === false, 'IndexController readable');
    TestAssert::contains($index, 'parserCommentLabel($content)', 'content page inserts comments');
    TestAssert::contains($index, 'parserAfter($content)', 'content page still calls parserAfter');

    echo "=== message/form/member/api ingest paths neutralize tags ===\n";
    $message = file_get_contents(APP_PATH . '/home/controller/MessageController.php');
    $form = file_get_contents(APP_PATH . '/home/controller/FormController.php');
    $member = file_get_contents(APP_PATH . '/home/controller/MemberController.php');
    $api = file_get_contents(APP_PATH . '/api/controller/CmsController.php');
    TestAssert::contains($message, 'neutralize_cms_tags($field_data)', 'message ingest neutralized');
    TestAssert::contains($form, 'neutralize_cms_tags($field_data)', 'form ingest neutralized');
    TestAssert::contains($member, 'neutralize_cms_tags($field_data)', 'member field ingest neutralized');
    TestAssert::contains($member, 'neutralize_cms_tags(post(\'nickname\'))', 'member nickname ingest neutralized');
    TestAssert::contains($member, 'neutralize_cms_tags(str_replace(SITE_DIR, \'\', post(\'headpic\')))', 'member headpic ingest neutralized');
    TestAssert::contains($api, 'neutralize_cms_tags($field_data)', 'api ingest neutralized');

    echo "=== user headpic/pheadpic output uses savelabel via parserAssetUrl ===\n";
    TestAssert::contains($parser, 'parserAssetUrl($data->headpic, $params, true)', 'member headpic savelabel');
    TestAssert::contains($parser, 'parserAssetUrl($value->headpic, $params, true)', 'message headpic savelabel');
    TestAssert::contains($parser, 'parserAssetUrl($data->pheadpic, $params, true)', 'comment pheadpic savelabel');
    TestAssert::contains($parser, 'function parserAssetUrl($path, $params = array(), $savelabel = false)', 'parserAssetUrl accepts savelabel');
});
