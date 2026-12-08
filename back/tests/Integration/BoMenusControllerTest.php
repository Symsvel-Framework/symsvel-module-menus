<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use SymSvel\Module\Acls\Access\BoAccessGate;
use SymSvel\Module\Acls\Access\BoAccessDecision;
use SymSvel\Module\Menus\Controller\BoMenusController;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Declaration\NativeMenuSlots;
use SymSvel\Module\Menus\Declaration\NativeBoReferences;
use SymSvel\Module\Acls\Permission\PermissionCatalog;
use SymSvel\Module\Acls\Permission\PermissionDefinition;
use SymSvel\Module\Acls\Permission\PermissionProviderInterface;
use SymSvel\Module\Menus\Declaration\NativeShellNavigationProvider;
use SymSvel\Module\Menus\Persistence\NativeMenuStore;
use SymSvel\Module\Menus\Declaration\NavigationDefinitionProvider;
use SymSvel\Module\Menus\Declaration\NavigationPlacement;
use SymSvel\Module\Menus\Declaration\NavigationRoute;
use SymSvel\Module\Menus\Declaration\NavigationBlock;
use SymSvel\Module\Menus\Navigation\PublicMenuResolver;
use SymSvel\Module\Menus\Navigation\PublicPageLinks;
use SymSvel\Module\Menus\Navigation\ContentsPageLinks;
use SymSvel\Module\Menus\Navigation\MenuProjection;
use SymSvel\Module\Menus\Controller\PublicMenusController;
use SymSvel\Module\Menus\Persistence\MenuRepository;
use SymSvel\Module\Menus\Persistence\PlacementRepository;
use SymSvel\Module\Languages\Service\LanguageCatalog;
use SymSvel\Module\Languages\Service\LanguagesSettingDefinitionProvider;
use SymSvel\Module\Settings\Entity\Setting;
use SymSvel\Module\Settings\Repository\SettingRepository;
use SymSvel\Module\Settings\Service\SettingKeyQualifier;
use SymSvel\Module\Settings\Service\SettingManager;
use SymSvel\Module\Settings\Service\SettingRegistry;
use SymSvel\Module\Settings\Service\SettingSecretCipher;

final class BoMenusControllerTest extends TestCase
{
    private Connection $connection;
    private Connection $languageDb;
    private MenuRepository $repository;
    private PlacementRepository $placements;
    private BoMenusController $controller;
    private array $grants = [];
    private LanguageCatalog $languages;
    private SettingManager $settings;
    private NativeBoReferences $nativeReferences;

    protected function setUp(): void
    {
        $this->connection = DatabaseFixture::connect();
        DatabaseFixture::migrate($this->connection);
        $this->repository = new MenuRepository($this->connection);
        [$languages, $this->settings, $this->languageDb] = $this->services();
        $languages->initializePrimary('fr');
        $this->languages = $languages;
        $languages->update('en', false, true);
        $gate = $this->createStub(BoAccessGate::class);
        $gate->method('check')->willReturnCallback(fn (Request $request, string $resource, string $action) =>
            $resource === 'menus' && in_array($action, $this->grants, true)
                ? new BoAccessDecision(200, 1, 'ROLE_DEV') : new BoAccessDecision(403));
        $provider = new class implements NavigationDefinitionProvider {
            public function definitions(): iterable
            {
                yield new NavigationPlacement('front', 'main', 'bo.menus.main');
                yield new NavigationRoute('front', 'project.home', 'front.project.home');
            }
        };
        $catalogue = new NavigationCatalogue([$provider, new NativeShellNavigationProvider([
            'SettingsBundle' => 'SymSvel\\Module\\Settings\\SettingsBundle',
        ])]);
        $this->placements = new PlacementRepository($this->connection, $catalogue);
        $slots = new NativeMenuSlots('https://app.example.test', 'https://front.example.test');
        $native = new NativeMenuStore($this->connection, $this->repository, $this->placements, $slots);
        $this->nativeReferences = new NativeBoReferences(new PermissionCatalog([new class implements PermissionProviderInterface {
            public function permissions(): iterable {
                yield new PermissionDefinition('settings','list','Settings');
                yield new PermissionDefinition('future_module','list','Future');
                yield new PermissionDefinition('technical_only','list','Technical',true);
            }
        }]));
        $this->controller = new BoMenusController($gate, $catalogue, $languages, $slots, $native, $this->nativeReferences, $this->settings);
    }

    protected function tearDown(): void
    {
        if (isset($this->languageDb)) $this->languageDb->close();
        if (isset($this->connection)) DatabaseFixture::close($this->connection);
    }

    public function testIndependentPermissionsAndDeclaredReferences(): void
    {
        $item = ['id'=>1,'parent'=>null,'position'=>0,'kind'=>'route','target'=>'missing.route','labels'=>[]];
        $body = ['generation'=>0,'placementGeneration'=>0,'enabled'=>true,'items'=>[$item]];
        self::assertSame(403,$this->controller->index(Request::create('/'))->getStatusCode());
        self::assertSame(403,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
        $this->grants = ['edit','list'];
        self::assertSame([],json_decode($this->controller->index(Request::create('/'))->getContent(),true)['data']);
        self::assertSame(400,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
        $body['items'][0]['target'] = 'project.home';
        $body['items'][0]['labels'] = ['de'=>'Start'];
        self::assertSame(400,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
        $body['items'][0]['labels'] = ['en'=>'Home'];
        self::assertSame(200,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
        self::assertSame(409,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
        $this->grants = ['assign'];
        self::assertSame(403,$this->controller->nativeDetail(Request::create('/'),'front','shell.main')->getStatusCode());
        self::assertSame(403,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
    }

    public function testExistingUnavailableReferenceCanBeReorderedWithoutReintroducingIt(): void
    {
        $id = $this->repository->create('front','shell.main');
        $item = ['id'=>1,'parent'=>null,'position'=>0,'kind'=>'route','target'=>'removed.route','labels'=>['de'=>'Alt']];
        $this->repository->replaceTree($id,0,[$item]);
        $this->placements->assign('front','shell.main',$id,0);
        $this->grants = ['edit'];
        $item['position'] = 1;
        $body = ['generation'=>1,'placementGeneration'=>1,'enabled'=>true,'items'=>[$item]];
        self::assertSame(200,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
        $body['generation'] = $body['placementGeneration'] = 2;
        $body['items'][0]['id'] = 2;
        self::assertSame(400,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
        self::assertSame(1,$this->repository->find($id)['items'][0]['id']);
    }

    public function testGenericAdministrationRoutesAreGone(): void
    {
        $routes = [];
        foreach ((new \ReflectionClass(BoMenusController::class))->getMethods() as $method) {
            foreach ($method->getAttributes(\Symfony\Component\Routing\Attribute\Route::class) as $attribute) {
                $routes[] = $attribute->getArguments()['name'] ?? null;
            }
        }
        sort($routes);
        self::assertSame(['languages','list','native_definitions','native_detail','native_save'],$routes);
    }

    public function testNativeDefinitionsAndActivationRequireIndependentPermissions(): void
    {
        $request = Request::create('/');
        self::assertSame(403,$this->controller->nativeDefinitions($request)->getStatusCode());
        $this->grants = ['list'];
        $definitions = json_decode($this->controller->nativeDefinitions($request)->getContent(),true)['data'];
        self::assertCount(6,$definitions['placements']);
        self::assertFalse($definitions['multilingual']);
        $this->settings->set('languages.multilingual','1');
        $this->settings->flush();
        self::assertTrue(json_decode($this->controller->nativeDefinitions($request)->getContent(),true)['data']['multilingual']);
        self::assertFalse($definitions['canEdit']);
        self::assertFalse($definitions['canToggle']);
        self::assertSame(404,$this->controller->nativeDetail($request,'bo','shell.topbar')->getStatusCode());
        self::assertSame(404,$this->controller->nativeDetail($request,'front','custom')->getStatusCode());
        $item = ['id'=>1,'parent'=>null,'position'=>0,'kind'=>'group','target'=>null,'labels'=>['en'=>'Help']];
        $body = ['generation'=>0,'placementGeneration'=>0,'enabled'=>true,'items'=>[$item]];
        self::assertSame(403,$this->controller->nativeSave(self::request($body),'app','shell.main')->getStatusCode());
        $this->grants = ['list','edit'];
        self::assertSame(403,$this->controller->nativeSave(self::request($body),'app','shell.main')->getStatusCode());
        $body['enabled'] = false;
        self::assertSame(200,$this->controller->nativeSave(self::request($body),'app','shell.main')->getStatusCode());
        $this->grants = ['list','edit','assign'];
        $body['generation'] = $body['placementGeneration'] = 1;
        $body['enabled'] = true;
        self::assertSame(200,$this->controller->nativeSave(self::request($body),'app','shell.main')->getStatusCode());
        self::assertSame(409,$this->controller->nativeSave(self::request($body),'app','shell.main')->getStatusCode());
        $detail = json_decode($this->controller->nativeDetail($request,'app','shell.main')->getContent(),true)['data'];
        self::assertTrue($detail['enabled']);
        self::assertSame([$item],$detail['items']);
    }

    public function testNativeBoOnlyAcceptsNativeRoutesGroupsAndSeparators(): void
    {
        $this->grants = ['list','edit'];
        $item = ['id'=>1,'parent'=>null,'position'=>0,'kind'=>'route','target'=>'native.settings','labels'=>[]];
        $body = ['generation'=>0,'placementGeneration'=>0,'enabled'=>true,'items'=>[$item]];
        $invalid = [
            array_replace($item,['kind'=>'external','target'=>'https://example.test','labels'=>['en'=>'External']]),
            array_replace($item,['kind'=>'page','target'=>str_repeat('a',32)]),
            array_replace($item,['target'=>'native.unknown']),
            array_replace($item,['labels'=>['en'=>'Renamed']]),
        ];
        foreach ($invalid as $entry) {
            self::assertSame(400,$this->controller->nativeSave(self::request(array_replace($body,['items'=>[$entry]])),'bo','shell.sidebar')->getStatusCode());
        }
        self::assertSame(200,$this->controller->nativeSave(self::request($body),'bo','shell.sidebar')->getStatusCode());
        $body['generation'] = $body['placementGeneration'] = 1;
        foreach ([[],[$item,array_replace($item,['id'=>2,'position'=>1])]] as $items) {
            self::assertSame(400,$this->controller->nativeSave(self::request(array_replace($body,['items'=>$items])),'bo','shell.sidebar')->getStatusCode());
        }
        self::assertSame(400,$this->controller->nativeSave(self::request(array_replace($body,['enabled'=>false])),'bo','shell.sidebar')->getStatusCode());
        $body['items'] = [array_replace($item,['parent'=>2]), ['id'=>2,'parent'=>null,'position'=>0,'kind'=>'group','target'=>null,'labels'=>['en'=>'Management']]];
        self::assertSame(200,$this->controller->nativeSave(self::request($body),'bo','shell.sidebar')->getStatusCode());
    }

    public function testNativeGroupsAreRootOnlyAndOnlyGroupsAcceptChildren(): void
    {
        $this->grants = ['list','edit'];
        $group = ['id'=>1,'parent'=>null,'position'=>0,'kind'=>'group','target'=>null,'labels'=>['fr'=>'Groupe']];
        $route = ['id'=>2,'parent'=>1,'position'=>0,'kind'=>'route','target'=>'project.home','labels'=>[]];
        $separator = ['id'=>3,'parent'=>2,'position'=>0,'kind'=>'separator','target'=>null,'labels'=>[]];
        $body = ['generation'=>0,'placementGeneration'=>0,'enabled'=>true,'items'=>[$group,$route,$separator]];
        self::assertSame(400,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
        $body['items'][2] = array_replace($group,['id'=>3,'parent'=>1,'position'=>1]);
        self::assertSame(400,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
        $body['items'][2] = array_replace($separator,['parent'=>1,'position'=>1]);
        self::assertSame(200,$this->controller->nativeSave(self::request($body),'front','shell.main')->getStatusCode());
    }

    public function testNewBoPermissionIdentityCanBePositionedWithoutCentralRouteDeclaration(): void
    {
        $this->grants = ['list','edit'];
        $definitions = json_decode($this->controller->nativeDefinitions(Request::create('/'))->getContent(),true)['data'];
        self::assertContains('native.future_module',$definitions['boReferences']);
        self::assertNotContains('native.technical_only',$definitions['boReferences']);
        $item = ['id'=>1,'parent'=>null,'position'=>0,'kind'=>'route','target'=>'native.future_module','labels'=>[]];
        $body = ['generation'=>0,'placementGeneration'=>0,'enabled'=>true,'items'=>[$item]];
        foreach (['native.technical_only','native.absent'] as $target) {
            self::assertSame(400,$this->controller->nativeSave(self::request(array_replace($body,['items'=>[array_replace($item,['target'=>$target])]])),'bo','shell.sidebar')->getStatusCode());
        }
        self::assertSame(200,$this->controller->nativeSave(self::request($body),'bo','shell.sidebar')->getStatusCode());
        self::assertSame([$item],json_decode($this->controller->nativeDetail(Request::create('/'),'bo','shell.sidebar')->getContent(),true)['data']['items']);
    }

    public function testNativeFrontReordersExistingContentButDoesNotInventReferences(): void
    {
        $this->grants = ['list','edit'];
        $item = ['id'=>1,'parent'=>null,'position'=>0,'kind'=>'page','target'=>str_repeat('a',32),'labels'=>[]];
        $body = ['generation'=>0,'placementGeneration'=>0,'enabled'=>true,'items'=>[$item]];
        self::assertSame(400,$this->controller->nativeSave(self::request($body),'front','shell.footer')->getStatusCode());
        $id = $this->repository->create('front','shell.footer');
        $this->repository->replaceTree($id,0,[$item]);
        $this->placements->assign('front','shell.footer',$id,0);
        $body['generation'] = $body['placementGeneration'] = 1;
        $body['items'][0]['position'] = 2;
        self::assertSame(200,$this->controller->nativeSave(self::request($body),'front','shell.footer')->getStatusCode());
        $body['generation'] = $body['placementGeneration'] = 2;
        self::assertSame(400,$this->controller->nativeSave(self::request(array_replace($body,['items'=>[]])),'front','shell.footer')->getStatusCode());
        $body['items'][0]['target'] = str_repeat('b',32);
        self::assertSame(400,$this->controller->nativeSave(self::request($body),'front','shell.footer')->getStatusCode());
    }

    public function testPublicResolutionHidesPrivateRoutesAndOrphanPages(): void
    {
        $provider = new class implements NavigationDefinitionProvider {
            public function definitions(): iterable
            {
                yield new NavigationPlacement('front', 'main', 'bo.menus.main');
                yield new NavigationRoute('front', 'project.home', 'front.project.home', '/');
                yield new NavigationRoute('front', 'project.private', 'front.project.private');
                yield new NavigationRoute('app', 'project.other', 'app.project.other', '/other');
                yield new NavigationBlock('front', 'project.block', 'front.project.block', [
                    ['id'=>1,'parent'=>null,'position'=>0,'kind'=>'route','target'=>'project.home','labelKey'=>null],
                    ['id'=>2,'parent'=>null,'position'=>1,'kind'=>'route','target'=>'project.private','labelKey'=>null],
                ]);
            }
        };
        $catalogue = new NavigationCatalogue([$provider]);
        $placements = new PlacementRepository($this->connection, $catalogue);
        $menu = $this->repository->create('front', 'public');
        $page = str_repeat('a',32);
        $missing = str_repeat('b',32);
        $items = [];
        foreach ([['route','project.private'],['route','project.home'],['module','project.block'],['page',$page],['page',$missing],['route','project.other'],['external','https://example.com']] as $i => [$kind,$target]) {
            $items[] = ['id'=>$i+1,'parent'=>null,'position'=>$i,'kind'=>$kind,'target'=>$target,'labels'=>$kind==='external'?['en'=>'External']:[]];
        }
        $this->repository->replaceTree($menu,0,$items);
        $links = new class($page) implements PublicPageLinks {
            public function __construct(private string $id) {}
            public function resolve(string $scope, string $locale, array $ids): array
            {
                return [$this->id=>['title'=>'Aide publiée','slug'=>'aide']];
            }
        };
        $resolver = new PublicMenuResolver($catalogue,$placements,$this->repository,new MenuProjection($catalogue),$links,$this->languages);
        $controller = new PublicMenusController($resolver);
        self::assertSame([], $resolver->resolve('front','fr','main'));
        $placements->assign('front','main',$menu,0);
        $response = $controller->placement('front','fr','main');
        self::assertSame(200,$response->getStatusCode());
        self::assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $data = json_decode($response->getContent(),true)['data'];
        self::assertSame([2,3,4,7],array_column($data,'id'));
        self::assertSame('/', $data[0]['href']);
        self::assertSame([1],array_column($data[1]['block'],'id'));
        self::assertSame('/pages/fr/aide',$data[2]['href']);
        self::assertSame('Aide publiée',$data[2]['label']);
        self::assertSame('External',$data[3]['label']);
        self::assertStringNotContainsString($missing,$response->getContent());
        self::assertSame(404,$controller->placement('front','en','main')->getStatusCode());
        self::assertSame(404,$controller->placement('app','fr','main')->getStatusCode());
        $without = new PublicMenuResolver($catalogue,$placements,$this->repository,new MenuProjection($catalogue),new ContentsPageLinks(),$this->languages);
        self::assertSame([2,3,7],array_column($without->resolve('front','fr','main'),'id'));
        self::assertCount(7,$this->repository->find($menu)['items']);
    }

    public function testAuthenticatedNavigationUsesIdentityAndNativePermissionsWithoutMenusManagementGrant(): void
    {
        $contract = getenv('SYMSVEL_AUTH_CONTRACT_DIR');
        if (!interface_exists(\SymSvel\Module\Auth\Identity\RequestPrincipalResolver::class) && is_string($contract) && $contract !== '') {
            require_once $contract.'/Token/TokenSubject.php';
            require_once $contract.'/Identity/RequestPrincipalResolver.php';
        }
        if (!interface_exists(\SymSvel\Module\Auth\Identity\RequestPrincipalResolver::class)) {
            self::markTestSkipped('Auth request contract is not installed.');
        }
        $provider = new class implements NavigationDefinitionProvider {
            public function definitions(): iterable
            {
                yield new NavigationPlacement('bo','sidebar','bo.menus.sidebar');
                yield new NavigationPlacement('bo','shell.sidebar','bo.menus.sidebar');
                yield new NavigationPlacement('app','sidebar','bo.menus.sidebar');
                yield new NavigationRoute('bo','project.allowed','bo.project.allowed',authenticatedPath:'/allowed',boResource:'project',boAction:'list');
                yield new NavigationRoute('bo','project.denied','bo.project.denied',authenticatedPath:'/denied',boResource:'project',boAction:'edit');
                yield new NavigationRoute('app','project.account','app.project.account',authenticatedPath:'/account');
                yield new NavigationRoute('app','project.public','app.project.public','/public');
                yield new NavigationRoute('app','project.undeclared','app.project.undeclared');
                yield new NavigationBlock('bo','project.block','bo.project.block',[
                    ['id'=>1,'parent'=>null,'position'=>0,'kind'=>'route','target'=>'project.allowed','labelKey'=>null],
                    ['id'=>2,'parent'=>null,'position'=>1,'kind'=>'route','target'=>'project.denied','labelKey'=>null],
                ]);
            }
        };
        $catalogue = new NavigationCatalogue([$provider]);
        $placements = new PlacementRepository($this->connection,$catalogue);
        $gate = $this->createStub(BoAccessGate::class);
        $gate->method('check')->willReturnCallback(static fn (Request $request,string $resource,string $action) =>
            in_array($resource,['project','future_module'],true) && $action==='list' ? new BoAccessDecision(200,7,'ROLE_ADMIN') : new BoAccessDecision(403));
        $identity = new class implements \SymSvel\Module\Auth\Identity\RequestPrincipalResolver {
            public function resolveRequest(Request $request,string $context,\DateTimeImmutable $now): ?\SymSvel\Module\Auth\Token\TokenSubject
            {
                return $request->headers->get('X-Test-Context') === $context
                    ? new \SymSvel\Module\Auth\Token\TokenSubject($context,7) : null;
            }
        };
        $presentation = new \SymSvel\Module\Menus\Navigation\ResolvedMenuPresentation($catalogue,new MenuProjection($catalogue),new ContentsPageLinks());
        $resolver = new \SymSvel\Module\Menus\Navigation\AuthenticatedMenuResolver($catalogue,$placements,$this->repository,$presentation,$this->languages,$gate,$this->nativeReferences);
        $api = new \SymSvel\Module\Menus\Controller\AuthenticatedMenusController($resolver,$identity);
        $request = Request::create('/');
        self::assertSame(401,$api->bo($request,'fr','sidebar')->getStatusCode());
        $request->headers->set('X-Test-Context','bo');
        self::assertSame(401,$api->app($request,'fr','sidebar')->getStatusCode());
        self::assertSame(['configured'=>false,'items'=>[]],json_decode($api->bo($request,'fr','sidebar')->getContent(),true)['data']);
        $id = $this->repository->create('bo','runtime');
        $items = [];
        foreach ([['route','project.allowed'],['route','project.denied'],['module','project.block'],['page',str_repeat('a',32)]] as $i => [$kind,$target]) {
            $items[] = ['id'=>$i+1,'parent'=>null,'position'=>$i,'kind'=>$kind,'target'=>$target,'labels'=>[]];
        }
        $this->repository->replaceTree($id,0,$items);
        $placements->assign('bo','sidebar',$id,0);
        $response = $api->bo($request,'fr','sidebar');
        self::assertSame(200,$response->getStatusCode());
        self::assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        $data = json_decode($response->getContent(),true)['data'];
        self::assertTrue($data['configured']);
        self::assertSame([1,3],array_column($data['items'],'id'));
        self::assertSame(['/allowed'],array_column($data['items'][1]['block'],'href'));
        self::assertStringNotContainsString('project.denied',$response->getContent());
        $native = $this->repository->create('bo','shell.sidebar');
        $nativeItems = [];
        foreach (['native.future_module','native.settings','native.technical_only','native.absent'] as $i=>$target) {
            $nativeItems[] = ['id'=>$i+1,'parent'=>null,'position'=>$i,'kind'=>'route','target'=>$target,'labels'=>[]];
        }
        $this->repository->replaceTree($native,0,$nativeItems);
        $placements->assign('bo','shell.sidebar',$native,0);
        $response = $api->bo($request,'fr','shell.sidebar');
        self::assertSame(200,$response->getStatusCode());
        $nativeData = json_decode($response->getContent(),true)['data']['items'];
        self::assertSame(['native.future_module'],array_column($nativeData,'nativeKey'));
        self::assertNull($nativeData[0]['href']);
        self::assertStringNotContainsString('native.settings',$response->getContent());
        $app = $this->repository->create('app','runtime');
        $items = [];
        foreach (['project.account','project.public','project.undeclared'] as $i=>$target) {
            $items[] = ['id'=>$i+1,'parent'=>null,'position'=>$i,'kind'=>'route','target'=>$target,'labels'=>[]];
        }
        $this->repository->replaceTree($app,0,$items);
        $placements->assign('app','sidebar',$app,0);
        $request->headers->set('X-Test-Context','app');
        self::assertSame(401,$api->bo($request,'fr','sidebar')->getStatusCode());
        self::assertSame(['/account','/public'],array_column(json_decode($api->app($request,'fr','sidebar')->getContent(),true)['data']['items'],'href'));
        $public = new PublicMenuResolver($catalogue,$placements,$this->repository,new MenuProjection($catalogue),new ContentsPageLinks(),$this->languages);
        self::assertSame(['/public'],array_column($public->resolve('app','fr','sidebar'),'href'));
        $nativeSlots = new NativeMenuSlots('https://app.example.test');
        $fixed = new \SymSvel\Module\Menus\Navigation\AuthenticatedMenuResolver($catalogue,$placements,$this->repository,$presentation,$this->languages,$gate,$this->nativeReferences,$nativeSlots);
        self::assertNull($fixed->resolve($request,new \SymSvel\Module\Auth\Token\TokenSubject('app',7),'fr','shell.topbar'));
        $fixedPublic = new PublicMenuResolver($catalogue,$placements,$this->repository,new MenuProjection($catalogue),new ContentsPageLinks(),$this->languages,$nativeSlots);
        self::assertNull($fixedPublic->resolve('front','fr','shell.main'));
        self::assertNull($fixedPublic->resolve('app','fr','shell.topbar'));
        $without = new \SymSvel\Module\Menus\Controller\AuthenticatedMenusController($resolver);
        self::assertSame(503,$without->app($request,'fr','sidebar')->getStatusCode());
    }

    private static function request(array $data): Request
    {
        return Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR));
    }

    /** @return array{LanguageCatalog, SettingManager, Connection} */
    private function services(): array
    {
        if (!extension_loaded('pdo_sqlite')) self::markTestSkipped('pdo_sqlite required.');
        $config = ORMSetup::createAttributeMetadataConfiguration(
            paths: [dirname((new \ReflectionClass(Setting::class))->getFileName())],
            isDevMode: true,
        );
        $config->enableNativeLazyObjects(true);
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $em = new EntityManager($connection, $config);
        (new SchemaTool($em))->createSchema([$em->getClassMetadata(Setting::class)]);

        $schema = new Schema();
        $table = $schema->createTable('symsvel_languages');
        $table->addColumn('iso_code', 'string', ['length' => 20]);
        $table->addColumn('name', 'string', ['length' => 150]);
        $table->addColumn('active', 'boolean', ['default' => false]);
        $table->addColumn('pre_open', 'boolean', ['default' => false]);
        $table->setPrimaryKey(['iso_code']);
        foreach ($schema->toSql($connection->getDatabasePlatform()) as $sql) {
            $connection->executeStatement($sql);
        }
        foreach (['de' => 'Deutsch', 'en' => 'English', 'fr' => 'français'] as $code => $name) {
            $connection->insert('symsvel_languages', [
                'iso_code' => $code, 'name' => $name, 'active' => false, 'pre_open' => false,
            ]);
        }

        $doctrineRegistry = $this->createMock(ManagerRegistry::class);
        $doctrineRegistry->method('getManagerForClass')->with(Setting::class)->willReturn($em);
        $registry = new SettingRegistry([]);
        $registry->registerOwned(new LanguagesSettingDefinitionProvider(), 'languages', new SettingKeyQualifier());
        $settings = new SettingManager($registry, new SettingRepository($doctrineRegistry), $em,
            new SettingSecretCipher('test-secret'));
        return [new LanguageCatalog($connection, $settings), $settings, $connection];
    }


}
