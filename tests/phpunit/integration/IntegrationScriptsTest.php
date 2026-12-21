<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/ScriptTestCase.php';

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
final class IntegrationScriptsTest extends ScriptTestCase
{
    protected static function suiteDir(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'integration';
    }
}
