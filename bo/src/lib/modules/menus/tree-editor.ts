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
  return ordered(items).filter(item => !excluded.has(item.id) && item.kind !== 'module' && item.kind !== 'separator');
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
