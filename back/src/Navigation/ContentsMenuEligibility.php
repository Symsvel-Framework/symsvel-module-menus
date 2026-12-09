<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

use SymSvel\Module\Contents\Publication\ContentExposure;

/** Reuses the existing optional Contents exposure contract, including declared scope restrictions. */
final readonly class ContentsMenuEligibility implements EditorialMenuEligibility
{
    public function __construct(private ?ContentExposure $contents = null) {}

    public function scopes(string $id): ?array
    {
        if ($this->contents === null) return null;
        try {
            // Earlier Contents versions provide only the scope restriction contract.
            if (method_exists($this->contents, 'menuScopes')) return $this->contents->menuScopes($id);
            $settings = $this->contents->settings($id);
        } catch (\DomainException $exception) {
            if ($exception->getMessage() !== 'contents.locale.not_found') throw $exception;
            return null;
        }
        return array_map(static fn (array $scope): bool => $scope['eligible'] === true, $settings);
    }
}
