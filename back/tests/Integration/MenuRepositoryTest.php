<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Integration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use DoctrineMigrations\Version20261207141100;
use DoctrineMigrations\Version20261207141200;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use SymSvel\Module\Menus\Persistence\MenuRepository;

final class MenuRepositoryTest extends TestCase
{
    private Connection $connection;
    private MenuRepository $repository;

    protected function setUp(): void
    {
        $this->connection = DatabaseFixture::connect();
        DatabaseFixture::migrate($this->connection);
        $this->repository = new MenuRepository($this->connection);
    }

    protected function tearDown(): void
    {
        DatabaseFixture::close($this->connection);
    }

    public function testRoundTripAndBlockMove(): void
    {
        $id = $this->repository->create('front', 'main');
        $app = $this->repository->create('app', 'main');
        self::assertSame([], $this->repository->find($id)['items']);
        $group = self::item(1, null, 0, 'group', null, ['fr' => 'Ressources', 'en' => 'Resources']);
        $block = self::item(2, 1, 0, 'module', 'blog.main');
        $page = self::item(3, null, 1, 'page', str_repeat('a', 32));
        self::assertSame(1, $this->repository->replaceTree($id, 0, [$page, $block, $group]));
        $group['labels'] = ['en' => 'Resources', 'fr' => 'Ressources'];
        self::assertSame([$group, $block, $page], $this->repository->find($id)['items']);
        self::assertSame([], $this->repository->find($app)['items']);
        $block['parent'] = null;
        $block['position'] = 2;
        self::assertSame(2, $this->repository->replaceTree($id, 1, [$group, $page, $block]));
        self::assertSame([$group, $page, $block], $this->repository->find($id)['items']);
        self::assertSame(3, $this->repository->replaceTree($id, 2, []));
        self::assertSame([], $this->repository->find($id)['items']);
    }

    public function testRejectsStaleWriteAndInvalidTargets(): void
    {
        $id = $this->repository->create('bo', 'sidebar');
        $initial = [self::item(1, null, 0, 'route', 'project.dashboard')];
        $this->repository->replaceTree($id, 0, $initial);
        try {
            $this->repository->replaceTree($id, 0, []);
            self::fail('Expected stale generation rejection');
        } catch (\DomainException $e) {
            self::assertSame('menus.generation.conflict', $e->getMessage());
        }

        foreach ([
            [self::item(1, null, 0, 'external', 'javascript:alert(1)', ['en' => 'Bad'])],
            [self::item(1, null, 0, 'external', 'https://user:pass@example.com', ['en' => 'Bad'])],
            [self::item(1, null, 0, 'module', 'blog.main'), self::item(2, 1, 0, 'route', 'blog.list')],
            [self::item(1, null, 0, 'group', null)],
            [self::item(1, null, 0, 'page', 'not-an-id')],
        ] as $invalid) {
            try {
                $this->repository->replaceTree($id, 1, $invalid);
                self::fail('Expected invalid tree rejection');
            } catch (\InvalidArgumentException) {
                self::assertSame($initial, $this->repository->find($id)['items']);
                self::assertSame(1, $this->repository->find($id)['generation']);
            }
        }
        self::assertSame(2, $this->repository->replaceTree($id, 1, [
            self::item(1, null, 0, 'external', 'https://example.com/help', ['en' => 'Help']),
        ]));
    }

    public function testFailedInsertRestoresPreviousTreeAndGeneration(): void
    {
        $id = $this->repository->create('front', 'footer');
        $initial = [self::item(1, null, 0, 'route', 'project.home')];
        $this->repository->replaceTree($id, 0, $initial);
        // Test-only constraint forces failure after the previous tree was deleted.
        $this->connection->executeStatement('CREATE UNIQUE INDEX test_menu_kind ON symsvel_menu_items (menu_id, kind)');
        try {
            $this->repository->replaceTree($id, 1, [
                self::item(2, null, 0, 'route', 'project.one'),
                self::item(3, null, 1, 'route', 'project.two'),
            ]);
            self::fail('Expected database failure');
        } catch (UniqueConstraintViolationException) {
            self::assertSame($initial, $this->repository->find($id)['items']);
            self::assertSame(1, $this->repository->find($id)['generation']);
        }
    }

    public function testMigrationDownAndUp(): void
    {
        $manager = $this->connection->createSchemaManager();
        $from = $manager->introspectSchema();
        $to = clone $from;
        (new Version20261207141200($this->connection, new NullLogger()))->down($to);
        (new Version20261207141100($this->connection, new NullLogger()))->down($to);
        foreach ($this->connection->getDatabasePlatform()->getAlterSchemaSQL($manager->createComparator()->compareSchemas($from, $to)) as $sql) {
            $this->connection->executeStatement($sql);
        }
        self::assertSame([], $manager->listTableNames());
        DatabaseFixture::migrate($this->connection);
        self::assertNotEmpty($this->repository->create('front', 'main'));
    }

    private static function item(int $id, ?int $parent, int $position, string $kind, ?string $target, array $labels = []): array
    {
        return compact('id', 'parent', 'position', 'kind', 'target', 'labels');
    }
}
