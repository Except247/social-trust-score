<?php

declare(strict_types=1);

namespace Tests\Support\Concurrency;

use RuntimeException;

final readonly class FileBarrier
{
    public function __construct(
        private string $directory,
        private int $participants = 2,
        private float $timeoutSeconds = 10.0,
    ) {
    }

    public function await(string $participantId): void
    {
        $path = $this->directory
            . '/'
            . $participantId
            . '.ready';

        if (file_put_contents($path, '') === false) {
            throw new RuntimeException(
                'Unable to create barrier marker.',
            );
        }

        $startedAt = hrtime(true);

        while (true) {
            $files = glob($this->directory . '/*.ready');

            if ($files === false) {
                throw new RuntimeException(
                    'Unable to read barrier directory.',
                );
            }

            if (count($files) >= $this->participants) {
                return;
            }

            $elapsed = (hrtime(true) - $startedAt)
                / 1_000_000_000;

            if ($elapsed >= $this->timeoutSeconds) {
                throw new RuntimeException(
                    'Synchronization barrier timeout.',
                );
            }

            usleep(10_000);
        }
    }
}
