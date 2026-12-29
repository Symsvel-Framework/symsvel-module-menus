<script lang="ts">
  import { onMount } from 'svelte';
  import { boApi } from '../../../../api/session';
  import { uiLanguage, translationLanguage, setTranslationLanguage } from '../../../../api/locales';
  import { declaredBoNavigation } from '../../../../bo/navigation';
  import AdminLanguageBar from '../../../../components/AdminLanguageBar.svelte';
  import Button from '../../../../components/Button.svelte';
  import Alert from '../../../../components/Alert.svelte';
  import { scopes, label, definitionLabel, errorKey, type Scope, type NativeDetail, type NativeDefinitions, type NativePlacement, type Language } from '../../presentation';
  import { pageTitle, type Page } from '../../page-title';
  import { editableBoCatalogue, reconcileBoEditor } from '../../bo-editor';
  import { normalize, parents, depth, reparent, remove, append, canDrop, dropBranch, rowDropPosition, descendants, type DropPosition, type Item, type Kind } from '../../tree-editor';

  let definitions=$state<NativeDefinitions>({placements:[],routes:[],blocks:[],boReferences:[],canEdit:false,canToggle:false,multilingual:false});
  let detail=$state<NativeDetail|null>(null);
  let items=$state<Item[]>([]);
  let enabled=$state(true);
  let baseline=$state('');
  let needsInitialSave=$state(false);
  let languages=$state<Language[]>([]);
  let pages=$state<Page[]>([]);
  let pageCursor=$state<string|null>(null);
  let pagesUnavailable=$state(false);
  let scope=$state<Scope>('bo');
  let kind=$state<Kind>('group');
  let target=$state('');
  let newLabel=$state('');
  let locale=$state('');
  let busy=$state(false);
  let error=$state('');
  let notice=$state(false);
  let dragging=$state<number|null>(null);
  let pointerDrag=$state(false);
  let dropPreview=$state<{id:number|null;mode:DropPosition}|null>(null);
  const declared=declaredBoNavigation();
  const dropModes = [['before','dropBefore'],['after','dropAfter'],['inside','dropInside']] as const;
  const t=$derived((key:string)=>label($uiLanguage,key));
  const interfaceCode=$derived($uiLanguage?.split('-')[0]==='fr'?'fr':'en');
  const catalogue=$derived(editableBoCatalogue(declared,definitions.boReferences));
  const visibleScopes=$derived(scopes.filter(value=>definitions.placements.some(p=>p.scope===value)));
  const placements=$derived(definitions.placements.filter(value=>value.scope===scope));
  const selectedPlacement=$derived(placements.find(p=>p.key===detail?.key));
  const dirty=$derived(detail!==null && JSON.stringify({items,enabled})!==baseline);
  const locked=$derived(busy||!definitions.canEdit);
  const kinds=$derived<Kind[]>(scope==='bo'?['group','separator']:['route','module','external','group','separator']);
  const availableTargets=$derived((kind==='route'?definitions.routes:definitions.blocks).filter(value=>value.scope===scope));

  async function run(operation:()=>Promise<void>) {
    if(busy)return;
    clearDrag();
    busy=true; error=''; notice=false;
    try{await operation();}catch(cause){error=errorKey(cause);}finally{busy=false;}
  }
  function endpoint(p:{scope:Scope;key:string}) {
    return '/apibo/menus/native/'+p.scope+'/'+encodeURIComponent(p.key);
  }
  function apply(result:NativeDetail) {
    detail=result;
    enabled=result.enabled;
    items=result.scope==='bo'?reconcileBoEditor(result.items,catalogue):normalize(result.items);
    needsInitialSave=JSON.stringify(items)!==JSON.stringify(normalize(result.items));
    baseline=JSON.stringify({items,enabled:result.enabled});
    kind='group';target='';newLabel='';
  }
  async function loadPages(after:string|null=null) {
    if(!after){pages=[];pageCursor=null;pagesUnavailable=false;}
    if(!items.some(item=>item.kind==='page'))return;
    try {
      const result=(await boApi<{data:Page[]}>('/apibo/contents'+(after?'?after='+encodeURIComponent(after):''))).data;
      pages=after?[...pages,...result]:result;
      pageCursor=result.length===100?result[99].id:null;
    } catch { pagesUnavailable=true;pageCursor=null; }
  }
  async function open(p:NativePlacement) {
    const result=(await boApi<{data:NativeDetail}>(endpoint(p))).data;
    scope=p.scope;
    apply(result);
    await loadPages();
  }
  async function initialize() {
    definitions=(await boApi<{data:NativeDefinitions}>('/apibo/menus/native')).data;
    languages=(await boApi<{data:Language[]}>('/apibo/menus/languages')).data;
    const primary=languages.find(l=>l.primary)?.iso_code??languages[0]?.iso_code??'';
    locale=definitions.multilingual
      ? languages.find(l=>l.iso_code===$translationLanguage)?.iso_code
        ??languages.find(l=>l.iso_code===$uiLanguage)?.iso_code??primary
      : primary;
    setTranslationLanguage(locale||null);
    const first=definitions.placements.find(p=>p.scope==='bo');
    if(first)await open(first);
  }
  function chooseLanguage(value:string) {
    if(busy||!definitions.multilingual||!languages.some(l=>l.iso_code===value))return;
    locale=value;
    setTranslationLanguage(value);
    newLabel='';
  }
  function changeScope(value:Scope) {
    if(busy||dirty)return;
    const first=definitions.placements.find(p=>p.scope===value);
    if(first)void run(()=>open(first));
  }
  async function save() {
    if(!detail||!definitions.canEdit)return;
    const result=(await boApi<{data:NativeDetail}>(endpoint(detail),{method:'PUT',body:JSON.stringify({generation:detail.generation,placementGeneration:detail.placementGeneration,enabled,items})})).data;
    apply(result);notice=true;
    window.dispatchEvent(new Event('symsvel:navigation-changed'));
  }
  function reload() {
    const selected=definitions.placements.find(p=>p.scope===scope&&p.key===detail?.key);
    if(selected)void run(()=>open(selected));
    else void run(initialize);
  }
  function protectedEntry(item:Item) {
    return scope==='bo'&&item.kind==='route';
  }
  function removable(item:Item) {
    const ids=descendants(items,item.id);
    return !items.some(entry=>ids.has(entry.id)&&(protectedEntry(entry)||entry.kind==='page'));
  }
  function clearDrag() {
    dragging=null;
    pointerDrag=false;
    dropPreview=null;
  }
  function selectDrag(id:number) {
    if(locked)return;
    const selected=dragging===id&&!pointerDrag;
    clearDrag();
    if(!selected)dragging=id;
  }
  function beginDrag(event:DragEvent,id:number) {
    if(locked||!event.dataTransfer){event.preventDefault();return;}
    clearDrag();
    dragging=id;
    pointerDrag=true;
    event.dataTransfer.effectAllowed='move';
    event.dataTransfer.setData('text/plain',String(id));
  }
  function commitDrop(target:number|null,mode:DropPosition) {
    if(locked||dragging===null||!canDrop(items,dragging,target,mode))return;
    items=dropBranch(items,dragging,target,mode);
    clearDrag();
  }
  function rowMode(event:DragEvent,id:number):DropPosition|null {
    if(locked||!pointerDrag||dragging===null||!(event.currentTarget instanceof HTMLElement))return null;
    const rect=event.currentTarget.getBoundingClientRect();
    return rowDropPosition(items,dragging,id,(event.clientY-rect.top)/Math.max(1,rect.height));
  }
  function previewRow(event:DragEvent,id:number) {
    const mode=rowMode(event,id);
    if(!mode){dropPreview=null;return;}
    event.preventDefault();
    if(event.dataTransfer)event.dataTransfer.dropEffect='move';
    dropPreview={id,mode};
  }
  function dropRow(event:DragEvent,id:number) {
    const mode=rowMode(event,id);
    if(!mode)return;
    event.preventDefault();
    commitDrop(id,mode);
  }
  function leaveTarget(event:DragEvent) {
    if(event.currentTarget instanceof HTMLElement && event.relatedTarget instanceof Node
      && event.currentTarget.contains(event.relatedTarget))return;
    dropPreview=null;
  }
  function previewRoot(event:DragEvent) {
    if(locked||!pointerDrag||dragging===null||!canDrop(items,dragging,null,'root'))return;
    event.preventDefault();
    if(event.dataTransfer)event.dataTransfer.dropEffect='move';
    dropPreview={id:null,mode:'root'};
  }
  function dropRoot(event:DragEvent) {
    if(!pointerDrag||locked||dragging===null)return;
    event.preventDefault();
    commitDrop(null,'root');
  }
  function display(item:Item) {
    if(protectedEntry(item))return catalogue.get(item.target??'')?.label[interfaceCode]??item.target??t('missing');
    const def=(item.kind==='route'?definitions.routes:definitions.blocks).find(value=>value.scope===scope&&value.key===item.target);
    if(item.kind==='page'){
      const editorial=pages.find(value=>value.id===item.target);
      return item.labels[locale]||item.labels.en||(editorial?(pageTitle(editorial,locale)??t('untitled')):t('missing'));
    }
    return item.labels[locale]||item.labels.en||(def?definitionLabel($uiLanguage,def):item.target)||t('kinds.'+item.kind);
  }
  function updateLabel(item:Item,value:string) {
    if(protectedEntry(item)||locked)return;
    const labels={...item.labels};
    if(value.trim())labels[locale]=value;else delete labels[locale];
    items=items.map(row=>row.id===item.id?{...row,labels}:row);
  }
  function add() {
    if(locked||!validNew())return;
    const labels:Record<string,string>={};
    if(newLabel.trim()&&locale)labels[locale]=newLabel;
    items=append(items,kind,kind==='group'||kind==='separator'?null:target,labels);
    target='';newLabel='';
  }
  function validNew() {
    if(items.length>=1000||!kinds.includes(kind))return false;
    if(kind==='group')return !!newLabel.trim()&&!!locale;
    if(kind==='separator')return true;
    if(kind==='external')return !!target.trim()&&!!newLabel.trim()&&!!locale;
    return availableTargets.some(value=>value.key===target);
  }
  onMount(()=>{void run(initialize);});
</script>

<svelte:head><title>{t('title')}</title></svelte:head>
<div class="page bo-stack bo-u-gap-4">
  <header><h1>{t('title')}</h1><p>{t('intro')}</p></header>
  {#if error}<Alert kind="error">{t(error)}</Alert>{/if}
  {#if notice}<Alert kind="success">{t('saved')}</Alert>{/if}
  {#if !detail}
    <p>{t(busy?'loading':'none')}</p>
    <Button variant="secondary" disabled={busy} onclick={reload}>{t('refresh')}</Button>
  {:else}
    <div class="actions tabs bo-cluster bo-u-gap-2" aria-label={t('scope')}>
      {#each visibleScopes as value}
        <Button variant={scope===value?'primary':'secondary'} aria-pressed={scope===value} disabled={busy||dirty} onclick={()=>changeScope(value)}>{t('scopes.'+value)}</Button>
      {/each}
    </div>
    {#if placements.length>1}
      <div class="actions tabs bo-cluster bo-u-gap-2" aria-label={t('placements')}>
        {#each placements as placement (placement.key)}
          <Button variant={detail.key===placement.key?'primary':'secondary'} aria-pressed={detail.key===placement.key} disabled={busy||dirty} onclick={()=>run(()=>open(placement))}>{definitionLabel($uiLanguage,placement)}</Button>
        {/each}
      </div>
    {/if}
    {#if definitions.multilingual}<AdminLanguageBar value={locale} {languages} onChange={chooseLanguage} disabled={busy}/>{/if}
    <section class="panel bo-panel bo-stack bo-u-gap-4 bo-u-p-5">
      <h2>{selectedPlacement?definitionLabel($uiLanguage,selectedPlacement):t('placements')}</h2>
      {#if scope==='bo'}<p>{t('nativeHint')}</p>{/if}
      {#if detail.legacyTopbar}<Alert kind="info">{t('legacyTopbar')}</Alert>{/if}
      {#if detail.toggleable}
        <label class="toggle bo-cluster bo-u-gap-2"><input type="checkbox" bind:checked={enabled} disabled={locked||!definitions.canToggle}/> {t('enabled')}</label>
        {#if !enabled}<p>{t('disabledHint')}</p>{/if}
      {/if}
      {#if items.some(item=>item.kind==='page'&&!pages.some(page=>page.id===item.target))}
        {#if pagesUnavailable}<small>{t('pagesUnavailable')}</small>{/if}
        {#if pageCursor}<Button variant="secondary" disabled={busy} onclick={()=>run(()=>loadPages(pageCursor))}>{t('morePages')}</Button>{/if}
      {/if}
      <div class="entry bo-cluster bo-u-between">
        <label>{t('kind')} <select bind:value={kind} disabled={locked} onchange={()=>{target='';newLabel='';}}>{#each kinds as value}<option {value}>{t('kinds.'+value)}</option>{/each}</select></label>
        {#if kind==='route'||kind==='module'}
          <label>{t('target')} <select bind:value={target} disabled={locked}><option value="">{t('choose')}</option>{#each availableTargets as value (value.key)}<option value={value.key}>{definitionLabel($uiLanguage,value)}</option>{/each}</select></label>
        {:else if kind==='external'}
          <label>{t('target')} <input type="url" bind:value={target} maxlength="2048" disabled={locked}/></label>
        {/if}
        {#if kind!=='separator'}<label>{t('label')} <input bind:value={newLabel} maxlength="255" disabled={locked||!locale}/></label>{/if}
        <Button disabled={locked||!validNew()} onclick={add}>{t('add')}</Button>
      </div>
      <small>{t('rowDragHint')}</small>
      {#if dragging!==null&&!pointerDrag}
        <div class="actions bo-cluster">
          <button type="button" class="drop-target" onclick={()=>commitDrop(null,'root')}>{t('dropRoot')}</button>
          <button type="button" onclick={clearDrag}>{t('dragCancel')}</button>
        </div>
      {/if}
      {#each items as item (item.id)}
        <div class="tree-row bo-panel bo-u-p-3" role="group" aria-label={display(item)}
          class:drag-source={pointerDrag&&dragging===item.id}
          class:drop-before={dropPreview?.id===item.id&&dropPreview.mode==='before'}
          class:drop-after={dropPreview?.id===item.id&&dropPreview.mode==='after'}
          class:drop-inside={dropPreview?.id===item.id&&dropPreview.mode==='inside'}
          ondragover={event=>previewRow(event,item.id)} ondragleave={leaveTarget} ondrop={event=>dropRow(event,item.id)}
          style:margin-left={Math.min(depth(items,item.id),4)*32+'px'}>
          <div class="actions bo-cluster">
            <button type="button" class="drag-handle" draggable={!locked} disabled={locked} aria-label={t('drag')+' : '+display(item)} aria-pressed={dragging===item.id} title={t('drag')} ondragstart={event=>beginDrag(event,item.id)} ondragend={clearDrag} onclick={()=>selectDrag(item.id)}><span aria-hidden="true">⠿</span></button>
            <strong>{display(item)}</strong><small>{t('kinds.'+item.kind)}</small>
            <Button variant="secondary" disabled={locked||!removable(item)} onclick={()=>items=remove(items,item.id)}>{t('remove')}</Button>
          </div>
          <div class="actions bo-cluster">
            {#if item.kind!=='group'&&item.kind!=='separator'}<label>{t('parent')} <select value={item.parent??0} disabled={locked} onchange={event=>items=reparent(items,item.id,Number(event.currentTarget.value)||null)}>
              <option value={0}>{t('root')}</option>
              {#each parents(items,item.id) as parent (parent.id)}<option value={parent.id}>{display(parent)} (#{parent.id})</option>{/each}
            </select></label>{/if}
            {#if item.kind!=='separator'&&!protectedEntry(item)}<label>{t('label')} <input value={item.labels[locale]??''} maxlength="255" disabled={locked||!locale} oninput={event=>updateLabel(item,event.currentTarget.value)}/></label>{/if}
          </div>
          {#if dragging!==null&&!pointerDrag}
            <div class="actions bo-cluster">
              {#each dropModes as [mode, text]}
                {#if canDrop(items,dragging,item.id,mode)}
                  <button type="button" class="drop-target" aria-label={t(text)+' : '+display(item)} onclick={()=>commitDrop(item.id,mode)}>{t(text)}</button>
                {/if}
              {/each}
            </div>
          {/if}
          {#if item.kind==='module'}<small>{t('blockHint')}</small>{/if}
          {#if (item.kind==='module'&&!definitions.blocks.some(value=>value.scope===detail?.scope&&value.key===item.target))||(item.kind==='route'&&(scope==='bo'?!catalogue.has(item.target??''):!definitions.routes.some(value=>value.scope===scope&&value.key===item.target)))}
            <small>{t('missing')}</small>
          {/if}
        </div>
      {/each}
      {#if items.length&&!locked}
        <div class="root-drop" role="group" aria-label={t('dropRoot')}
          class:drop-inside={dropPreview?.mode==='root'}
          ondragover={previewRoot} ondragleave={leaveTarget} ondrop={dropRoot}>{t('dropRoot')}</div>
      {/if}

      {#if scope!=='bo'}<small>{t('contentHint')}</small>{/if}
      {#if dirty}<p>{t('unsaved')}</p>{/if}
      <div class="actions bo-cluster"><Button disabled={locked||(!dirty&&!needsInitialSave)} onclick={()=>run(save)}>{t('save')}</Button><Button variant="secondary" disabled={busy} onclick={reload}>{t('reload')}</Button></div>
    </section>
  {/if}
</div>

<style>
  .page { max-width:1100px; margin:auto; }
  .entry { border-bottom:1px solid var(--bo-border); padding-bottom:var(--bo-space-3); }
  .drag-handle { cursor:grab; font-size:1.6rem; line-height:1; padding:var(--bo-space-1-5) var(--bo-space-2-5); touch-action:manipulation; }
  .drag-handle:active { cursor:grabbing; }
  .drag-handle:disabled { cursor:default; }
  .drop-target { border:1px dashed currentColor; padding:var(--bo-space-1-5); border-radius:var(--bo-radius-control); }
  .tree-row { display:grid; gap:var(--bo-space-2); overflow-wrap:anywhere; }
  .tree-row.drag-source { opacity:var(--bo-disabled-opacity); }
  .drop-before { box-shadow:inset 0 3px 0 var(--bo-primary); }
  .drop-after { box-shadow:inset 0 -3px 0 var(--bo-primary); }
  .drop-inside { box-shadow:inset 0 0 0 3px var(--bo-primary); }
  .root-drop { padding:var(--bo-space-2-5); border:1px dashed var(--bo-border); border-radius:var(--bo-radius-surface); text-align:center; }
  label { display:grid; gap:var(--bo-space-1-25); }
  input:not([type='checkbox']),select { padding:var(--bo-space-2); border:1px solid var(--bo-border); border-radius:var(--bo-radius-control); background:var(--bo-input); color:var(--bo-text); min-height:var(--bo-control-height); min-width:0; max-width:100%; }
  input:focus-visible,select:focus-visible {outline:var(--bo-focus-width) solid var(--bo-focus);outline-offset:var(--bo-focus-offset);}
</style>
