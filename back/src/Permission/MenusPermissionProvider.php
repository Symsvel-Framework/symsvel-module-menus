<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Permission;

use SymSvel\Module\Acls\Permission\PermissionDefinition;
use SymSvel\Module\Acls\Permission\PermissionProviderInterface;

final class MenusPermissionProvider implements PermissionProviderInterface
{
    public function permissions(): iterable
    {
        foreach (['list', 'edit', 'assign'] as $action) {
            yield new PermissionDefinition('menus', $action, 'bo.menus.permissions.'.$action);
        }
    }
}
