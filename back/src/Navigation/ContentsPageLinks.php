<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

use SymSvel\Module\Contents\Publication\ContentExposure;

/** Optional service reference, not a mandatory Composer dependency. */
final readonly class ContentsPageLinks implements PublicPageLinks
{
    public function __construct(private ?ContentExposure $contents = null) {}

    public function resolve(string $scope, string $locale, array $ids): array
    {
        return $this->contents?->publicLinks($scope, $locale, $ids) ?? [];
    }
}
