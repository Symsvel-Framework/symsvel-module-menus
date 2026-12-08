<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

use Symfony\Component\HttpFoundation\Request;
use SymSvel\Module\Acls\Access\BoAccessGate;
use SymSvel\Module\Languages\Service\LanguageCatalog;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Declaration\NativeBoReferences;
use SymSvel\Module\Menus\Declaration\NativeMenuSlots;
use SymSvel\Module\Menus\Persistence\MenuRepository;
use SymSvel\Module\Menus\Persistence\PlacementRepository;
use SymSvel\Module\Auth\Token\TokenSubject;

/** Runtime read, not an administrative menu permission or authorization to visit a route. */
final readonly class AuthenticatedMenuResolver
{
    public function __construct(
        private NavigationCatalogue $catalogue,
        private PlacementRepository $placements,
        private MenuRepository $menus,
        private ResolvedMenuPresentation $presentation,
        private LanguageCatalog $languages,
        private BoAccessGate $gate,
        private ?NativeBoReferences $nativeBoReferences = null,
        private ?NativeMenuSlots $nativeSlots = null,
    ) {}

    /** Caller must resolve a current principal with the native Auth request contract. */
    public function resolve(Request $request,TokenSubject $subject,string $locale,string $placement): ?array
    {
        $scope = $subject->context;
        $languages = $scope === 'bo' ? $this->languages->availableForAdministration() : $this->languages->publicLanguages();
        if (!in_array($scope,['bo','app'],true) || !in_array($locale,array_column($languages,'iso_code'),true)) {
            return null;
        }
        if ($this->nativeSlots !== null && !$this->nativeSlots->contains($scope,$placement)) return null;
        $assignment = $this->placements->find($scope,$placement);
        if ($assignment === null) {
            return null;
        }
        if ($assignment['menu_id'] === null) {
            return ['configured'=>false,'items'=>[]];
        }
        $menu = $this->menus->find($assignment['menu_id']);
        if ($menu === null || $menu['scope'] !== $scope) {
            return ['configured'=>false,'items'=>[]];
        }

        // Restrict ACL probes to targets actually referenced in this menu.
        $referenced = [];
        foreach ($menu['items'] as $entry) {
            if ($entry['kind'] === 'route') {
                $referenced[$entry['target']] = true;
            } elseif ($entry['kind'] === 'module') {
                $block = $this->catalogue->block($scope,$entry['target']);
                foreach ($block?->entries ?? [] as $child) {
                    if ($child['kind'] === 'route') {
                        $referenced[$child['target']] = true;
                    }
                }
            }
        }

        $paths = $decisions = [];
        $symbolic = $scope === 'bo' && $placement === 'shell.sidebar' && $this->nativeBoReferences !== null;
        foreach ($referenced as $key => $_) {
            $route = $this->catalogue->route($scope,$key);
            if ($symbolic && ($resource = $this->nativeBoReferences->resource($key)) !== null) {
                $permission = $resource.':list';
                $decision = $decisions[$permission] ??= $this->gate->check($request,$resource,'list');
                if ($decision->status === 401 || ($decision->allowed() && $decision->actorId !== $subject->id)) return null;
                if ($decision->allowed()) {
                    // The client must match nativeKey to its installed, probed declaration.
                    $paths[$key] = $route?->authenticatedPath;
                }
                continue;
            }
            if ($route === null) {
                continue;
            }
            if ($scope === 'bo') {
                if ($route->authenticatedPath === null || $route->boResource === null || $route->boAction === null) {
                    continue;
                }
                $permission = $route->boResource.':'.$route->boAction;
                $decision = $decisions[$permission] ??= $this->gate->check($request,$route->boResource,$route->boAction);
                if ($decision->status === 401 || ($decision->allowed() && $decision->actorId !== $subject->id)) {
                    // Session or principal changed during authorization; refuse the entire projection.
                    return null;
                }
                if (!$decision->allowed()) {
                    continue;
                }
                $paths[$key] = $route->authenticatedPath;
            } else {
                // App auth opt-in means available to every active App principal.
                // Per-account business restrictions remain at the target, not in this registry.
                $path = $route->authenticatedPath ?? $route->publicPath;
                if ($path !== null) {
                    $paths[$key] = $path;
                }
            }
        }
        return ['configured'=>true,'items'=>$this->presentation->present($scope,$locale,$menu['items'],$paths,$symbolic)];
    }
}
