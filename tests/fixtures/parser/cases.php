<?php

/**
 * 模板片段 → Parser::compile 正文（不含尾记）。
 * 追加样本：新键 => array('source' => '...', 'expected' => '...')。
 * 多文件包含用 files、entry、incs（相对 tplPath）、expected。
 * 前台规则用 module => 'home'（默认 admin），并用 config 注入 tpl_html_dir。
 * normalize_newlines：比较前把 CRLF 折成 LF。parNote 的换行写在 Parser.php 多行字符串里，跟随源文件换行。
 */

return array(
    'parOutputUrl' => array(
        'source' => '{url./admin/Index/index}',
        'expected' => '<?php echo \\core\\basic\\Url::get(\'/admin/Index/index\');?>',
    ),
    'parOutputHomeUrl' => array(
        'source' => '{homeurl./home/index/index}',
        'expected' => '<?php echo \\core\\basic\\Url::home(\'/home/index/index\');?>',
    ),
    'parOutputDefine' => array(
        'source' => '{DB_HOST}',
        'expected' => '<?php echo DB_HOST;?>',
    ),
    'parOutputVar' => array(
        'source' => '{$name}',
        'expected' => '<?php echo $this->getVar(\'name\');?>',
    ),
    'parOutputObjVal' => array(
        'source' => '{$user->name}',
        'expected' => '<?php echo @$this->getVar(\'user\')->name;?>',
    ),
    'parOutputConfig' => array(
        'source' => '{$config.public.app}',
        'expected' => '<?php print_r(\\core\\basic\\Config::get(\'public.app\'));?>',
    ),
    // parOutputConfig 跳过含 database 的键之后，parOutputArrVal 仍会把它编成数组读取
    'parOutputConfigDatabase' => array(
        'source' => '{$config.database.host}',
        'expected' => '<?php echo @$this->vars[\'config\'][\'database\'][\'host\'];?>',
    ),
    'parOutputSession' => array(
        'source' => '{$session.user.name}',
        'expected' => '<?php echo session(\'user.name\');?>',
    ),
    'parOutputCookie' => array(
        'source' => '{$cookie.username}',
        'expected' => '<?php echo cookie(\'username\');?>',
    ),
    'parOutputServer' => array(
        'source' => '{$server.PATH_INFO}',
        'expected' => '<?php echo escape_string($_SERVER[\'PATH_INFO\']);?>',
    ),
    'parOutputPost' => array(
        'source' => '{$post.username}',
        'expected' => '<?php echo htmlspecialchars(post(\'username\'), ENT_QUOTES, \'UTF-8\');?>',
    ),
    'parOutputGet' => array(
        'source' => '{$get.username}',
        'expected' => '<?php echo htmlspecialchars(get(\'username\'), ENT_QUOTES, \'UTF-8\');?>',
    ),
    'parOutputArrVal' => array(
        'source' => '{$info.title}',
        'expected' => '<?php echo @$this->vars[\'info\'][\'title\'];?>',
    ),
    'parOutputArrValNested' => array(
        'source' => '{$info.title.sex}',
        'expected' => '<?php echo @$this->vars[\'info\'][\'title\'][\'sex\'];?>',
    ),
    'parOutputFun' => array(
        'source' => '{fun=md5(\'aaa\')}',
        'expected' => '<?php echo md5(\'aaa\');?>',
    ),
    'parIf' => array(
        'source' => '{if($a==1)}yes{else}no{/if}',
        'expected' => '<?php if ($a==1) {?>yes<?php } else { ?>no<?php } ?>',
    ),
    // 后台模板大多在一个文件里写多个或嵌套的 {if}
    'parIfMultiple' => array(
        'source' => '{if($a)}x{/if}-{if($b)}y{/if}',
        'expected' => '<?php if ($a) {?>x<?php } ?>-<?php if ($b) {?>y<?php } ?>',
    ),
    'parIfNested' => array(
        'source' => '{if($a==1)}A{if($b==2)}B{else}C{/if}{/if}',
        'expected' => '<?php if ($a==1) {?>A<?php if ($b==2) {?>B<?php } else { ?>C<?php } ?><?php } ?>',
    ),
    'parIfUnclosed' => array(
        'source' => '{if($a==1)}yes',
        'expected' => '{if($a==1)}yes',
    ),
    'parForeachVar' => array(
        'source' => '{foreach $list(key,value)}[num][key][value]{/foreach}',
        'expected' => '<?php $num = 0;foreach ($this->getVar(\'list\') as $key => $value) { $num++;?><?php echo @(defined(\'PAGE\')?(PAGE-1)*PAGESIZE:0)+$num; ?><?php echo $key; ?><?php echo $value; ?><?php } ?>',
    ),
    'parForeachVarProperty' => array(
        'source' => '{foreach $list(key,value)}[value->title]{/foreach}',
        'expected' => '<?php $num = 0;foreach ($this->getVar(\'list\') as $key => $value) { $num++;?><?php echo $value->title; ?><?php } ?>',
    ),
    'parForeachVarNamedNum' => array(
        'source' => '{foreach $list(key,value,no)}[no]{/foreach}',
        'expected' => '<?php $no = 0;foreach ($this->getVar(\'list\') as $key => $value) { $no++;?><?php echo @(defined(\'PAGE\')?(PAGE-1)*PAGESIZE:0)+$no; ?><?php } ?>',
    ),
    'parForeachValue' => array(
        'source' => '{foreach $row->name(key,value)}[value]{/foreach}',
        'expected' => '<?php $num = 0;foreach ($row->name as $key => $value) { $num++;?><?php echo $value; ?><?php }?>',
    ),
    'parForeachValueProperty' => array(
        'source' => '{foreach $row->name(key,value)}[value->title]{/foreach}',
        'expected' => '<?php $num = 0;foreach ($row->name as $key => $value) { $num++;?><?php echo $value->title; ?><?php }?>',
    ),
    'parForeachObj' => array(
        'source' => '{foreach [$item->rows](key,value)}[value]{/foreach}',
        'expected' => '<?php $num = 0;foreach ($this->getVar(\'item\')->rows as $key => $value) { $num++;?><?php echo $value; ?><?php } ?>',
    ),
    'parForeachObjProperty' => array(
        'source' => '{foreach [$item->rows](key,value)}[value->title]{/foreach}',
        'expected' => '<?php $num = 0;foreach ($this->getVar(\'item\')->rows as $key => $value) { $num++;?><?php echo $value->title; ?><?php } ?>',
    ),
    'parNote' => array(
        'source' => '{#} x{#}',
        'expected' => "<?php\n            /*  x */\n            ?>",
        'normalize_newlines' => true,
    ),
    'parNoteUnmatched' => array(
        'source' => '{#} note {#}',
        'expected' => '{#} note {#}',
    ),
    'parPhp' => array(
        'source' => '{php}echo 1;{/php}',
        'expected' => '<?php  echo 1;?>',
    ),
    'parVar' => array(
        'source' => '[$name]',
        'expected' => '$this->getVar(\'name\')',
    ),
    'parObjVar' => array(
        'source' => '[$user->name]',
        'expected' => '$this->getVar(\'user\')->name',
    ),
    'parConfigVar' => array(
        'source' => '[$config.public.app]',
        'expected' => '\\core\\basic\\Config::get(\'public.app\')',
    ),
    // 第一段 preg_replace 会替换含 database 的键，后面的跳过循环看不到原文
    'parConfigVarDatabase' => array(
        'source' => '[$config.database.host]',
        'expected' => '\\core\\basic\\Config::get(\'database.host\')',
    ),
    'parSession' => array(
        'source' => '[$session.user.name]',
        'expected' => 'session(\'user.name\')',
    ),
    'parCookie' => array(
        'source' => '[$cookie.username]',
        'expected' => 'cookie(\'username\')',
    ),
    'parServer' => array(
        'source' => '[$server.PATH_INFO]',
        'expected' => 'escape_string($_SERVER[\'PATH_INFO\'])',
    ),
    'parPost' => array(
        'source' => '[$post.id]',
        'expected' => 'post(\'id\')',
    ),
    'parGet' => array(
        'source' => '[$get.id]',
        'expected' => 'get(\'id\')',
    ),
    'parArrVar' => array(
        'source' => '[$info.title]',
        'expected' => '$this->vars[\'info\'][\'title\']',
    ),
    'parArrVarNested' => array(
        'source' => '[$info.title.sex]',
        'expected' => '$this->vars[\'info\'][\'title\'][\'sex\']',
    ),
    'parFun' => array(
        'source' => '[fun=md5(\'aaa\')]',
        'expected' => 'md5(\'aaa\')',
    ),
    'parInclude' => array(
        'files' => array(
            'main.html' => '{include file=part.html}',
            'part.html' => 'PART',
        ),
        'entry' => 'main.html',
        'expected' => 'PART',
        'incs' => array('part.html'),
    ),
    'parIncludeQuoted' => array(
        'files' => array(
            'main.html' => '{include file=\'part.html\'}',
            'part.html' => 'PART',
        ),
        'entry' => 'main.html',
        'expected' => 'PART',
        'incs' => array('part.html'),
    ),
    'parIncludeThenOutput' => array(
        'files' => array(
            'main.html' => '{include file=part.html}',
            'part.html' => '{$name}',
        ),
        'entry' => 'main.html',
        'expected' => '<?php echo $this->getVar(\'name\');?>',
        'incs' => array('part.html'),
    ),
    'parIncludeNested' => array(
        'files' => array(
            'main.html' => '{include file=outer.html}',
            'outer.html' => '{include file=inner.html}',
            'inner.html' => 'IN',
        ),
        'entry' => 'main.html',
        'expected' => 'IN',
        'incs' => array('outer.html', 'inner.html'),
    ),
    'parIncludeUnquotedSubdir' => array(
        'files' => array(
            'main.html' => '{include file=comm/head.html}',
            'comm/head.html' => 'HEAD',
        ),
        'entry' => 'main.html',
        'expected' => 'HEAD',
        'incs' => array('comm/head.html'),
    ),
    // 前台按 tpl_html_dir 在主题目录下找包含文件，不按当前模板所在目录
    'parIncludeHomeHtmlDir' => array(
        'module' => 'home',
        'config' => array('tpl_html_dir' => 'html'),
        'files' => array(
            'html/member/index.html' => '{include file=comm/head.html}',
            'html/comm/head.html' => 'HTML_DIR',
            'comm/head.html' => 'ROOT',
        ),
        'entry' => 'html/member/index.html',
        'expected' => 'HTML_DIR',
        'incs' => array('html/comm/head.html'),
    ),
    'parIncludeHomeWithoutHtmlDir' => array(
        'module' => 'home',
        'config' => array('tpl_html_dir' => ''),
        'files' => array(
            'index.html' => '{include file=comm/head.html}',
            'comm/head.html' => 'ROOT',
        ),
        'entry' => 'index.html',
        'expected' => 'ROOT',
        'incs' => array('comm/head.html'),
    ),
    'defaultUrlFragment' => array(
        'source' => '{pboot:qrcode string={pboot:httpurl}{URL}}',
        'expected' => '{pboot:qrcode string={pboot:httpurl}<?php echo URL;?>}',
    ),
    'defaultPbootIfFragment' => array(
        'source' => '{pboot:if(\'[slide:link]\' != \'\')}',
        'expected' => '{pboot:if(\'[slide:link]\' != \'\')}',
    ),
);
