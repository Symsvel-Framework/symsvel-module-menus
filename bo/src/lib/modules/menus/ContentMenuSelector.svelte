<script lang="ts">
  import { boApi } from '../../api/session';
  import { uiLanguage } from '../../api/locales';
  import Button from '../../components/Button.svelte';
  import Alert from '../../components/Alert.svelte';
  import { label, errorKey } from './presentation';
  import type { Scope } from './presentation';
  type Membership = {scope:Exclude<Scope,'bo'>;key:string;enabled:boolean;eligible:boolean;selected:boolean;generation:number;placementGeneration:number};
  let {contentId,disabled=false}: {contentId:string|null;disabled?:boolean}=$props();
  let rows=$state<Membership[]>([]);
  let original=$state('');
  let busy=$state(false);
  let error=$state('');
  let notice=$state(false);
  let loadedId=$state<string|null>(null);
  const t=$derived((key:string)=>label($uiLanguage,key));
  const dirty=$derived(JSON.stringify(rows)!==original);
  function accept(id:string,result:Membership[]) {
    rows=result;original=JSON.stringify(result);loadedId=id;
  }
  $effect(()=>{
    const id=contentId;
    const controller=new AbortController();
    rows=[];original='[]';loadedId=null;notice=false;error='';busy=!!id;
    if(id)void boApi<{data:Membership[]}>('/apibo/menus/content/'+encodeURIComponent(id),{signal:controller.signal})
      .then(result=>{if(!controller.signal.aborted)accept(id,result.data);})
      .catch(cause=>{if(!controller.signal.aborted)error=errorKey(cause);})
      .finally(()=>{if(!controller.signal.aborted)busy=false;});
    return ()=>controller.abort();
  });
  async function save() {
    const id=contentId;
    if(!id||loadedId!==id||disabled||busy||!dirty)return;
    busy=true;error='';notice=false;
    try {
      const selection=rows.map(({scope,key,selected,generation,placementGeneration})=>({scope,key,selected,generation,placementGeneration}));
      const result=await boApi<{data:Membership[]}>('/apibo/menus/content/'+encodeURIComponent(id),{method:'PUT',body:JSON.stringify({selection})});
      if(contentId===id){accept(id,result.data);notice=true;}
    } catch(cause){if(contentId===id)error=errorKey(cause);}
    finally{if(contentId===id)busy=false;}
  }
  async function reload() {
    const id=contentId;
    if(!id||busy)return;
    busy=true;error='';notice=false;
    try{const result=await boApi<{data:Membership[]}>('/apibo/menus/content/'+encodeURIComponent(id));if(contentId===id)accept(id,result.data);}
    catch(cause){if(contentId===id)error=errorKey(cause);}
    finally{if(contentId===id)busy=false;}
  }
</script>

<section class="content-menu-selector" aria-label={t('membership.title')}>
  <h3>{t('membership.title')}</h3>
  <p>{t('membership.hint')}</p>
  {#if error}<Alert kind="error">{t(error)}</Alert>{/if}
  {#if notice}<Alert kind="success">{t('saved')}</Alert>{/if}
  {#if !contentId}<p>{t('membership.createFirst')}</p>
  {:else if loadedId===contentId}
    {#each ['app','front'] as scope}
      {#if rows.some(row=>row.scope===scope)}
        <fieldset disabled={disabled||busy}>
          <legend>{t('scopes.'+scope)}</legend>
          {#each rows.filter(row=>row.scope===scope) as row (row.key)}
            <label>
              <input type="checkbox" checked={row.selected} disabled={!row.eligible&&!row.selected}
                onchange={event=>{rows=rows.map(item=>item.scope===row.scope&&item.key===row.key?{...item,selected:event.currentTarget.checked}:item);}}/>
              {t('slots.'+row.key.split('.')[1])}
              {#if !row.enabled}<small>{t('membership.inactive')}</small>{/if}
              {#if !row.eligible}<small>{t('membership.ineligible')}</small>{/if}
            </label>
          {/each}
        </fieldset>
      {/if}
    {/each}
    {#if !rows.length}<p>{t('noPlacements')}</p>{/if}
    <div class="actions">
      <Button disabled={disabled||busy||!dirty} onclick={save}>{t('membership.save')}</Button>
      <Button variant="secondary" disabled={busy} onclick={reload}>{t('reload')}</Button>
    </div>
  {:else if busy}<p role="status">{t('loading')}</p>
  {:else}<Button variant="secondary" onclick={reload}>{t('refresh')}</Button>{/if}
</section>
<style>
  .content-menu-selector{display:grid;gap:.75rem}
  fieldset{display:grid;gap:.5rem;border:1px solid var(--bo-border);border-radius:8px;padding:.75rem}
  label,.actions{display:flex;align-items:center;gap:.5rem;flex-wrap:wrap}
</style>
