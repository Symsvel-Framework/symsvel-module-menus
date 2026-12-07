<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Declaration;

/** Stable reference to an existing host route, not a second router or an ACL declaration. */
final readonly class NavigationRoute
{
    public function __construct(
        public string $scope,
        public string $key,
        public string $labelKey,
    ) {
        NavigationIdentity::validate($scope, $key, $labelKey);
    }
}
