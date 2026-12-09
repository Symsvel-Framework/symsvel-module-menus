<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Declaration;

/** Code-owned identifiers; none of these are paths or access grants. */
final class NavigationIdentity
{
    public static function validate(string $scope, string $key, string $labelKey, bool $qualified = true, bool $adminLabel = false): void
    {
        $pattern = $qualified
            ? '/\A[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)+\z/D'
            : '/\A[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*\z/D';
        if (!in_array($scope, ['bo', 'app', 'front'], true)
            || strlen($key) > 160 || !preg_match($pattern, $key)) {
            throw new \InvalidArgumentException('Invalid navigation definition identity.');
        }
        self::validateLabel($adminLabel ? 'bo' : $scope, $labelKey);
    }

    public static function validateLabel(string $scope, string $labelKey): void
    {
        if (strlen($labelKey) > 200 || !preg_match('/\A'.preg_quote($scope, '/').'\.[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+(?:\.[a-zA-Z0-9_-]+)*\z/D', $labelKey)) {
            throw new \InvalidArgumentException('Invalid navigation translation key.');
        }
    }
}
