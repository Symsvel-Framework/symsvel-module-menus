export const kinds = ['page','route','module','external','group','separator'] as const;
export type Kind = typeof kinds[number];
export type Item = {id:number; parent:number|null; position:number; kind:Kind; target:string|null; labels:Record<string,string>};

export function ordered(items: readonly Item[]): Item[] {
  const groups = new Map<number|null, Item[]>();
  for (const item of items) {
    const siblings = groups.get(item.parent) ?? [];
    siblings.push(item); groups.set(item.parent, siblings);
  }
  for (const siblings of groups.values()) siblings.sort((a,b) => a.position-b.position || a.id-b.id);
  const stack = [...(groups.get(null) ?? [])].reverse();
  const result:Item[] = []; const visited = new Set<number>();
  while (stack.length) {
    const item = stack.pop()!;
    if (visited.has(item.id)) throw new Error('Invalid tree');
    visited.add(item.id); result.push(item);
    stack.push(...[...(groups.get(item.id) ?? [])].reverse());
  }
  if (result.length !== items.length) throw new Error('Invalid tree');
  return result;
}
export function normalize(items: readonly Item[]): Item[] {
  const positions = new Map<number|null,number>();
  return ordered(items).map(item => {
    const position = positions.get(item.parent) ?? 0;
    positions.set(item.parent,position+1);
    return {...item,position,labels:{...item.labels}};
  });
}
export function descendants(items: readonly Item[], id:number): Set<number> {
  const result = new Set<number>([id]);
  for (const item of ordered(items)) if (item.parent !== null && result.has(item.parent)) result.add(item.id);
  return result;
}
export function parents(items: readonly Item[], id:number): Item[] {
  const excluded = descendants(items,id);
  if(items.find(item=>item.id===id)?.kind==='group')return [];
  return ordered(items).filter(item => !excluded.has(item.id) && item.kind === 'group');
}
export function depth(items: readonly Item[], id:number):number {
  const index = new Map(items.map(item => [item.id,item]));
  let item = index.get(id); let result = 0;
  while (item && item.parent !== null && result < items.length) { result++; item = index.get(item.parent); }
  return result;
}
export function reparent(items: readonly Item[], id:number, parent:number|null):Item[] {
  if (parent !== null && !parents(items,id).some(item => item.id === parent)) return normalize(items);
  const position = items.filter(item => item.parent === parent).length + 1000;
  return normalize(items.map(item => item.id === id ? {...item,parent,position} : item));
}
export function move(items:readonly Item[], id:number, direction:-1|1):Item[] {
  const current = items.find(item => item.id === id);
  if (!current) return normalize(items);
  const siblings = ordered(items).filter(item => item.parent === current.parent);
  const other = siblings[siblings.findIndex(item => item.id === id)+direction];
  if (!other) return normalize(items);
  return normalize(items.map(item => item.id === current.id ? {...item,position:other.position} : item.id === other.id ? {...item,position:current.position} : item));
}
export function remove(items:readonly Item[], id:number):Item[] {
  const excluded=descendants(items,id);
  return normalize(items.filter(item=>!excluded.has(item.id)));
}
export function append(items:readonly Item[], kind:Kind, target:string|null, labels:Record<string,string>):Item[] {
  const used = new Set(items.map(item=>item.id));
  let id=1; while(used.has(id)) id++;
  // Reuse of removed ids is local to the unsaved tree; persisted generation guards replacement.
  return normalize([...items,{id,parent:null,position:items.length+1000,kind,target,labels}]);
}

export type DropPosition = 'before' | 'after' | 'inside' | 'root';

export function canDrop(items:readonly Item[], id:number, target:number|null, mode:DropPosition):boolean {
  if(!items.some(item=>item.id===id)) return false;
  if(mode==='root')return target===null;
  if(target===null||descendants(items,id).has(target))return false;
  const anchor=items.find(item=>item.id===target);
  if(!anchor)return false;
  const source=items.find(item=>item.id===id)!;
  const parent=mode==='inside'?anchor.id:anchor.parent;
  if(parent!==null&&(source.kind==='group'||items.find(item=>item.id===parent)?.kind!=='group'))return false;
  if(mode==='inside')return anchor.kind==='group';
  return mode==='before'||mode==='after';
}

/** Choose a direct row drop from stable pointer geometry, not an inserted target. */
export function rowDropPosition(items:readonly Item[],id:number,target:number,fraction:number):DropPosition|null {
  if(!Number.isFinite(fraction))return null;
  const inside=canDrop(items,id,target,'inside');
  const mode=inside&&fraction>=0.25&&fraction<=0.75?'inside':fraction<0.5?'before':'after';
  return canDrop(items,id,target,mode)?mode:null;
}

/** Move a whole branch into a sibling position; never move its descendants independently. */
export function dropBranch(items:readonly Item[],id:number,target:number|null,mode:DropPosition):Item[]{
  if(!canDrop(items,id,target,mode))return normalize(items);
  const source=items.find(item=>item.id===id)!;
  const anchor=items.find(item=>item.id===target);
  const parent=mode==='root'?null:mode==='inside'?target:anchor!.parent;
  const siblings=ordered(items).filter(item=>item.parent===parent&&item.id!==id);
  const index=mode==='before'?siblings.findIndex(item=>item.id===target):
    mode==='after'?siblings.findIndex(item=>item.id===target)+1:siblings.length;
  siblings.splice(index,0,{...source,parent});
  const positions=new Map(siblings.map((item,position)=>[item.id,position]));
  return normalize(items.map(item=>positions.has(item.id)
    ? {...item,parent,position:positions.get(item.id)!}:item));
}
