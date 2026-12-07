<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Declaration;

final readonly class NavigationPlacement
{
    public function __construct(
        public string $scope,
        public string $key,
        public string $labelKey,
    ) {
        NavigationIdentity::validate($scope, $key, $labelKey, false, true);
    }
}
