import assert from 'node:assert/strict';
import test from 'node:test';
import { normalize, parents, move, reparent, remove, append } from '../../bo/src/lib/modules/menus/tree-editor.ts';
const item=(id,parent,position,kind='page')=>({id,parent,position,kind,target:null,labels:{}});
test('move and reparent retain descendants and opaque module blocks',()=>{
  let tree=normalize([item(3,1,1,'module'),item(4,null,1),item(1,null,0,'group'),item(2,1,0)]);
  assert.deepEqual(tree.map(x=>x.id),[1,2,3,4]);
  assert.deepEqual(move(tree,3,-1).map(x=>x.id),[1,3,2,4]);
  assert.deepEqual(parents(tree,1).map(x=>x.id),[4]);
  assert.deepEqual(reparent(tree,1,2),tree);
  assert.deepEqual(reparent(tree,4,3),tree);
  tree=reparent(tree,3,null);
  assert.deepEqual(tree.map(x=>x.id),[1,2,4,3]);
  assert.deepEqual(remove(tree,1).map(x=>x.id),[4,3]);
  assert.equal(append(tree,'group',null,{en:'Group'}).length,5);
});
