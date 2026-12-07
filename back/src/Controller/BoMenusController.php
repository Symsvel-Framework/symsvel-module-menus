<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Controller;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use SymSvel\Module\Acls\Access\BoAccessGate;
use SymSvel\Module\Languages\Service\LanguageCatalog;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Persistence\MenuRepository;
use SymSvel\Module\Menus\Persistence\PlacementRepository;

#[Route('/apibo/menus', name: 'symsvel_menus_bo_')]
final readonly class BoMenusController
{
    public function __construct(
        private BoAccessGate $gate,
        private MenuRepository $menus,
        private NavigationCatalogue $catalogue,
        private PlacementRepository $placements,
        private LanguageCatalog $languages,
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        return $this->run($request, 'list', function () use ($request): array {
            $query = $request->query->all();
            $scope = $query['scope'] ?? null;
            $after = $query['after'] ?? null;
            if (($scope !== null && !is_string($scope)) || ($after !== null && !is_string($after))) {
                throw new \InvalidArgumentException();
            }
            $rows = $this->menus->list($scope, $after);
            foreach ($rows as &$row) {
                $row['generation'] = (int) $row['generation'];
            }
            unset($row);
            return $rows;
        });
    }

    #[Route('/definitions', name: 'definitions', methods: ['GET'])]
    public function definitions(Request $request): JsonResponse
    {
        return $this->run($request, 'list', function (): array {
            $placements = [];
            foreach ($this->catalogue->placements() as $placement) {
                $placements[] = [
                    'scope' => $placement->scope, 'key' => $placement->key, 'labelKey' => $placement->labelKey,
                    'assignment' => $this->placements->find($placement->scope, $placement->key),
                ];
            }
            return [
                'placements' => $placements,
                'routes' => array_values($this->catalogue->routes()),
                'blocks' => array_values($this->catalogue->blocks()),
            ];
        });
    }

    #[Route('/languages', name: 'languages', methods: ['GET'])]
    public function languages(Request $request): JsonResponse
    {
        return $this->run($request, 'list', fn () => $this->languages->availableForAdministration());
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        return $this->run($request, 'edit', function () use ($request): array {
            $body = self::body($request, ['scope', 'key']);
            if (!is_string($body['scope']) || !is_string($body['key'])) {
                throw new \InvalidArgumentException();
            }
            return ['id' => $this->menus->create($body['scope'], $body['key'])];
        }, 201);
    }

    #[Route('/{id<[a-f0-9]{32}>}', name: 'detail', methods: ['GET'])]
    public function detail(Request $request, string $id): JsonResponse
    {
        return $this->run($request, 'list', fn () => $this->menus->find($id));
    }

    #[Route('/{id<[a-f0-9]{32}>}/tree', name: 'tree', methods: ['PUT'])]
    public function replaceTree(Request $request, string $id): JsonResponse
    {
        return $this->run($request, 'edit', function () use ($request, $id): ?array {
            $existing = $this->menus->find($id);
            if ($existing === null) {
                return null;
            }
            $body = self::body($request, ['generation', 'items']);
            if (!is_int($body['generation']) || !is_array($body['items']) || !array_is_list($body['items'])) {
                throw new \InvalidArgumentException();
            }
            $available = array_fill_keys(array_column($this->languages->availableForAdministration(), 'iso_code'), true);
            $previous = array_column($existing['items'], null, 'id');
            foreach ($body['items'] as $item) {
                if (!is_array($item) || !is_int($item['id'] ?? null) || !is_array($item['labels'] ?? null)
                    || count($item) !== 6 || array_diff(['id', 'parent', 'position', 'kind', 'target', 'labels'], array_keys($item)) !== []) {
                    throw new \InvalidArgumentException();
                }
                $old = $previous[$item['id']] ?? null;
                // Preserve an existing unavailable reference during reorder; never introduce a new one.
                $sameTarget = $old !== null && $old['kind'] === $item['kind'] && $old['target'] === $item['target'];
                if (in_array($item['kind'], ['route', 'module'], true)) {
                    if (!is_string($item['target'])) {
                        throw new \InvalidArgumentException();
                    }
                    $definition = $item['kind'] === 'route'
                        ? $this->catalogue->route($existing['scope'], $item['target'])
                        : $this->catalogue->block($existing['scope'], $item['target']);
                    if ($definition === null && !$sameTarget) {
                        throw new \InvalidArgumentException();
                    }
                }
                foreach ($item['labels'] as $locale => $label) {
                    if (!isset($available[$locale]) && !($old !== null && array_key_exists($locale, $old['labels']) && $old['labels'][$locale] === $label)) {
                        throw new \InvalidArgumentException();
                    }
                }
            }
            return ['generation' => $this->menus->replaceTree($id, $body['generation'], $body['items'])];
        });
    }

    #[Route('/placements/{scope<bo|app|front>}/{key<[a-z][a-z0-9_.-]*>}', name: 'assign', methods: ['PUT'])]
    public function assign(Request $request, string $scope, string $key): JsonResponse
    {
        return $this->run($request, 'assign', function () use ($request, $scope, $key): ?array {
            if ($this->catalogue->placement($scope, $key) === null) {
                return null;
            }
            $body = self::body($request, ['generation', 'menu_id']);
            if (!is_int($body['generation']) || ($body['menu_id'] !== null && !is_string($body['menu_id']))) {
                throw new \InvalidArgumentException();
            }
            return ['generation' => $this->placements->assign($scope, $key, $body['menu_id'], $body['generation'])];
        });
    }

    private function run(Request $request, string $action, callable $operation, int $status = 200): JsonResponse
    {
        $decision = $this->gate->check($request, 'menus', $action);
        if (!$decision->allowed()) {
            return self::fail($decision->status);
        }
        try {
            $data = $operation();
            return $data === null ? self::fail(404) : self::reply(['data' => $data], $status);
        } catch (\InvalidArgumentException | \JsonException) {
            return self::fail(400);
        } catch (UniqueConstraintViolationException | \DomainException) {
            return self::fail(409);
        }
    }

    private static function body(Request $request, array $keys): array
    {
        if (strtolower(trim(explode(';', $request->headers->get('Content-Type', ''))[0])) !== 'application/json'
            || strlen($request->getContent()) > 2000000) {
            throw new \InvalidArgumentException();
        }
        $data = json_decode($request->getContent(), true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($data) || array_is_list($data) || count($data) !== count($keys) || array_diff($keys, array_keys($data)) !== []) {
            throw new \InvalidArgumentException();
        }
        return $data;
    }

    private static function fail(int $status): JsonResponse
    {
        return self::reply(['error' => ['code' => match ($status) {
            400 => 'invalid_request', 401 => 'unauthorized', 403 => 'forbidden', 404 => 'not_found',
            409 => 'conflict', default => 'unavailable',
        }]], $status);
    }

    private static function reply(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse($data, $status);
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}
