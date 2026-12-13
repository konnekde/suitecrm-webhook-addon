<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration\Support;

use Symfony\Component\Process\Process;

/** A zip of the add-on whose manifest says another version: what an administrator downloads for a newer release. */
final class AddOnZip
{
    /** The zip the build script makes of a copy of this checkout whose manifest says this version. */
    public static function builtAs(string $version): string
    {
        $checkout = dirname(__DIR__, 3);
        $copy = sys_get_temp_dir() . '/addon-' . $version . '-' . bin2hex(random_bytes(4));
        mkdir($copy);
        foreach (['build-suitecrm-webhooks.sh', 'LICENSE', 'suitecrm-webhooks'] as $item) {
            self::printedBy(['cp', '-r', "$checkout/$item", "$copy/$item"]);
        }
        $manifest = "$copy/suitecrm-webhooks/manifest.php";
        file_put_contents($manifest, preg_replace(
            "/^(    'version' => ')[^']*(',)$/m",
            '${1}' . $version . '${2}',
            (string) file_get_contents($manifest)
        ));

        return trim(self::printedBy(['bash', "$copy/build-suitecrm-webhooks.sh"]));
    }

    /** @param list<string> $command */
    private static function printedBy(array $command): string
    {
        $process = new Process($command);
        $process->mustRun();

        return $process->getOutput();
    }
}
