<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Support;

use Nowo\SentryBundle\User\UserContextProviderInterface;
use Nowo\SentryBundle\User\UserRef;

/**
 * A host provider that never sends a user.
 */
final class NoUserProvider implements UserContextProviderInterface
{
    public function contextFor(UserRef $user): ?array
    {
        return null;
    }
}
