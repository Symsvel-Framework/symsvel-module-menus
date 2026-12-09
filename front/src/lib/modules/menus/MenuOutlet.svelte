<script lang="ts">
  import { resolve } from '$app/paths';
  import type { Path } from '$app/types';
  import { generatedTranslation } from '../../i18n/generated-translations';
  import { fetchMenu } from './public-menu';
  import { renderTree, type RenderNode } from './public-tree';
  let {locale,placement,label}: {locale:string;placement:string;label?:string}=$props();
  let raw=$state<unknown>([]);
  const nodes=$derived(renderTree(raw,key=>generatedTranslation(locale,key)));
  const navigationLabel=$derived(label??generatedTranslation(locale,'front.menus.navigation')??'');
  $effect(()=>{
    const requestedLocale=locale,requestedPlacement=placement;
    const controller=new AbortController();
    raw=[];
    void fetchMenu(requestedLocale,requestedPlacement,controller.signal).then(result=>{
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
          {#if item.href}
            <a href={item.kind==='external'?item.href:resolve(item.href as Path)}>{item.label}</a>
          {:else}
            <span>{item.label}</span>
          {/if}
          {#if item.children.length}{@render entries(item.children)}{/if}
        </li>
      {/if}
    {/each}
  </ul>
{/snippet}
{#if nodes.length}
  <nav class="menu-outlet" aria-label={navigationLabel} data-menu-placement={placement}>
    {@render entries(nodes)}
  </nav>
{/if}
<style>
  .menu-outlet ul{list-style:none;padding-inline-start:1rem;margin:0}
  .menu-outlet > ul{padding:0}
  .menu-outlet li{padding-block:0.25rem}
  .menu-outlet a{color:inherit;text-underline-offset:0.18em}
  .separator hr{border:0;border-top:1px solid currentColor;opacity:0.3}
</style>
