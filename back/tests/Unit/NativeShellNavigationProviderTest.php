<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SymSvel\Module\Menus\Declaration\NativeShellNavigationProvider;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;

final class NativeShellNavigationProviderTest extends TestCase
{
    public function testSlotsAndInstalledModuleReferences(): void
    {
        $catalogue = new NavigationCatalogue([new NativeShellNavigationProvider([
            'MenusBundle'=>'SymSvel\Module\Menus\MenusBundle',
            'SettingsBundle'=>'SymSvel\Module\Settings\SettingsBundle',
            'GdprBundle'=>'SymSvel\Module\Gdpr\GdprBundle',
        ])]);
        self::assertCount(8,$catalogue->placements());
        self::assertNotNull($catalogue->placement('bo','shell.sidebar'));
        self::assertNotNull($catalogue->placement('app','shell.topbar'));
        self::assertNotNull($catalogue->placement('front','shell.footer'));
        self::assertNull($catalogue->route('bo','native.users'));
        $settings = $catalogue->route('bo','native.settings');
        self::assertSame('/settings',$settings->authenticatedPath);
        self::assertSame('settings',$settings->boResource);
        self::assertSame('list',$settings->boAction);
        self::assertNull($settings->publicPath);
        self::assertNull($catalogue->route('app','native.dashboard')->publicPath);
        self::assertSame('/privacy',$catalogue->route('front','native.privacy')->publicPath);
        self::assertSame('bo.menus.routes.privacy',$catalogue->route('front','native.privacy')->adminLabelKey);
        $absent = new NavigationCatalogue([new NativeShellNavigationProvider([])]);
        self::assertNull($absent->route('front','native.privacy'));
        self::assertNull($absent->route('bo','native.settings'));
    }

    public function testShellLabelsExistInBothLanguages(): void
    {
        foreach (['bo','app','front'] as $scope) {
            foreach (['fr','en'] as $locale) {
                $source = file_get_contents(dirname(__DIR__,3).'/'.$scope.'/src/lib/translations/'.$locale.'.ts');
                $dictionary = json_decode(substr(trim($source),15,-10),true,16,JSON_THROW_ON_ERROR);
                foreach (['home','privacy','dashboard'] as $key) self::assertNotEmpty($dictionary['routes'][$key]);
                if ($scope === 'bo') foreach (['sidebar','topbar','main','footer'] as $key) self::assertNotEmpty($dictionary['slots'][$key]);
            }
        }
    }
}
