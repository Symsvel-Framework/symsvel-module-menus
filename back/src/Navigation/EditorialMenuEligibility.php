<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

/** Administrative eligibility only, independent of publication and current language. */
interface EditorialMenuEligibility
{
    /** @return array<string,bool>|null Null when the content cannot be identified. */
    public function scopes(string $id): ?array;
}
