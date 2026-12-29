<script lang="ts">
  import { resolve } from '$app/paths';
  import { page } from '$app/state';
  import type { Path } from '$app/types';
  import { generatedTranslation } from '../../i18n/generated-translations';
  import { fetchAuthenticatedMenu } from './authenticated-menu';
  import type { Snippet } from 'svelte';
  import fr from '../../translations/menus/fr';
  import en from '../../translations/menus/en';
  import { renderTree, type RenderNode } from './public-tree';
  import { completeNativeSidebar, nativeSidebarWire, type NativeSidebarEntry } from './native-sidebar';
  let {locale,placement,label,actorId,revision=0,allowedPaths,nativeEntries,fallback}: {locale:string;placement:string;label?:string;actorId:number;revision?:number;allowedPaths:readonly string[];nativeEntries?:readonly NativeSidebarEntry[];fallback?:Snippet}=$props();
  let raw=$state<unknown>([]);
  let expanded=$state<number[]>([]);
  const collapsible=$derived(placement==='shell.sidebar'||placement==='sidebar');
  function active(item:RenderNode):boolean {
    if(!item.href||item.kind==='external')return false;
    const path=resolve(item.href as Path);
    return page.url.pathname===path||(path!=='/'&&page.url.pathname.startsWith(path+'/'));
  }
  function containsActive(items:RenderNode[]):boolean {
    return items.some(item=>active(item)||containsActive(item.children));
  }
  function toggleGroup(id:number) {
    expanded=expanded.includes(id)?expanded.filter(value=>value!==id):[...expanded,id];
  }
  // Hosts predating the native sidebar contract retain their existing behavior.
  const native=$derived(nativeEntries?.filter(entry=>allowedPaths.includes(entry.path)));
  const projected=$derived(renderTree(native===undefined?raw:nativeSidebarWire(raw,native),key=>generatedTranslation(locale,key),32,href=>allowedPaths.includes(href)));
  const nodes=$derived(native===undefined||!projected.length?projected:completeNativeSidebar(projected,native));
  const navigationLabel=$derived(label??generatedTranslation(locale,'bo.menus.navigation')??(locale.toLowerCase().startsWith('fr')?fr.navigation:en.navigation));
  $effect(()=>{
    const requestedLocale=locale,requestedPlacement=placement;
    void revision;
    const actor=actorId;
    const controller=new AbortController();
    raw=[];
    if(!Number.isSafeInteger(actor)||actor<1)return ()=>controller.abort();
    void fetchAuthenticatedMenu(requestedLocale,requestedPlacement,controller.signal).then(result=>{
      if(!controller.signal.aborted)raw=result;
    }).catch(()=>{if(!controller.signal.aborted)raw=[];});
    return ()=>controller.abort();
  });
</script>

{#snippet entries(items:RenderNode[])}
  <ul>
    {#each items as item (item.id)}
      {#if item.kind==='separator'}
        <li class="separator" aria-hidden="true"><hr/></li>
      {:else}
        <li>
          {#if collapsible&&item.kind==='group'}
            {@const selected=containsActive(item.children)}
            {@const open=selected||expanded.includes(item.id)}
            <button type="button" class="menu-group bo-cluster bo-u-between bo-u-gap-2" aria-expanded={open} aria-disabled={selected||undefined} onclick={()=>{if(!selected)toggleGroup(item.id);}}>
              <span>{item.label}</span><span aria-hidden="true">{open?'▾':'▸'}</span>
            </button>
            {#if open}{@render entries(item.children)}{/if}
          {:else}
            {#if item.href}
              <a href={item.kind==='external'?item.href:resolve(item.href as Path)} aria-current={active(item)?'page':undefined}>{item.label}</a>
            {:else}
              <span>{item.label}</span>
            {/if}
            {#if item.children.length}{@render entries(item.children)}{/if}
          {/if}
        </li>
      {/if}
    {/each}
  </ul>
{/snippet}
{#if nodes.length}
  <nav class="menu-outlet" aria-label={navigationLabel} data-menu-placement={placement}>
    {@render entries(nodes)}
  </nav>
{:else if fallback}
  {@render fallback()}
{/if}
<style>
  .menu-outlet ul{list-style:none;padding-inline-start:var(--bo-space-8);margin:0}
  .menu-outlet > ul{padding:0}
  .menu-outlet li{padding-block:var(--bo-space-1)}
  .menu-outlet a{color:inherit;text-underline-offset:0.18em}
  .menu-group{flex-wrap:nowrap;width:100%;padding:var(--bo-space-1-5) 0;background:none;border:0;color:inherit;font:inherit;font-weight:var(--bo-font-weight-medium);text-align:start;cursor:pointer}
  .menu-group[aria-disabled=true]{cursor:default}
  .menu-outlet a[aria-current=page]{font-weight:var(--bo-font-weight-bold)}
  .separator hr{border:0;border-top:1px solid currentColor;opacity:0.3}
</style>
