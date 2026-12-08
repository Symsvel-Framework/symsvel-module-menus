import { append, normalize, type Item } from './tree-editor.ts';

export type BoDeclaration = {
  path: string;
  resource: string;
  action: string;
  label: { fr: string; en: string };
};

/** Intersect actual host declarations with installed, non-technical ACL references. */
export function editableBoCatalogue(declared: readonly BoDeclaration[], references: readonly string[]): Map<string, BoDeclaration> {
  const available = new Set(references);
  const catalogue = new Map<string, BoDeclaration>();
  const ambiguous = new Set<string>();
  for (const entry of declared) {
    const key = 'native.' + entry.resource;
    if (entry.action !== 'list' || !available.has(key) || ambiguous.has(key)) continue;
    if (catalogue.has(key)) {
      catalogue.delete(key);
      ambiguous.add(key);
    } else {
      catalogue.set(key, entry);
    }
  }
  return catalogue;
}

/** Missing installed entries become root items, without changing existing positions. */
export function reconcileBoEditor(items: readonly Item[], catalogue: ReadonlyMap<string, BoDeclaration>): Item[] {
  let result = normalize(items);
  const present = new Set(result.filter(item => item.kind === 'route').map(item => item.target));
  for (const key of catalogue.keys()) {
    if (!present.has(key)) {
      if (result.length >= 1000) throw new RangeError('menus.tree.invalid');
      result = append(result, 'route', key, {});
    }
  }
  return result;
}
