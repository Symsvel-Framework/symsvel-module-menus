import type { RenderNode } from './public-tree';

export type NativeSidebarEntry = { path: string; label: string; key?: string };

/** Host-owned labels and paths, never labels or destinations supplied by an editor. */
export function nativeSidebarWire(raw: unknown, entries: readonly NativeSidebarEntry[]): unknown {
  if (!Array.isArray(raw)) return [];
  const labels = new Map(entries.map(entry => [entry.path, entry.label]));
  const keys = new Map<string, NativeSidebarEntry | null>();
  for (const entry of entries) if (entry.key) keys.set(entry.key, keys.has(entry.key) ? null : entry);
  return raw.flatMap(node => {
    if (!node || typeof node !== 'object') return [node];
    if (node.kind === 'route') {
      if (typeof node.nativeKey === 'string') {
        const native = keys.get(node.nativeKey);
        return native ? [{ ...node, href: native.path, label: native.label, labelKey: null, block: [] }] : [];
      }
      const label = labels.get(node.href);
      return label ? [{ ...node, label, labelKey: null, block: [] }] : [];
    }
    return node.kind === 'group' || node.kind === 'separator' ? [node] : [];
  });
}

/** Preserve configured order, remove duplicates, and append every newly available native entry. */
export function completeNativeSidebar(nodes: readonly RenderNode[], entries: readonly NativeSidebarEntry[]): RenderNode[] {
  const available = new Map(entries.map(entry => [entry.path, entry.label]));
  const seen = new Set<string>();
  function visit(branch: readonly RenderNode[]): RenderNode[] {
    const result: RenderNode[] = [];
    for (const node of branch) {
      if (node.kind === 'separator') {
        result.push({ ...node, children: [] });
      } else if (node.kind === 'group') {
        const children = visit(node.children);
        if (children.length) result.push({ ...node, href: null, children });
      } else if (node.kind === 'route' && node.href !== null && available.has(node.href) && !seen.has(node.href)) {
        seen.add(node.href);
        result.push({ ...node, label: available.get(node.href)!, children: visit(node.children) });
      }
    }
    return result.filter((node, i) => node.kind !== 'separator' ||
      (i > 0 && i < result.length - 1 && result[i - 1].kind !== 'separator'));
  }
  const result = visit(nodes);
  // Negative identifiers are local rendering keys only, never persisted.
  let id = -1;
  for (const [path, label] of available) {
    if (!seen.has(path)) result.push({ id: id--, kind: 'route', label, href: path, children: [] });
  }
  return result;
}
