<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Controller;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use SymSvel\Module\Acls\Access\BoAccessGate;
use SymSvel\Module\Acls\Access\BoAccessDecision;
use SymSvel\Module\Languages\Service\LanguageCatalog;
use SymSvel\Module\Settings\Service\SettingManager;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Declaration\NativeMenuSlots;
use SymSvel\Module\Menus\Declaration\NativeBoReferences;
use SymSvel\Module\Menus\Persistence\NativeMenuStore;

#[Route('/apibo/menus', name: 'symsvel_menus_bo_')]
final readonly class BoMenusController
{
    public function __construct(
        private BoAccessGate $gate,
        private NavigationCatalogue $catalogue,
        private LanguageCatalog $languages,
        private NativeMenuSlots $nativeSlots,
        private NativeMenuStore $nativeMenus,
        private NativeBoReferences $nativeBoReferences,
        private SettingManager $settings,
    ) {}

    /** Existing native navigation.ts probe; no generic menu inventory. */
    #[Route('', name: 'list', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        return $this->run($request, 'list', static fn (): array => []);
    }

    #[Route('/languages', name: 'languages', methods: ['GET'])]
    public function languages(Request $request): JsonResponse
    {
        return $this->run($request, 'list', fn () => $this->languages->availableForAdministration());
    }

    /** Fixed native slots; independent of the legacy generic catalogue. */
    #[Route('/native', name: 'native_definitions', methods: ['GET'])]
    public function nativeDefinitions(Request $request): JsonResponse
    {
        return $this->run($request, 'list', function (BoAccessDecision $decision) use ($request): array {
            $available = $this->nativeSlots->available();
            $placements = [];
            foreach ($available as $scope => $keys) {
                foreach ($keys as $key) {
                    $placement = $this->catalogue->placement($scope, $key);
                    if ($placement === null) throw new \LogicException('Missing native placement declaration.');
                    $placements[] = [
                        'scope' => $scope, 'key' => $key, 'labelKey' => $placement->labelKey,
                        'toggleable' => $this->nativeSlots->toggleable($scope, $key),
                    ];
                }
            }
            $edit = $this->gate->check($request, 'menus', 'edit');
            $assign = $this->gate->check($request, 'menus', 'assign');
            return [
                'placements' => $placements,
                'routes' => array_values(array_filter($this->catalogue->routes(),
                    static fn ($route) => isset($available[$route->scope]) && $route->scope !== 'bo')),
                'blocks' => array_values(array_filter($this->catalogue->blocks(),
                    static fn ($block) => isset($available[$block->scope]) && $block->scope !== 'bo')),
                'boReferences' => $this->nativeBoReferences->keys(),
                'multilingual' => $this->settings->get('languages.multilingual') === '1',
                'canEdit' => $edit->allowed() && $edit->actorId === $decision->actorId,
                'canToggle' => $edit->allowed() && $assign->allowed()
                    && $edit->actorId === $decision->actorId && $assign->actorId === $decision->actorId,
            ];
        });
    }

    #[Route('/native/{scope<bo|app|front>}/{key<[a-z][a-z0-9_.-]*>}', name: 'native_detail', methods: ['GET'])]
    public function nativeDetail(Request $request, string $scope, string $key): JsonResponse
    {
        return $this->run($request, 'list', fn () => $this->nativeMenus->find($scope, $key));
    }

    #[Route('/native/{scope<bo|app|front>}/{key<[a-z][a-z0-9_.-]*>}', name: 'native_save', methods: ['PUT'])]
    public function nativeSave(Request $request, string $scope, string $key): JsonResponse
    {
        return $this->run($request, 'edit', function (BoAccessDecision $decision) use ($request, $scope, $key): array|JsonResponse|null {
            $existing = $this->nativeMenus->find($scope, $key);
            if ($existing === null) return null;
            $body = self::body($request, ['generation', 'placementGeneration', 'enabled', 'items']);
            if (!is_int($body['generation']) || !is_int($body['placementGeneration']) || !is_bool($body['enabled'])
                || !is_array($body['items']) || !array_is_list($body['items'])) {
                throw new \InvalidArgumentException();
            }
            if ($body['generation'] !== $existing['generation'] || $body['placementGeneration'] !== $existing['placementGeneration']) {
                throw new \DomainException('menus.generation.conflict');
            }
            if ($body['enabled'] !== $existing['enabled']) {
                if (!$existing['toggleable']) throw new \InvalidArgumentException();
                $grant = $this->gate->check($request, 'menus', 'assign');
                if (!$grant->allowed()) return self::fail($grant->status);
                if ($grant->actorId !== $decision->actorId) return self::fail(401);
            }
            $this->validateItems($existing, $body['items']);
            $this->validateNativeItems($existing, $body['items']);
            return $this->nativeMenus->save($scope, $key, $body['generation'], $body['placementGeneration'],
                $body['enabled'], $body['items']);
        });
    }

    /** The native editor reorders existing editorial references; association writes are a separate contract. */
    private function validateNativeItems(array $existing, array $items): void
    {
        $old = array_column($existing['items'], null, 'id');
        $native = [];
        $byId = array_column($items, null, 'id');
        foreach ($items as $item) {
            $parent = $item['parent'];
            // Historical compositions remain readable. Every native editor save
            // must use root-level groups and group-only parents.
            if ($parent !== null && (!is_int($parent) || $item['kind'] === 'group'
                || ($byId[$parent]['kind'] ?? null) !== 'group')) {
                throw new \InvalidArgumentException();
            }
            $previous = $old[$item['id']] ?? null;
            if ($existing['scope'] === 'bo') {
                if (!in_array($item['kind'], ['route', 'group', 'separator'], true)) {
                    throw new \InvalidArgumentException();
                }
                if ($item['kind'] === 'route') {
                    if ($item['labels'] !== [] || isset($native[$item['target']])) throw new \InvalidArgumentException();
                    if ($this->nativeBoReferences->resource($item['target']) === null && ($previous === null || $previous['kind'] !== 'route'
                        || $previous['target'] !== $item['target'])) {
                        throw new \InvalidArgumentException();
                    }
                    $native[$item['target']] = true;
                }
            } elseif ($item['kind'] === 'page' && ($previous === null || $previous['kind'] !== 'page'
                || $previous['target'] !== $item['target'])) {
                throw new \InvalidArgumentException();
            }
        }
        if ($existing['scope'] !== 'bo') {
            $next = array_column($items, null, 'id');
            foreach ($existing['items'] as $entry) {
                if ($entry['kind'] === 'page' && (($next[$entry['id']]['kind'] ?? null) !== 'page'
                    || $next[$entry['id']]['target'] !== $entry['target'])) {
                    throw new \InvalidArgumentException();
                }
            }
        }
        if ($existing['scope'] === 'bo') {
            foreach ($existing['items'] as $entry) {
                if ($entry['kind'] === 'route' && !isset($native[$entry['target']])) {
                    throw new \InvalidArgumentException();
                }
            }
        }
    }

    private function validateItems(array $existing, array $items): void
    {
        $available = array_fill_keys(array_column($this->languages->availableForAdministration(), 'iso_code'), true);
        $previous = array_column($existing['items'], null, 'id');
        foreach ($items as $item) {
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
                if ($definition === null && !$sameTarget && !($existing['scope'] === 'bo'
                    && $item['kind'] === 'route' && $this->nativeBoReferences->resource($item['target']) !== null)) {
                    throw new \InvalidArgumentException();
                }
            }
            foreach ($item['labels'] as $locale => $label) {
                if (!isset($available[$locale]) && !($old !== null && array_key_exists($locale, $old['labels']) && $old['labels'][$locale] === $label)) {
                    throw new \InvalidArgumentException();
                }
            }
        }
    }

    private function run(Request $request, string $action, callable $operation, int $status = 200): JsonResponse
    {
        $decision = $this->gate->check($request, 'menus', $action);
        if (!$decision->allowed()) {
            return self::fail($decision->status);
        }
        try {
            $data = $operation($decision);
            if ($data instanceof JsonResponse) return $data;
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
