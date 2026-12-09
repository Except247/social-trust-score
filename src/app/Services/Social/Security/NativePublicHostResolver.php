<?php

declare(strict_types=1);

namespace App\Services\Social\Security;

use App\Domain\Social\Contracts\PublicHostResolverInterface;

final class NativePublicHostResolver implements PublicHostResolverInterface
{
    public function resolvesOnlyToPublicAddresses(string $host): bool
    {
        $addresses = gethostbynamel($host);

        if ($addresses === false || $addresses === []) {
            return false;
        }

        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}
