<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Controller;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use SymSvel\Module\Menus\Navigation\PublicMenuResolver;

final readonly class PublicMenusController
{
    public function __construct(private PublicMenuResolver $menus) {}

    #[Route('/apiopen/menus/{scope<app|front>}/{locale<[a-z]{2,4}>}/{placement<[a-z][a-z0-9_.-]*>}', name: 'symsvel_menus_public_placement', methods: ['GET'], format: 'json')]
    public function placement(string $scope, string $locale, string $placement): JsonResponse
    {
        $items = $this->menus->resolve($scope, $locale, $placement);
        $response = $items === null
            ? new JsonResponse(['error' => ['code' => 'not_found']], 404)
            : new JsonResponse(['data' => $items]);
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}
