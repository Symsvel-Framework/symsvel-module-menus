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
  const keys=['nativeHint','enabled','disabledHint','contentHint','unsaved'];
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
