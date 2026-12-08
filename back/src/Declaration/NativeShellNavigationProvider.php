<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Declaration;

/**
 * Compatibility catalogue for the native shells and already installed native
 * BO modules. It declares references, not routes or permissions. Feature
 * providers may declare additional identities without modifying the host.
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

        // Match the existing native BO navigation.ts declarations; the actual
        // host probe remains authoritative, including conditional availability.
        foreach ([
            'admins'=>'Admins', 'roles'=>'Roles', 'acls'=>'Acls',
            'settings'=>'Settings', 'mails'=>'Mails', 'languages'=>'Languages',
            'countries'=>'Countries', 'users'=>'Users', 'contents'=>'Contents',
            'menus'=>'Menus',
        ] as $slug=>$name) {
            if (in_array('SymSvel\\Module\\'.$name.'\\'.$name.'Bundle', $this->bundles, true)) {
                yield new NavigationRoute('bo', 'native.'.$slug, 'bo.'.$slug.'.title',
                    authenticatedPath: '/'.$slug, boResource: $slug, boAction: 'list');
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
