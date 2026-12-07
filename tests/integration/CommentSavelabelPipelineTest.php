<?php

declare(strict_types=1);

/**
 * @suite integration
 * @covers 评论/留言/表单 savelabel + parserAfter 尾部管线
 *
 * 断言：库内历史载荷中的 {pboot:formlist}/{pboot:loop} 经真实解析函数后不得被执行
 */

if (!defined('TEST_ROOT')) {
    require dirname(__DIR__) . '/bootstrap.php';
}

/**
 * ParserModel 桩：评论、留言、表单读取
 */
final class SavelabelParserModelStub
{
    /** @var object[] */
    public $comments = array();

    /** @var object[] */
    public $messages = array();

    /** @var object[] */
    public $forms = array();

    public $formTable = 'ay_form_data';

    /** @var int getForm 调用次数 */
    public $formCalls = 0;

    public function getComment($contentid, $pid, $num, $order, $page = false, $start = 1)
    {
        return $this->comments;
    }

    public function getMessage($num, $page = true, $start = 1, $lg = null)
    {
        return $this->messages;
    }

    public function getFormTable($fcode)
    {
        return $this->formTable;
    }

    public function getForm($table, $num, $page = true, $start = 1)
    {
        $this->formCalls++;
        return $this->forms;
    }
}

/**
 * 可注入会员资料的 Parser 测试双
 */
final class MemberSavelabelParserDouble extends \app\home\controller\ParserController
{
    /** @var object|null */
    public $memberUser = null;

    protected function getMemberUser()
    {
        return $this->memberUser;
    }
}

/**
 * @param object|null $parserClass
 * @return array{0:\app\home\controller\ParserController,1:ReflectionClass}
 */
function savelabel_parser_harness(SavelabelParserModelStub $model, $parserClass = null)
{
    if ($parserClass === null) {
        $parserClass = \app\home\controller\ParserController::class;
    }
    $ref = new ReflectionClass($parserClass);
    $parser = $ref->newInstanceWithoutConstructor();

    $modelProp = $ref->getProperty('model');
    $preProp = $ref->getProperty('pre');
    if (PHP_VERSION_ID < 80100) {
        $modelProp->setAccessible(true);
        $preProp->setAccessible(true);
    }
    $modelProp->setValue($parser, $model);
    $preProp->setValue($parser, array());

    return array($parser, $ref);
}

/**
 * @param \app\home\controller\ParserController $parser
 */
function savelabel_after_tail($parser, $content)
{
    $content = $parser->parserFormLabel($content);
    $content = $parser->parserIfLabel($content);
    $content = $parser->parserLoopLabel($content);
    $content = $parser->restorePreLabel($content);
    return $content;
}

return TestAssert::runSuite(function () {
    ConfigStub::reset();
    ConfigStub::set(array('pagesize' => 10));

    $payload = '{pboot:formlist fcode=2 num=100}[form:tel]{/pboot:formlist}';
    $loopPayload = '{pboot:loop start=1 end=50}YYYYYYYYYY{/pboot:loop}';

    echo "=== parserCommentLabel history payload stays literal ===\n";

    $model = new SavelabelParserModelStub();
    $model->comments = array((object) array(
        'id' => 1,
        'contentid' => 9,
        'pid' => 0,
        'uid' => 0,
        'puid' => 0,
        'comment' => $payload,
        'status' => 1,
        'user_ip' => 0,
        'user_os' => '',
        'user_bs' => '',
        'create_time' => '2026-01-01 00:00:00',
        'nickname' => '',
        'username' => '',
        'headpic' => '',
        'pnickname' => '',
        'pusername' => '',
        'pheadpic' => ''
    ));
    list($parser, $ref) = savelabel_parser_harness($model);
    $page = '{pboot:comment contentid=9 num=10 page=0}[comment:comment]{/pboot:comment}';
    $page .= '{pboot:loop start=1 end=3}Z{/pboot:loop}';
    $page = $parser->parserCommentLabel($page);
    $page = savelabel_after_tail($parser, $page);
    TestAssert::contains($page, $payload, 'comment: original payload restored');
    TestAssert::contains($page, '{pboot:formlist', 'comment: formlist remains literal');
    TestAssert::same(3, substr_count($page, 'Z'), 'comment: trusted template loop still works');
    TestAssert::notContains($page, '#pre:', 'comment: placeholders restored');

    echo "=== [comment:status] still works inside if ===\n";

    $model2 = new SavelabelParserModelStub();
    $model2->comments = array((object) array(
        'id' => 2,
        'contentid' => 9,
        'pid' => 0,
        'uid' => 0,
        'puid' => 0,
        'comment' => 'hello',
        'status' => 1,
        'user_ip' => 0,
        'user_os' => '',
        'user_bs' => '',
        'create_time' => '2026-01-01 00:00:00',
        'nickname' => '',
        'username' => '',
        'headpic' => '',
        'pnickname' => '',
        'pusername' => '',
        'pheadpic' => ''
    ));
    list($parser2) = savelabel_parser_harness($model2);
    $ifPage = '{pboot:comment contentid=9 num=10 page=0}{pboot:if([comment:status]==1)}VISIBLE{else}HIDDEN{/pboot:if}{/pboot:comment}';
    $ifPage = $parser2->parserCommentLabel($ifPage);
    $ifPage = savelabel_after_tail($parser2, $ifPage);
    TestAssert::contains($ifPage, 'VISIBLE', 'status=1 if branch taken');
    TestAssert::notContains($ifPage, 'HIDDEN', 'status=1 else not shown');

    echo "=== parserMessageLabel history payload stays literal ===\n";

    $model3 = new SavelabelParserModelStub();
    $model3->messages = array((object) array(
        'id' => 1,
        'content' => $loopPayload,
        'create_time' => '2026-01-01 00:00:00',
        'update_time' => '2026-01-01 00:00:00',
        'user_ip' => 0,
        'user_os' => '',
        'user_bs' => '',
        'nickname' => '',
        'username' => 'u1',
        'headpic' => ''
    ));
    list($parser3) = savelabel_parser_harness($model3);
    $msgPage = '{pboot:message num=10 page=0}[message:content]{/pboot:message}';
    $msgPage = $parser3->parserMessageLabel($msgPage);
    $msgPage = savelabel_after_tail($parser3, $msgPage);
    TestAssert::same($loopPayload, trim($msgPage), 'message: loop payload stays single literal copy');
    TestAssert::same(1, substr_count($msgPage, 'YYYYYYYYYY'), 'message: loop body not multiplied');

    echo "=== parserFormLabel history payload stays literal ===\n";

    $model4 = new SavelabelParserModelStub();
    $model4->forms = array((object) array(
        'id' => 1,
        'tel' => $payload,
        'create_time' => '2026-01-01 00:00:00'
    ));
    list($parser4) = savelabel_parser_harness($model4);
    $formPage = '{pboot:formlist fcode=1 num=10 page=0}[form:tel]{/pboot:formlist}';
    $formPage = $parser4->parserFormLabel($formPage);
    $formPage = savelabel_after_tail($parser4, $formPage);
    TestAssert::contains($formPage, $payload, 'form: nested formlist stays literal');
    TestAssert::same(1, substr_count($formPage, '{pboot:formlist'), 'form: inner tag not executed as outer');
    TestAssert::same(1, $model4->formCalls, 'form: stored payload did not query forms again');

    echo "=== parserMemberLabel + parserAfter tail keeps nickname payload literal ===\n";

    if (!defined('SITE_DIR')) {
        define('SITE_DIR', '');
    }
    list($parser5, $ref5) = savelabel_parser_harness(new SavelabelParserModelStub(), MemberSavelabelParserDouble::class);
    $parser5->memberUser = (object) array(
        'nickname' => $payload,
        'password' => 'secret',
        'headpic' => '',
        'register_time' => '2026-01-01 00:00:00',
        'login_count' => 1,
        'last_login_ip' => 0,
        'last_login_time' => '2026-01-01 00:00:00',
        'ext_demo' => $loopPayload
    );
    $memberLabel = (new ReflectionClass(\app\home\controller\ParserController::class))->getMethod('parserMemberLabel');
    if (PHP_VERSION_ID < 80100) {
        $memberLabel->setAccessible(true);
    }
    $memberPage = $memberLabel->invoke(
        $parser5,
        'N:{user:nickname} P:{user:password} E:{user:ext_demo}{pboot:loop start=1 end=2}M{/pboot:loop}'
    );
    $memberPage = savelabel_after_tail($parser5, $memberPage);
    TestAssert::contains($memberPage, $payload, 'member nickname: formlist stays literal');
    TestAssert::contains($memberPage, $loopPayload, 'member ext field: loop stays literal');
    TestAssert::notContains($memberPage, 'secret', 'member password never printed');
    TestAssert::same(2, substr_count($memberPage, 'M'), 'member: trusted template loop still works');
    TestAssert::same(1, substr_count($memberPage, 'YYYYYYYYYY'), 'member: stored loop body not multiplied');

    echo "=== member/comment headpic history payload stays literal ===\n";

    require_once CORE_PATH . '/function/file.php';

    list($parser6) = savelabel_parser_harness(new SavelabelParserModelStub(), MemberSavelabelParserDouble::class);
    $parser6->memberUser = (object) array(
        'nickname' => 'n',
        'password' => 'secret',
        'headpic' => $payload,
        'register_time' => '2026-01-01 00:00:00',
        'login_count' => 1,
        'last_login_ip' => 0,
        'last_login_time' => '2026-01-01 00:00:00'
    );
    $headPage = $memberLabel->invoke($parser6, 'H:{user:headpic}');
    $headPage = savelabel_after_tail($parser6, $headPage);
    TestAssert::contains($headPage, '{pboot:formlist', 'member headpic: formlist stays literal');
    TestAssert::notContains($headPage, '#pre:', 'member headpic: placeholders restored');

    $model7 = new SavelabelParserModelStub();
    $model7->comments = array((object) array(
        'id' => 3,
        'contentid' => 9,
        'pid' => 0,
        'uid' => 0,
        'puid' => 0,
        'comment' => 'c',
        'status' => 1,
        'user_ip' => 0,
        'user_os' => '',
        'user_bs' => '',
        'create_time' => '2026-01-01 00:00:00',
        'nickname' => '',
        'username' => '',
        'headpic' => $loopPayload,
        'pnickname' => '',
        'pusername' => '',
        'pheadpic' => $payload
    ));
    list($parser7) = savelabel_parser_harness($model7);
    $cHead = '{pboot:comment contentid=9 num=10 page=0}[comment:headpic]|[comment:pheadpic]{/pboot:comment}';
    $cHead = $parser7->parserCommentLabel($cHead);
    $cHead = savelabel_after_tail($parser7, $cHead);
    TestAssert::contains($cHead, '{pboot:loop', 'comment headpic: loop stays literal');
    TestAssert::contains($cHead, '{pboot:formlist', 'comment pheadpic: formlist stays literal');
    TestAssert::same(1, substr_count($cHead, 'YYYYYYYYYY'), 'comment headpic: loop body not multiplied');

    echo "=== admin trusted content not rewritten by filter/decode ===\n";

    $trusted = '{pboot:sitetel} and {label:phone}';
    TestAssert::contains(filter($trusted, array()), '{pboot:sitetel}', 'admin filter keeps pboot:sitetel');
    TestAssert::same('{pboot:sitetel}', decode_string(escape_string('{pboot:sitetel}')), 'admin decode keeps pboot:sitetel');

    ConfigStub::reset();
});
