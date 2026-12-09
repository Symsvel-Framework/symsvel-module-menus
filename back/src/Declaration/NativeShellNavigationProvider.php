<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Declaration;

/**
 * Native public/App routes and shell placements. BO links are discovered by
 * the BO host and checked against the installed ACL catalogue, never listed here.
 * Retired placements are retained internally only for legacy detection.
 */
final readonly class NativeShellNavigationProvider implements NavigationDefinitionProvider
{
    /** @param array<string, class-string> $bundles Symfony's installed bundles */
    public function __construct(private array $bundles) {}

    public function definitions(): iterable
    {
        foreach ([
            'bo' => ['sidebar', 'topbar'],
            'app' => ['sidebar', 'topbar', 'main', 'footer'],
            'front' => ['main', 'footer'],
        ] as $scope => $slots) {
            foreach ($slots as $slot) {
                yield new NavigationPlacement($scope, 'shell.'.$slot, 'bo.menus.slots.'.$slot);
            }
        }

        foreach (['app','front'] as $scope) {
            yield new NavigationRoute($scope, 'native.home', $scope.'.menus.routes.home',
                publicPath: '/', adminLabelKey: 'bo.menus.routes.home');
            if (in_array('SymSvel\\Module\\Gdpr\\GdprBundle', $this->bundles, true)) {
                yield new NavigationRoute($scope, 'native.privacy', $scope.'.menus.routes.privacy',
                    publicPath: '/privacy', adminLabelKey: 'bo.menus.routes.privacy');
            }
        }
        // Dashboard is an existing authenticated App route, not a public route.
        yield new NavigationRoute('app', 'native.dashboard', 'app.menus.routes.dashboard',
            authenticatedPath: '/dashboard', adminLabelKey: 'bo.menus.routes.dashboard');
    }
}
