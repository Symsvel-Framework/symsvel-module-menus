<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Declaration;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

#[AutoconfigureTag('symsvel.menus.definition_provider')]
interface NavigationDefinitionProvider
{
    /** @return iterable<NavigationPlacement|NavigationRoute|NavigationBlock> */
    public function definitions(): iterable;
}
