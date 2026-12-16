<?php

declare(strict_types=1);

namespace Hn\McpServer\Tests\Functional;

use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Makes a site configuration written during a test visible: TYPO3 12 reads all sites
 * when the SiteFinder is created, which the test setup already does.
 */
final class SiteCache
{
    public static function flush(): void
    {
        GeneralUtility::makeInstance(SiteFinder::class)->getAllSites(false);
    }
}
