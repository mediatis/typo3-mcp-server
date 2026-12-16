<?php

declare(strict_types=1);

namespace Hn\McpServer\Tests\Functional\Service;

use Hn\McpServer\Service\BackendUserContextService;
use Hn\McpServer\Tests\Functional\AbstractFunctionalTest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Extensions for TYPO3 12 allow their tables on pages in ext_tables.php. Without that file,
 * DataHandler refuses their records.
 */
class ExtTablesTest extends AbstractFunctionalTest
{
    protected array $testExtensionsToLoad = [
        'mcp_server',
        __DIR__ . '/../Fixtures/Extensions/test_request_context',
    ];

    public function testExtTablesAreLoadedForTheImpersonatedUser(): void
    {
        if ((new Typo3Version())->getMajorVersion() > 12) {
            $this->markTestSkipped('Only TYPO3 12 registers allowed tables in ext_tables.php');
        }
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['test_request_context']);

        GeneralUtility::makeInstance(BackendUserContextService::class)->impersonate(1);

        $this->assertTrue($GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['test_request_context']['extTablesLoaded'] ?? false);
    }
}
