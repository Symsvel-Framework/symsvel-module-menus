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
use SymSvel\Module\Menus\Declaration\NavigationDefinitionProvider;
use SymSvel\Module\Menus\Declaration\NavigationPlacement;
use SymSvel\Module\Menus\Declaration\NavigationRoute;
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

    protected function setUp(): void
    {
        $this->connection = DatabaseFixture::connect();
        DatabaseFixture::migrate($this->connection);
        $this->repository = new MenuRepository($this->connection);
        [$languages, , $this->languageDb] = $this->services();
        $languages->initializePrimary('fr');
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
        $catalogue = new NavigationCatalogue([$provider]);
        $this->placements = new PlacementRepository($this->connection, $catalogue);
        $this->controller = new BoMenusController($gate, $this->repository, $catalogue, $this->placements, $languages);
    }

    protected function tearDown(): void
    {
        if (isset($this->languageDb)) $this->languageDb->close();
        if (isset($this->connection)) DatabaseFixture::close($this->connection);
    }

    public function testIndependentPermissionsAndDeclaredReferences(): void
    {
        $request = self::request(['scope' => 'front', 'key' => 'resources']);
        self::assertSame(403, $this->controller->create($request)->getStatusCode());
        $this->grants = ['edit', 'list'];
        $created = $this->controller->create($request);
        self::assertSame(201, $created->getStatusCode());
        $id = json_decode($created->getContent(), true)['data']['id'];
        $item = ['id' => 1, 'parent' => null, 'position' => 0, 'kind' => 'route', 'target' => 'missing.route', 'labels' => []];
        self::assertSame(400, $this->controller->replaceTree(self::request(['generation' => 0, 'items' => [$item]]), $id)->getStatusCode());
        $item['target'] = 'project.home';
        $item['labels'] = ['de' => 'Start'];
        self::assertSame(400, $this->controller->replaceTree(self::request(['generation' => 0, 'items' => [$item]]), $id)->getStatusCode());
        $item['labels'] = ['en' => 'Home'];
        $save = self::request(['generation' => 0, 'items' => [$item]]);
        self::assertSame(200, $this->controller->replaceTree($save, $id)->getStatusCode());
        self::assertSame(409, $this->controller->replaceTree($save, $id)->getStatusCode());
        $assign = self::request(['generation' => 0, 'menu_id' => $id]);
        self::assertSame(403, $this->controller->assign($assign, 'front', 'main')->getStatusCode());
        $this->grants = ['assign'];
        self::assertSame(200, $this->controller->assign($assign, 'front', 'main')->getStatusCode());
        self::assertSame(403, $this->controller->detail(Request::create('/'), $id)->getStatusCode());
        self::assertSame($id, $this->placements->find('front', 'main')['menu_id']);
    }

    public function testExistingUnavailableReferenceCanBeReorderedWithoutReintroducingIt(): void
    {
        $id = $this->repository->create('front', 'old');
        $item = ['id' => 1, 'parent' => null, 'position' => 0, 'kind' => 'route', 'target' => 'removed.route', 'labels' => ['de' => 'Alt']];
        $this->repository->replaceTree($id, 0, [$item]);
        $this->grants = ['edit'];
        $item['position'] = 1;
        self::assertSame(200, $this->controller->replaceTree(self::request(['generation' => 1, 'items' => [$item]]), $id)->getStatusCode());
        $item['id'] = 2;
        self::assertSame(400, $this->controller->replaceTree(self::request(['generation' => 2, 'items' => [$item]]), $id)->getStatusCode());
        self::assertSame(1, $this->repository->find($id)['items'][0]['id']);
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
