<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration\Support;

/**
 * Where a SuiteCRM keeps the code the add-on is installed into. SuiteCRM 8 carries it in public/legacy, under its own
 * screens; SuiteCRM 7 is that code and nothing else. run-integration-tests.sh says which one the image holds.
 */
enum Layout: string
{
    private const WEBROOT = '/var/www/html';

    case SuiteCrm7 = '7';
    case SuiteCrm8 = '8';

    public static function underTest(): self
    {
        $major = getenv('SUITECRM_MAJOR');

        return self::tryFrom($major === false ? '' : $major)
            ?? throw new \RuntimeException('SUITECRM_MAJOR is not 7 or 8: run the tests with run-integration-tests.sh');
    }

    /** The folder of that code in the container. */
    public function folder(): string
    {
        return match ($this) {
            self::SuiteCrm7 => self::WEBROOT,
            self::SuiteCrm8 => self::WEBROOT . '/public/legacy',
        };
    }

    /** What its addresses begin with. */
    public function urlPath(): string
    {
        return match ($this) {
            self::SuiteCrm7 => '',
            self::SuiteCrm8 => '/legacy',
        };
    }
}
