<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Integration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use SymSvel\Module\Menus\Declaration\NativeMenuSlots;
use SymSvel\Module\Menus\Declaration\NativeShellNavigationProvider;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Navigation\EditorialMenuMembership;
use SymSvel\Module\Menus\Navigation\EditorialMenuEligibility;
use SymSvel\Module\Menus\Navigation\ContentsMenuEligibility;
use SymSvel\Module\Menus\Persistence\NativeMenuStore;
use SymSvel\Module\Menus\Persistence\MenuRepository;
use SymSvel\Module\Menus\Persistence\PlacementRepository;
use SymSvel\Module\Menus\Controller\ContentMenuController;
use SymSvel\Module\Acls\Access\BoAccessGate;
use SymSvel\Module\Acls\Access\BoAccessDecision;
use Symfony\Component\HttpFoundation\Request;

final class EditorialMenuMembershipTest extends TestCase
{
    private const ID='aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private Connection $db;
    private NativeMenuStore $store;
    private EditorialMenuMembership $service;
    private array $grants=[];
    private EditorialMenuEligibility $eligibility;
    protected function setUp(): void
    {
        $this->db=DatabaseFixture::connect();
        DatabaseFixture::migrate($this->db);
        $slots=new NativeMenuSlots('https://app.example.test','https://front.example.test');
        $this->store=new NativeMenuStore($this->db,new MenuRepository($this->db),new PlacementRepository($this->db,new NavigationCatalogue([new NativeShellNavigationProvider([])])),$slots);
        $eligibility=new class implements EditorialMenuEligibility {
            public bool $attached = false;
            public function scopes(string $id): ?array { return $id===EditorialMenuMembershipTest::identity()?['app'=>!$this->attached,'front'=>false]:null; }
        };
        $this->eligibility=$eligibility;
        $this->service=new EditorialMenuMembership($this->db,$slots,$this->store,$eligibility);
    }
    public static function identity(): string {return self::ID;}
    protected function tearDown(): void {DatabaseFixture::close($this->db);}
    private static function selection(array $rows,array $keys): array
    {
        return array_map(static fn(array $r)=>[
            'scope'=>$r['scope'],'key'=>$r['key'],'selected'=>in_array($r['scope'].':'.$r['key'],$keys,true),
            'generation'=>$r['generation'],'placementGeneration'=>$r['placementGeneration'],
        ],$rows);
    }
    public function testMembershipRetainsDisabledSlotsAndPositionsAndDoesNotDuplicate(): void
    {
        $initial=$this->service->read(self::ID);
        self::assertCount(5,$initial);
        self::assertSame(0,(int)$this->db->fetchOne('SELECT COUNT(*) FROM symsvel_menus'));
        $selected=self::selection($initial,['app:shell.main','app:shell.footer']);
        $saved=$this->service->replace(self::ID,$selected);
        $main=$this->store->find('app','shell.main');
        self::assertFalse($main['enabled']);
        self::assertSame(self::ID,$main['items'][0]['target']);
        self::assertSame($saved,$this->service->replace(self::ID,self::selection($saved,['app:shell.main','app:shell.footer'])));
        $items=$main['items'];
        $items[0]['position']=4;
        $items[]=['id'=>2,'parent'=>1,'position'=>0,'kind'=>'group','target'=>null,'labels'=>['en'=>'Child']];
        $this->store->save('app','shell.main',1,1,false,$items);
        $current=$this->service->read(self::ID);
        $this->service->replace(self::ID,self::selection($current,['app:shell.main']));
        self::assertSame($items,$this->store->find('app','shell.main')['items']);
        $this->service->replace(self::ID,self::selection($this->service->read(self::ID),[]));
        $remaining=$this->store->find('app','shell.main')['items'];
        self::assertSame([2],array_column($remaining,'id'));
        self::assertNull($remaining[0]['parent']);
        self::assertSame(0,$remaining[0]['position']);
    }
    public function testAtomicRejectionOfStaleOrIneligibleSelection(): void
    {
        $initial=$this->service->read(self::ID);
        try {
            $this->service->replace(self::ID,self::selection($initial,['app:shell.main','front:shell.footer']));
            self::fail('Ineligible scope accepted.');
        } catch (\InvalidArgumentException) {}
        self::assertSame($initial,$this->service->read(self::ID));
        self::assertSame(0,(int)$this->db->fetchOne('SELECT COUNT(*) FROM symsvel_menus'));
        $this->store->save('app','shell.footer',0,0,false,[]);
        try {
            $this->service->replace(self::ID,self::selection($initial,['app:shell.main']));
            self::fail('Stale selection accepted.');
        } catch (\DomainException) {}
        self::assertSame([],$this->store->find('app','shell.main')['items']);
        self::assertNull($this->service->read(str_repeat('b',32)));
        self::assertNull((new ContentsMenuEligibility())->scopes(self::ID));
    }
    public function testAttachedArticleRetainsExistingPositionsButCannotAddLinks(): void
    {
        $saved=$this->service->replace(self::ID,self::selection($this->service->read(self::ID),['app:shell.main']));
        $tree=$this->store->find('app','shell.main');
        $this->eligibility->attached=true;
        $attached=$this->service->read(self::ID);
        foreach ($attached as $row) self::assertFalse($row['eligible']);
        self::assertSame($attached,$this->service->replace(self::ID,self::selection($attached,['app:shell.main'])));
        self::assertSame($tree,$this->store->find('app','shell.main'));
        try {
            $this->service->replace(self::ID,self::selection($attached,['app:shell.main','app:shell.footer']));
            self::fail('New attached article membership accepted.');
        } catch (\InvalidArgumentException) {}
        self::assertSame($tree,$this->store->find('app','shell.main'));
        $removed=$this->service->replace(self::ID,self::selection($attached,[]));
        self::assertSame([],$this->store->find('app','shell.main')['items']);
        $this->eligibility->attached=false;
        $restored=$this->service->replace(self::ID,self::selection($this->service->read(self::ID),['app:shell.footer']));
        self::assertCount(1,array_filter($restored,static fn(array $row):bool=>$row['selected']));
    }

    public function testBothModulePermissionsRequired(): void
    {
        $gate=$this->createStub(BoAccessGate::class);
        $gate->method('check')->willReturnCallback(fn(Request $r,string $resource,string $action)=>in_array($resource.':'.$action,$this->grants,true)?new BoAccessDecision(200,1,'ROLE_DEV'):new BoAccessDecision(403));
        $controller=new ContentMenuController($gate,$this->service);
        $this->grants=['menus:list'];
        self::assertSame(403,$controller->read(Request::create('/'),self::ID)->getStatusCode());
        $this->grants[]='contents:list';
        self::assertSame(200,$controller->read(Request::create('/'),self::ID)->getStatusCode());
        $body=['selection'=>self::selection($this->service->read(self::ID),['app:shell.main'])];
        $request=Request::create('/','PUT',[],[],[],['CONTENT_TYPE'=>'application/json'],json_encode($body,JSON_THROW_ON_ERROR));
        $this->grants[]='contents:edit';
        self::assertSame(403,$controller->replace($request,self::ID)->getStatusCode());
        $this->grants[]='menus:edit';
        self::assertSame(200,$controller->replace($request,self::ID)->getStatusCode());
    }
}
