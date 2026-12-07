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
        public ?string $publicPath = null,
    ) {
        NavigationIdentity::validate($scope, $key, $labelKey);
        // Only a trusted provider may opt in a real, anonymous host route.
        // No arbitrary URI, query, fragment, credentials or traversal.
        if ($publicPath !== null && (!in_array($scope, ['app', 'front'], true)
            || strlen($publicPath) > 512 || !preg_match('~\A/(?:[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*)?\z~D', $publicPath))) {
            throw new \InvalidArgumentException('Invalid public navigation path.');
        }
    }
}
