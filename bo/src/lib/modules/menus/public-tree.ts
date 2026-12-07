export type WireNode = {
  id:number; parent:number|null; kind:'page'|'route'|'module'|'external'|'group'|'separator';
  label:string|null; labelKey:string|null; href:string|null; block:WireNode[];
};
export type RenderNode = { id:number; kind:WireNode['kind']; label:string; href:string|null; children:RenderNode[] };

export function safeHref(value:unknown, external:boolean):string|null {
  if(typeof value!=='string'||value.length>2048||/[\x00-\x20\x7f\\]/.test(value))return null;
  if(!external)return /^\/(?:[a-zA-Z0-9_-]+(?:\/[a-zA-Z0-9_-]+)*)?$/.test(value)?value:null;
  try {
    const url=new URL(value);
    return /^https?:\/\//i.test(value)&&['https:','http:'].includes(url.protocol)&&!url.username&&!url.password?url.href:null;
  }catch{return null;}
}

/** Build only bounded, validated navigation nodes; translation remains host-owned. */
export function renderTree(raw:unknown, translate:(key:string)=>string|null, maxDepth=32, routeAllowed:(href:string)=>boolean=()=>true):RenderNode[] {
  if(!Array.isArray(raw)||raw.length>1000||maxDepth<1)return [];
  const groups=new Map<number|null,WireNode[]>(), ids=new Set<number>();
  for(const node of raw as WireNode[]){
    if(!node||typeof node!=='object'||!Number.isSafeInteger(node.id)||node.id<1||ids.has(node.id)
      ||(node.parent!==null&&(!Number.isSafeInteger(node.parent)||node.parent<1))
      ||!['page','route','module','external','group','separator'].includes(node.kind))return [];
    ids.add(node.id);
    const siblings=groups.get(node.parent)??[];
    siblings.push(node);groups.set(node.parent,siblings);
  }
  const visited=new Set<number>();
  function visit(parent:number|null,depth:number):RenderNode[]{
    if(depth>maxDepth)return [];
    const result:RenderNode[]=[];
    for(const node of groups.get(parent)??[]){
      if(visited.has(node.id))continue;
      visited.add(node.id);
      if(node.kind==='separator'){result.push({id:node.id,kind:node.kind,label:'',href:null,children:[]});continue;}
      const label=typeof node.label==='string'&&node.label.trim()?node.label:typeof node.labelKey==='string'?translate(node.labelKey):null;
      if(!label||!label.trim())continue;
      if(node.kind==='module'){
        const children=renderTree(node.block,translate,maxDepth-depth,routeAllowed);
        if(children.length)result.push({id:node.id,kind:node.kind,label,href:null,children});
        continue;
      }
      const children=visit(node.id,depth+1);
      const href=node.kind==='group'?null:safeHref(node.href,node.kind==='external');
      if(node.kind==='group'?!children.some(child=>child.kind!=='separator'):href===null)continue;
      if(node.kind==='route' && href!==null && !routeAllowed(href))continue;
      result.push({id:node.id,kind:node.kind,label,href,children});
    }
    // Trim decorative separators at the edges and collapse duplicates.
    return result.filter((node,i)=>node.kind!=='separator'||(i>0&&i<result.length-1&&result[i-1].kind!=='separator'));
  }
  return visit(null,1);
}
