<?php

declare(strict_types=1);

namespace App\Domain\Social\Contracts;

interface PublicHostResolverInterface
{
    public function resolvesOnlyToPublicAddresses(string $host): bool;
}
