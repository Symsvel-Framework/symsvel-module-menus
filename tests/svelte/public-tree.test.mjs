import assert from 'node:assert/strict';
import test from 'node:test';
import { renderTree,safeHref } from '../../front/src/lib/modules/menus/public-tree.ts';
import { readFileSync } from 'node:fs';
const node=(id,parent,kind,label,href=null,block=[],labelKey=null)=>({id,parent,kind,label,href,block,labelKey});
test('runtime tree hides unsafe links and empty groups, keeps translated module block',()=>{
  const data=[node(1,null,'group','Resources'),node(2,1,'page','Help','/pages/en/help'),node(3,1,'external','Bad','javascript:alert(1)'),node(4,null,'module',null,null,[node(1,null,'route',null,'/blog',[],'front.blog.list')],'front.blog.title'),node(5,null,'group','Empty'),node(6,5,'route','Bad','//evil.test')];
  const output=renderTree(data,key=>({'front.blog.title':'Blog','front.blog.list':'Articles'})[key]??null);
  assert.deepEqual(output.map(n=>n.id),[1,4]);
  assert.deepEqual(output[0].children.map(n=>n.id),[2]);
  assert.equal(output[1].children[0].href,'/blog');
  assert.equal(safeHref('https://user:pass@example.com',true),null);
  assert.equal(safeHref('/a/../b',false),null);
  assert.equal(safeHref('https://example.com',true),'https://example.com/');
});
test('malformed, duplicate and excessive depth are bounded',()=>{
  assert.deepEqual(renderTree([node(1,null,'group','A'),node(1,null,'group','B')],()=>null),[]);
  assert.deepEqual(renderTree([node(1,2,'group','A'),node(2,1,'group','B')],()=>null),[]);
  assert.deepEqual(renderTree([node(1,null,'group','A'),node(2,1,'page','Page','/p')],()=>null,1),[]);
});
test('App and Front share exact public tree implementation and FR/EN navigation labels',()=>{
  assert.equal(readFileSync(new URL('../../app/src/lib/modules/menus/public-tree.ts',import.meta.url),'utf8'),readFileSync(new URL('../../front/src/lib/modules/menus/public-tree.ts',import.meta.url),'utf8'));
  for(const scope of ['app','front'])for(const locale of ['fr','en']){
    const source=readFileSync(new URL('../../'+scope+'/src/lib/translations/'+locale+'.ts',import.meta.url),'utf8').trim();
    assert.ok(JSON.parse(source.slice(15,-10)).navigation);
  }
});

test('BO host probe intersection hides routes absent from the current host and entire empty blocks',()=>{
  const data=[node(1,null,'route','Allowed','/allowed'),node(2,null,'route','Denied','/denied'),node(3,null,'module','Block',null,[node(1,null,'route','Hidden','/denied')])];
  assert.deepEqual(renderTree(data,()=>null,32,href=>href==='/allowed').map(n=>n.id),[1]);
  assert.equal(readFileSync(new URL('../../bo/src/lib/modules/menus/public-tree.ts',import.meta.url),'utf8'),readFileSync(new URL('../../front/src/lib/modules/menus/public-tree.ts',import.meta.url),'utf8'));
});
