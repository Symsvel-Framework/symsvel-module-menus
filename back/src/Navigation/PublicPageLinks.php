<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

/** Optional read-only bridge. The content owner decides actual public availability. */
interface PublicPageLinks
{
    /** @param list<string> $ids
     * @return array<string,array{title:string,slug:string}>
     */
    public function resolve(string $scope, string $locale, array $ids): array;
}
