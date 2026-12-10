<?php

declare(strict_types=1);

namespace Konnek\WebhookAddon\Tests\Integration\Support;

use Symfony\Component\Process\Process;

/**
 * What testcontainers-php 0.2.0 cannot do, through the docker CLI it shells out to itself: its Container has no
 * network of its own, no host port lookup, and its execute() gives a command 60 s (SuiteCRM's installer takes longer).
 */
final class Docker
{
    public static function createNetwork(string $name): void
    {
        (new Process(['docker', 'network', 'create', $name]))->mustRun();
    }

    public static function removeNetwork(string $name): void
    {
        (new Process(['docker', 'network', 'rm', $name]))->run();
    }

    /** The port on this host that a container port is published on. */
    public static function hostPort(string $containerId, int $containerPort): int
    {
        $process = new Process(['docker', 'port', $containerId, (string) $containerPort]);
        $process->mustRun();
        preg_match('/:(\d+)$/m', $process->getOutput(), $match) === 1
            || throw new \RuntimeException('no published port in: ' . $process->getOutput());

        return (int) $match[1];
    }

    /**
     * Runs a command in the container and answers what it printed; a command that fails throws with its output.
     * $stdin, when given, is what the command reads.
     *
     * @param array<string> $command
     */
    public static function exec(
        string $containerId,
        array $command,
        float $timeoutSeconds = 60,
        ?string $stdin = null,
    ): string {
        $process = new Process(['docker', 'exec', ...($stdin === null ? [] : ['-i']), $containerId, ...$command]);
        $process->setTimeout($timeoutSeconds);
        $process->setInput($stdin);
        $process->mustRun();

        return $process->getOutput();
    }

    /**
     * Runs a command in the container, as this user when given, and answers its exit code and what it printed on each
     * stream, whether it succeeded or not. $stdin, when given, is what the command reads.
     *
     * @param array<string> $command
     *
     * @return array{code: int, output: string, error: string}
     */
    public static function run(string $containerId, array $command, ?string $user = null, ?string $stdin = null): array
    {
        $process = new Process([
            'docker', 'exec', ...($stdin === null ? [] : ['-i']), ...($user === null ? [] : ['-u', $user]),
            $containerId, ...$command,
        ]);
        $process->setTimeout(60);
        $process->setInput($stdin);
        $process->run();

        return ['code' => (int) $process->getExitCode(), 'output' => $process->getOutput(), 'error' => $process->getErrorOutput()];
    }
}
