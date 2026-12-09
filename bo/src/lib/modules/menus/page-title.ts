export type Page = {id:string; kind:string; content_key:string|null; titles?:Record<string,string>};

/** BO metadata only; does not determine public visibility or override a menu label. */
export function pageTitle(page:Page,locale:string):string|null {
  const title=page.titles?.[locale];
  return typeof title==='string' && title.trim() ? title : page.content_key || null;
}
