<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Declaration;

/** The native administration surface, not a user-created menu catalogue. */
final readonly class NativeMenuSlots
{
    private const SLOTS = [
        'bo' => ['shell.sidebar'],
        'app' => ['shell.sidebar', 'shell.main', 'shell.footer'],
        'front' => ['shell.main', 'shell.footer'],
    ];

    public function __construct(private ?string $appOrigin = null, private ?string $frontOrigin = null) {}

    /** @return array<string, list<string>> */
    public function available(): array
    {
        $result = ['bo' => self::SLOTS['bo']];
        if (trim($this->appOrigin ?? '') !== '') $result['app'] = self::SLOTS['app'];
        if (trim($this->frontOrigin ?? '') !== '') $result['front'] = self::SLOTS['front'];
        return $result;
    }

    public function contains(string $scope, string $key): bool
    {
        return in_array($key, $this->available()[$scope] ?? [], true);
    }

    public function toggleable(string $scope, string $key): bool
    {
        return $scope === 'app' && $this->contains($scope, $key);
    }
}
