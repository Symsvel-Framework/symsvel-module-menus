import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
const source=readFileSync(new URL('../../bo/src/routes/menus/+page.svelte',import.meta.url),'utf8');
test('native administration only uses fixed slots and shared translation context',()=>{
  assert.match(source,/AdminLanguageBar/);
  assert.match(source,/setTranslationLanguage/);
  assert.match(source,/declaredBoNavigation\(\)/);
  assert.match(source,/reconcileBoEditor/);
  assert.match(source,/visibleScopes/);
  assert.match(source,/detail\.toggleable/);
  assert.match(source,/definitions\.canToggle/);
  assert.doesNotMatch(source,/method:'POST'|\/apibo\/menus\/placements|\/apibo\/menus\/definitions/);
});
test('native entries and content associations cannot be removed through ancestor removal',()=>{
  assert.match(source,/descendants\(items,item\.id\)/);
  assert.match(source,/protectedEntry\(entry\)\|\|entry\.kind==='page'/);
  assert.match(source,/!removable\(item\)/);
  assert.match(source,/!protectedEntry\(item\)/);
});
test('native administration strings are present in FR and EN',()=>{
  const keys=['nativeHint','enabled','disabledHint','contentHint','unsaved','rowDragHint'];
  for(const locale of ['fr','en']){
    const dict=JSON.parse(readFileSync(new URL('../../bo/src/lib/translations/'+locale+'.ts',import.meta.url),'utf8').trim().slice(15,-10));
    for(const key of keys)assert.ok(dict[key],locale+':'+key);
  }
});

test('editorial metadata reuses the bounded Contents catalogue without editing content',()=>{
  assert.match(source,/pageTitle\(editorial,locale\)/);
  assert.match(source,/boApi<\{data:Page\[\]\}>\('\/apibo\/contents'/);
  assert.match(source,/result\.length===100/);
  assert.match(source,/loadPages\(pageCursor\)/);
});

test('native editor uses a root-only group model, drag handles and actual multilingual setting',()=>{
  assert.match(source,/\{#if definitions\.multilingual\}<AdminLanguageBar/);
  assert.match(source,/const primary=languages\.find\(l=>l\.primary\)/);
  assert.match(source,/\{#if item\.kind!=='group'&&item\.kind!=='separator'\}<label class="bo-label">/);
  assert.ok(source.indexOf('<div class="entry bo-cluster bo-u-between">')<source.indexOf('{#each items as item'));
  assert.match(source,/class="drag-handle" draggable=/);
  assert.doesNotMatch(source,/onclick=\{\(\)=>items=move/);
});

test('native row drops retain stable geometry and keyboard destinations are separate',()=>{
  assert.match(source,/ondragover=\{event=>previewRow\(event,item\.id\)\}/);
  assert.match(source,/ondrop=\{event=>dropRow\(event,item\.id\)\}/);
  assert.match(source,/rowDropPosition\(items,dragging,id/);
  assert.match(source,/\{#if dragging!==null&&!pointerDrag\}/);
  assert.match(source,/ondragend=\{clearDrag\}/);
  assert.match(source,/class="root-drop"/);
});

test('native BO editor composes the host panels and controls without a local palette',()=>{
  assert.match(source,/class="panel bo-panel bo-stack bo-u-gap-4 bo-u-p-5"/);
  assert.match(source,/<input\s+class="bo-control"/);
  assert.match(source,/<select\s+class="bo-control"/);
  assert.match(source,/<input\s+type="checkbox"/);
  assert.doesNotMatch(source.split('<style>')[1],/min-height:var\(--bo-control-height\)/);
  assert.doesNotMatch(source.split('<style>')[1],/#[0-9a-f]{3,8}\b/i);
});
