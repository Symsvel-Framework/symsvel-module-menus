<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SymSvel\Module\Menus\MenusBundle;

final class MenusBundleTest extends TestCase
{
    public function testBundleCanBeInstantiated(): void
    {
        self::assertInstanceOf(MenusBundle::class, new MenusBundle());
    }
}
