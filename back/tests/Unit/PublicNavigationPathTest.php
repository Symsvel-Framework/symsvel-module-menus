<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SymSvel\Module\Menus\Declaration\NavigationRoute;

final class PublicNavigationPathTest extends TestCase
{
    #[DataProvider('invalid')]
    public function testRejectsUnsafeOrNonPublicPath(string $scope,string $path): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new NavigationRoute($scope,'project.test',$scope.'.project.test',$path);
    }
    public static function invalid(): iterable
    {
        yield ['front','//example.com'];
        yield ['front','/a/../b'];
        yield ['front','/a?token=secret'];
        yield ['front','/a#fragment'];
        yield ['front','/a%2fb'];
        yield ['front','https://example.com'];
        yield ['bo','/admins'];
    }
    public function testAuthenticatedRouteRequiresExplicitBoAclAndCannotBeFront(): void
    {
        self::assertSame('/admins',(new NavigationRoute('bo','project.admins','bo.project.admins',authenticatedPath:'/admins',boResource:'admins',boAction:'list'))->authenticatedPath);
        foreach ([
            ['bo','/admins',null,null],['bo','//evil.test','admins','list'],['front','/private',null,null],['app','/private','admins','list'],
        ] as [$scope,$path,$resource,$action]) {
            try {
                new NavigationRoute($scope,'project.test',$scope.'.project.test',authenticatedPath:$path,boResource:$resource,boAction:$action);
                self::fail('Unsafe declaration accepted.');
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testPublicOptInIsExplicit(): void
    {
        self::assertNull((new NavigationRoute('front','project.test','front.project.test'))->publicPath);
        self::assertSame('/catalogue/list',(new NavigationRoute('front','project.test','front.project.test','/catalogue/list'))->publicPath);
    }
}
