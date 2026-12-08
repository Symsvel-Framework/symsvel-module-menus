<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

use Doctrine\DBAL\Connection;
use SymSvel\Module\Menus\Declaration\NativeMenuSlots;
use SymSvel\Module\Menus\Persistence\NativeMenuStore;

/** Menus owns memberships and tree positions; Contents owns existence, eligibility and publication. */
final readonly class EditorialMenuMembership
{
    public function __construct(
        private Connection $connection,
        private NativeMenuSlots $slots,
        private NativeMenuStore $store,
        private EditorialMenuEligibility $eligibility,
    ) {}

    /** Read does not initialize slots. Disabled App slots remain selectable. */
    public function read(string $id): ?array
    {
        if (!preg_match('/\A[0-9a-f]{32}\z/D',$id)) throw new \InvalidArgumentException();
        $eligible = $this->eligibility->scopes($id);
        if ($eligible === null) return null;
        $result = [];
        foreach ($this->slots->available() as $scope => $keys) {
            if ($scope === 'bo') continue;
            foreach ($keys as $key) {
                $detail = $this->store->find($scope,$key);
                if ($detail === null) throw new \LogicException('Missing native menu.');
                $result[] = [
                    'scope'=>$scope,'key'=>$key,'enabled'=>$detail['enabled'],
                    'eligible'=>($eligible[$scope] ?? false) === true,
                    'selected'=>self::selected($detail['items'],$id),
                    'generation'=>$detail['generation'],'placementGeneration'=>$detail['placementGeneration'],
                ];
            }
        }
        return $result;
    }

    /** All changed placements commit together, with the same CAS as the native tree editor. */
    public function replace(string $id,array $selection): ?array
    {
        return $this->connection->transactional(function () use ($id,$selection): ?array {
            $current = $this->read($id);
            if ($current === null) return null;
            if (!array_is_list($selection) || count($selection) !== count($current)) throw new \InvalidArgumentException();
            $desired = [];
            foreach ($selection as $row) {
                if (!is_array($row) || count($row)!==5
                    || !is_string($row['scope'] ?? null) || !is_string($row['key'] ?? null)
                    || !is_bool($row['selected'] ?? null) || !is_int($row['generation'] ?? null)
                    || !is_int($row['placementGeneration'] ?? null)) throw new \InvalidArgumentException();
                $key = $row['scope'].':'.$row['key'];
                if (isset($desired[$key])) throw new \InvalidArgumentException();
                $desired[$key] = $row;
            }
            foreach ($current as $row) {
                $next = $desired[$row['scope'].':'.$row['key']] ?? null;
                if ($next === null) throw new \InvalidArgumentException();
                if ($next['generation'] !== $row['generation'] || $next['placementGeneration'] !== $row['placementGeneration']) {
                    throw new \DomainException('menus.generation.conflict');
                }
                if ($next['selected'] === $row['selected']) continue;
                if ($next['selected'] && !$row['eligible']) throw new \InvalidArgumentException();
                $detail = $this->store->find($row['scope'],$row['key']);
                if ($detail === null || $detail['generation'] !== $row['generation'] || $detail['placementGeneration'] !== $row['placementGeneration']) {
                    throw new \DomainException('menus.generation.conflict');
                }
                $items = self::change($detail['items'],$id,$next['selected']);
                $this->store->save($row['scope'],$row['key'],$row['generation'],$row['placementGeneration'],$row['enabled'],$items);
            }
            return $this->read($id);
        });
    }

    private static function selected(array $items,string $id): bool
    {
        foreach ($items as $item) if ($item['kind']==='page' && $item['target']===$id) return true;
        return false;
    }

    /** Append at root or remove only matching links, promoting their children in place. */
    private static function change(array $items,string $id,bool $selected): array
    {
        if ($selected) {
            $used = array_fill_keys(array_column($items,'id'),true);
            $nextId = 1;
            while (isset($used[$nextId])) ++$nextId;
            $position = 0;
            foreach ($items as $item) if ($item['parent']===null) $position=max($position,$item['position']+1);
            $items[] = ['id'=>$nextId,'parent'=>null,'position'=>$position,'kind'=>'page','target'=>$id,'labels'=>[]];
            return $items;
        }
        $removed = [];
        foreach ($items as $item) if ($item['kind']==='page' && $item['target']===$id) $removed[$item['id']]=$item['parent'];
        $result = $positions = [];
        foreach (MenuTree::ordered($items) as $item) {
            if (array_key_exists($item['id'],$removed)) continue;
            $parent = $item['parent'];
            while ($parent!==null && array_key_exists($parent,$removed)) $parent=$removed[$parent];
            $index = $parent ?? 0;
            $item['parent']=$parent;
            $item['position']=$positions[$index] ?? 0;
            $positions[$index]=$item['position']+1;
            $result[]=$item;
        }
        return $result;
    }
}
