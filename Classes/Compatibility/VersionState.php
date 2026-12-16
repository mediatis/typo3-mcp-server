<?php

declare(strict_types=1);

namespace Hn\McpServer\Compatibility;

/**
 * Values of the t3ver_state field.
 *
 * The core VersionState is an enum since TYPO3 13 but a class with integer constants in TYPO3 12.
 */
enum VersionState: int
{
    case DEFAULT_STATE = 0;
    case NEW_PLACEHOLDER = 1;
    case DELETE_PLACEHOLDER = 2;
    case MOVE_POINTER = 4;
}
