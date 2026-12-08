<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Declaration;

use SymSvel\Module\Acls\Permission\PermissionCatalog;

/**
 * BO composition stores symbolic ACL resource identities, never browser-supplied
 * paths. Only the installed frontend navigation declaration resolves a link.
 * An ACL reference alone does not declare a visible sidebar item.
 */
final readonly class NativeBoReferences
{
    public function __construct(private PermissionCatalog $permissions) {}

    /** @return list<string> */
    public function keys(): array
    {
        $keys = [];
        foreach ($this->permissions->all() as $permission) {
            if ($permission->action === 'list' && !$permission->technical) {
                $keys[] = 'native.'.$permission->resource;
            }
        }
        sort($keys, SORT_STRING);
        return $keys;
    }

    public function resource(string $key): ?string
    {
        if (!preg_match('/\Anative\.([a-z][a-z0-9_-]{0,149})\z/D', $key, $matches)) return null;
        $permission = $this->permissions->get($matches[1].'.list');
        return $permission !== null && !$permission->technical ? $matches[1] : null;
    }
}
