<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Declaration;

final readonly class NavigationCatalogue
{
    private array $placements;
    private array $routes;
    private array $blocks;

    /** @param iterable<NavigationDefinitionProvider> $providers */
    public function __construct(iterable $providers)
    {
        $placements = $routes = $blocks = [];
        $count = 0;
        foreach ($providers as $provider) {
            if (!$provider instanceof NavigationDefinitionProvider) {
                throw new \LogicException('Invalid navigation definition provider.');
            }
            foreach ($provider->definitions() as $definition) {
                if (++$count > 3000) {
                    throw new \LogicException('Navigation catalogue exceeds supported size.');
                }
                if ($definition instanceof NavigationPlacement) {
                    $index = &$placements;
                } elseif ($definition instanceof NavigationRoute) {
                    $index = &$routes;
                } elseif ($definition instanceof NavigationBlock) {
                    $index = &$blocks;
                } else {
                    throw new \LogicException('Invalid navigation definition.');
                }
                $id = $definition->scope.':'.$definition->key;
                if (isset($index[$id])) {
                    throw new \LogicException('Duplicate navigation definition.');
                }
                $index[$id] = $definition;
                unset($index);
            }
        }
        foreach ($blocks as $block) {
            foreach ($block->entries as $entry) {
                if ($entry['kind'] === 'route' && !isset($routes[$block->scope.':'.$entry['target']])) {
                    throw new \LogicException('Block references an undeclared route in its scope.');
                }
            }
        }
        ksort($placements, SORT_STRING);
        ksort($routes, SORT_STRING);
        ksort($blocks, SORT_STRING);
        $this->placements = $placements;
        $this->routes = $routes;
        $this->blocks = $blocks;
    }

    /** @return array<string, NavigationPlacement> */
    public function placements(): array { return $this->placements; }

    /** @return array<string, NavigationRoute> */
    public function routes(): array { return $this->routes; }

    /** @return array<string, NavigationBlock> */
    public function blocks(): array { return $this->blocks; }

    public function placement(string $scope, string $key): ?NavigationPlacement
    {
        return $this->placements[$scope.':'.$key] ?? null;
    }

    public function route(string $scope, string $key): ?NavigationRoute
    {
        return $this->routes[$scope.':'.$key] ?? null;
    }

    public function block(string $scope, string $key): ?NavigationBlock
    {
        return $this->blocks[$scope.':'.$key] ?? null;
    }
}
