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
        public ?string $authenticatedPath = null,
        public ?string $boResource = null,
        public ?string $boAction = null,
        public ?string $adminLabelKey = null,
    ) {
        NavigationIdentity::validate($scope, $key, $labelKey);
        if ($adminLabelKey !== null) {
            NavigationIdentity::validateLabel('bo', $adminLabelKey);
        }
        // Only a trusted provider may opt in a real, anonymous host route.
        // No arbitrary URI, query, fragment, credentials or traversal.
        if ($publicPath !== null && (!in_array($scope, ['app', 'front'], true)
            || strlen($publicPath) > 512 || !preg_match('~\A/(?:[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*)?\z~D', $publicPath))) {
            throw new \InvalidArgumentException('Invalid public navigation path.');
        }
        if ($authenticatedPath !== null && (!in_array($scope,['bo','app'],true)
            || strlen($authenticatedPath)>512 || !preg_match('~\A/(?:[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*)?\z~D',$authenticatedPath))) {
            throw new \InvalidArgumentException('Invalid authenticated navigation path.');
        }
        if ($scope === 'bo' && $authenticatedPath !== null) {
            if ($boResource === null || $boAction === null || strlen($boResource)>150 || strlen($boAction)>100
                || !preg_match('/\A[a-z][a-z0-9_-]*\z/D',$boResource)
                || !preg_match('/\A[a-z][A-Za-z0-9_:-]*\z/D',$boAction)) {
                throw new \InvalidArgumentException('BO route requires its native ACL resource and action.');
            }
        } elseif ($boResource !== null || $boAction !== null) {
            throw new \InvalidArgumentException('Unexpected BO navigation permission.');
        }
    }
}
