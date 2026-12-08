<script lang="ts">
  import { onMount } from 'svelte';
  import { boApi } from '../../../../api/session';
  import { uiLanguage } from '../../../../api/locales';
  import Button from '../../../../components/Button.svelte';
  import Alert from '../../../../components/Alert.svelte';
  import { scopes, label, definitionLabel, errorKey, type Scope, type MenuRow, type MenuDetail, type Definitions, type Language, type Page, type Placement } from '../../presentation';
  import { pageTitle } from '../../page-title';
  import { kinds, normalize, parents, depth, move, reparent, remove, append, canDrop, dropBranch, type DropPosition, type Item, type Kind } from '../../tree-editor';

  let rows=$state<MenuRow[]>([]);
  let detail=$state<MenuDetail|null>(null);
  let items=$state<Item[]>([]);
  let baseline=$state('');
  let definitions=$state<Definitions>({placements:[],routes:[],blocks:[]});
  let languages=$state<Language[]>([]);
  let pages=$state<Page[]>([]);
  let pageCursor=$state<string|null>(null);
  let cursor=$state<string|null>(null);
  let scope=$state<Scope>('front');
  let key=$state('');
  let kind=$state<Kind>('group');
  let target=$state('');
  let newLabel=$state('');
  let locale=$state('');
  let busy=$state(false);
  let error=$state('');
  let notice=$state(false);
  let dragging=$state<number|null>(null);
  const dropModes = [['before','dropBefore'],['after','dropAfter'],['inside','dropInside']] as const;
  const t=$derived((key:string)=>label($uiLanguage,key));
  const dirty=$derived(JSON.stringify(items)!==baseline && detail!==null);
  const availableTargets=$derived(kind==='route' ? definitions.routes.filter(value=>value.scope===detail?.scope) : definitions.blocks.filter(value=>value.scope===detail?.scope));
  const placements=$derived(definitions.placements.filter(value=>value.scope===detail?.scope));

  async function run(operation:()=>Promise<void>) {
    if(busy)return;
    dragging=null;
    busy=true; error=''; notice=false;
    try{await operation();}catch(cause){error=errorKey(cause);}finally{busy=false;}
  }
  async function list(after:string|null=null) {
    rows=(await boApi<{data:MenuRow[]}>('/apibo/menus'+(after?'?after='+encodeURIComponent(after):''))).data;
    cursor=rows.length===100?rows[99].id:null;
  }
  async function loadDefinitions() {
    definitions=(await boApi<{data:Definitions}>('/apibo/menus/definitions')).data;
  }
  async function loadPages(after:string|null=null) {
    try {
      const result=(await boApi<{data:Page[]}>('/apibo/contents'+(after?'?after='+encodeURIComponent(after):''))).data;
      pages=after?[...pages,...result]:result;
      pageCursor=result.length===100?result[99].id:null;
    } catch { pages=[]; pageCursor=null; }
  }
  async function open(id:string) {
    const result=(await boApi<{data:MenuDetail}>('/apibo/menus/'+id)).data;
    detail=result;
    items=normalize(result.items);
    baseline=JSON.stringify(items);
    kind='group';target='';newLabel='';
  }
  async function create() {
    const result=await boApi<{data:{id:string}}>('/apibo/menus',{method:'POST',body:JSON.stringify({scope,key})});
    key=''; await open(result.data.id); notice=true;
  }
  async function save() {
    if(!detail)return;
    await boApi('/apibo/menus/'+detail.id+'/tree',{method:'PUT',body:JSON.stringify({generation:detail.generation,items})});
    await open(detail.id); notice=true;
    window.dispatchEvent(new Event('symsvel:navigation-changed'));
  }
  async function assign(placement:Placement,clear=false) {
    if(!detail)return;
    await boApi(`/apibo/menus/placements/${placement.scope}/${encodeURIComponent(placement.key)}`,{method:'PUT',body:JSON.stringify({generation:placement.assignment.generation,menu_id:clear?null:detail.id})});
    await loadDefinitions(); notice=true;
    window.dispatchEvent(new Event('symsvel:navigation-changed'));
  }
  function beginDrag(event:DragEvent,id:number) {
    if(busy||!event.dataTransfer){event.preventDefault();return;}
    dragging=id;
    event.dataTransfer.effectAllowed='move';
    // No target or label from external drag data is ever trusted.
    event.dataTransfer.setData('text/plain',String(id));
  }
  function allowDrop(event:DragEvent,target:number|null,mode:DropPosition) {
    if(!busy&&dragging!==null&&canDrop(items,dragging,target,mode)){
      event.preventDefault();
      if(event.dataTransfer)event.dataTransfer.dropEffect='move';
    }
  }
  function applyDrop(event:DragEvent,target:number|null,mode:DropPosition) {
    if(busy||dragging===null||!canDrop(items,dragging,target,mode))return;
    event.preventDefault();
    items=dropBranch(items,dragging,target,mode);
    dragging=null;
  }
  function display(item:Item) {
    const page=item.kind==='page'?pages.find(value=>value.id===item.target):undefined;
    return item.labels[locale] || item.labels.en || (page?pageTitle(page,locale):item.target) || t('kinds.'+item.kind);
  }
  function updateLabel(item:Item,value:string) {
    const labels={...item.labels};
    if(value.trim())labels[locale]=value;else delete labels[locale];
    items=items.map(row=>row.id===item.id?{...row,labels}:row);
  }
  function add() {
    const labels:Record<string,string>={};
    if(newLabel.trim()&&locale)labels[locale]=newLabel;
    items=append(items,kind,kind==='group'||kind==='separator'?null:target,labels);
    target='';newLabel='';
  }
  function validNew() {
    if(items.length>=1000)return false;
    if(kind==='group')return !!newLabel.trim()&&!!locale;
    if(kind==='separator')return true;
    if(kind==='external')return !!target.trim()&&!!newLabel.trim()&&!!locale;
    return !!target;
  }
  onMount(()=>{void run(async()=>{
    await list();await loadDefinitions();
    languages=(await boApi<{data:Language[]}>('/apibo/menus/languages')).data;
    locale=languages[0]?.iso_code??'';
    await loadPages();
  });});
</script>

<svelte:head><title>{t('title')}</title></svelte:head>
<div class="page">
  <header><h1>{t('title')}</h1><p>{t('intro')}</p></header>
  {#if error}<Alert kind="error">{t(error)}</Alert>{/if}
  {#if notice}<Alert kind="success">{t('saved')}</Alert>{/if}
  {#if !detail}
    <section class="panel">
      <div class="actions">
        <label>{t('scope')} <select bind:value={scope} disabled={busy}>{#each scopes as value}<option {value}>{t('scopes.'+value)}</option>{/each}</select></label>
        <label>{t('key')} <input bind:value={key} maxlength="160" disabled={busy}/></label>
        <Button disabled={busy||!key} onclick={()=>run(create)}>{t('create')}</Button>
        <Button variant="secondary" disabled={busy} onclick={()=>run(()=>list())}>{t('refresh')}</Button>
      </div>
      {#if rows.length===0}<p>{t(busy?'loading':'none')}</p>{/if}
      {#each rows as row (row.id)}
        <div class="entry"><span>{t('scopes.'+row.menu_scope)} · {row.menu_key}</span><Button variant="secondary" disabled={busy} onclick={()=>run(()=>open(row.id))}>{t('open')}</Button></div>
      {/each}
      {#if cursor}<Button variant="secondary" disabled={busy} onclick={()=>run(()=>list(cursor))}>{t('more')}</Button>{/if}
    </section>
  {:else}
    <section class="panel">
      <div class="actions"><Button variant="secondary" disabled={busy||dirty} onclick={()=>run(async()=>{detail=null;items=[];baseline='';await list();})}>{t('back')}</Button><strong>{t('scopes.'+detail.scope)} · {detail.key}</strong></div>
      <label>{t('locale')} <select bind:value={locale} disabled={busy}>{#each languages as language (language.iso_code)}<option value={language.iso_code}>{language.name}</option>{/each}</select></label>
      <small>{t('dragHint')}</small>
      {#if dragging!==null}
        <div class="actions">
          <button type="button" class="drop-target" ondragover={event=>allowDrop(event,null,'root')} ondrop={event=>applyDrop(event,null,'root')} onclick={()=>{if(dragging!==null)items=dropBranch(items,dragging,null,'root');dragging=null;}}>{t('dropRoot')}</button>
          <button type="button" onclick={()=>dragging=null}>{t('dragCancel')}</button>
        </div>
      {/if}
      {#each items as item (item.id)}
        <div class="tree-row" style:margin-left={Math.min(depth(items,item.id),8)*14+'px'}>
          <div class="actions">
            <button type="button" draggable={!busy} disabled={busy} aria-label={t('drag')+' : '+display(item)} title={t('drag')} ondragstart={event=>beginDrag(event,item.id)} ondragend={()=>dragging=null} onclick={()=>dragging=dragging===item.id?null:item.id}>↕</button>
            <strong>{display(item)}</strong><small>{t('kinds.'+item.kind)}</small>
            <Button variant="secondary" disabled={busy} onclick={()=>items=move(items,item.id,-1)}>{t('up')}</Button>
            <Button variant="secondary" disabled={busy} onclick={()=>items=move(items,item.id,1)}>{t('down')}</Button>
            <Button variant="secondary" disabled={busy} onclick={()=>items=remove(items,item.id)}>{t('remove')}</Button>
          </div>
          <div class="actions">
            <label>{t('parent')} <select value={item.parent??0} disabled={busy} onchange={event=>items=reparent(items,item.id,Number(event.currentTarget.value)||null)}>
              <option value={0}>{t('root')}</option>
              {#each parents(items,item.id) as parent (parent.id)}<option value={parent.id}>{display(parent)} (#{parent.id})</option>{/each}
            </select></label>
            {#if item.kind!=='separator'}<label>{t('label')} <input value={item.labels[locale]??''} maxlength="255" disabled={busy||!locale} oninput={event=>updateLabel(item,event.currentTarget.value)}/></label>{/if}
          </div>
          {#if dragging!==null}
            <div class="actions">
              {#each dropModes as [mode, text]}
                {#if canDrop(items,dragging,item.id,mode)}
                  <button type="button" class="drop-target" aria-label={t(text)+' : '+display(item)} ondragover={event=>allowDrop(event,item.id,mode)} ondrop={event=>applyDrop(event,item.id,mode)} onclick={()=>{if(dragging!==null)items=dropBranch(items,dragging,item.id,mode);dragging=null;}}>{t(text)}</button>
                {/if}
              {/each}
            </div>
          {/if}
          {#if item.kind==='module'}<small>{t('blockHint')}</small>{/if}
          {#if (item.kind==='module'&&!definitions.blocks.some(value=>value.scope===detail?.scope&&value.key===item.target))||(item.kind==='route'&&!definitions.routes.some(value=>value.scope===detail?.scope&&value.key===item.target))}
            <small>{t('missing')}</small>
          {/if}
        </div>
      {/each}
      <div class="entry">
        <label>{t('kind')} <select bind:value={kind} disabled={busy} onchange={()=>{target='';newLabel='';}}>{#each kinds as value}<option {value}>{t('kinds.'+value)}</option>{/each}</select></label>
        {#if kind==='route'||kind==='module'}
          <label>{t('target')} <select bind:value={target} disabled={busy}><option value="">{t('choose')}</option>{#each availableTargets as value (value.key)}<option value={value.key}>{definitionLabel($uiLanguage,value)}</option>{/each}</select></label>
        {:else if kind==='page'}
          <label>{t('target')} <select bind:value={target} disabled={busy}><option value="">{t('choose')}</option>{#each pages as page (page.id)}<option value={page.id}>{pageTitle(page,locale)} · {page.content_key??page.id}</option>{/each}</select></label>
          {#if pages.length===0}<small>{t('pagesUnavailable')}</small>{/if}
          {#if pageCursor}<Button variant="secondary" disabled={busy} onclick={()=>run(()=>loadPages(pageCursor))}>{t('morePages')}</Button>{/if}
        {:else if kind==='external'}
          <label>{t('target')} <input type="url" bind:value={target} maxlength="2048" disabled={busy}/></label>
        {/if}
        {#if kind!=='separator'}<label>{t('label')} <input bind:value={newLabel} maxlength="255" disabled={busy||!locale}/></label>{/if}
        <Button disabled={busy||!validNew()} onclick={add}>{t('add')}</Button>
      </div>
      {#if dirty}<p>{t('unsaved')}</p>{/if}
      <div class="actions"><Button disabled={busy||!dirty} onclick={()=>run(save)}>{t('save')}</Button><Button variant="secondary" disabled={busy} onclick={()=>run(()=>open(detail!.id))}>{t('reload')}</Button></div>
    </section>
    <section class="panel">
      <h2>{t('placements')}</h2>
      {#if placements.length===0}<p>{t('noPlacements')}</p>{/if}
      {#each placements as placement (placement.key)}
        <div class="entry">
          <div><strong>{definitionLabel($uiLanguage,placement)}</strong><p>{t(placement.assignment.menu_id===detail.id?'assigned':placement.assignment.menu_id?'other':'unassigned')}</p></div>
          {#if placement.assignment.menu_id===detail.id}
            <Button variant="secondary" disabled={busy||dirty} onclick={()=>run(()=>assign(placement,true))}>{t('clear')}</Button>
          {:else}
            <Button disabled={busy||dirty} onclick={()=>run(()=>assign(placement))}>{t('apply')}</Button>
          {/if}
        </div>
      {/each}
    </section>
  {/if}
</div>

<style>
  .page { display:grid; gap:1rem; max-width:1100px; margin:auto; }
  .panel { display:grid; gap:1rem; padding:1.25rem; border:1px solid var(--bo-border); border-radius:14px; background:var(--bo-surface); }
  .actions,.entry { display:flex; flex-wrap:wrap; align-items:center; gap:0.75rem; }
  .entry { justify-content:space-between; border-top:1px solid var(--bo-border); padding-top:0.75rem; }
  .drop-target { border:1px dashed currentColor; padding:0.4rem; border-radius:6px; }
  .tree-row { display:grid; gap:0.5rem; border:1px solid var(--bo-border); padding:0.75rem; border-radius:8px; overflow-wrap:anywhere; }
  label { display:grid; gap:0.3rem; }
  input,select { padding:0.5rem; border:1px solid var(--bo-border); border-radius:6px; background:var(--bo-surface); color:var(--bo-text); min-width:0; max-width:100%; }
</style>
