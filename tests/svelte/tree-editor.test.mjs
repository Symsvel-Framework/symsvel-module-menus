import assert from 'node:assert/strict';
import test from 'node:test';
import { normalize, parents, move, reparent, remove, append, canDrop, dropBranch } from '../../bo/src/lib/modules/menus/tree-editor.ts';
const item=(id,parent,position,kind='page')=>({id,parent,position,kind,target:null,labels:{}});
test('move and reparent retain descendants and opaque module blocks',()=>{
  let tree=normalize([item(3,1,1,'module'),item(4,null,1),item(1,null,0,'group'),item(2,1,0)]);
  assert.deepEqual(tree.map(x=>x.id),[1,2,3,4]);
  assert.deepEqual(move(tree,3,-1).map(x=>x.id),[1,3,2,4]);
  assert.deepEqual(parents(tree,1).map(x=>x.id),[]);
  assert.deepEqual(parents(tree,4).map(x=>x.id),[1]);
  assert.deepEqual(reparent(tree,1,2),tree);
  assert.deepEqual(reparent(tree,4,3),tree);
  tree=reparent(tree,3,null);
  assert.deepEqual(tree.map(x=>x.id),[1,2,4,3]);
  assert.deepEqual(remove(tree,1).map(x=>x.id),[4,3]);
  assert.equal(append(tree,'group',null,{en:'Group'}).length,5);
});

test('drop branch before, after, inside and root; refuse cycles and opaque parents',()=>{
  const initial=normalize([item(1,null,0,'group'),item(2,1,0,'page'),item(3,null,1,'module'),item(4,null,2,'group'),item(5,4,0,'page')]);
  assert.equal(canDrop(initial,1,2,'after'),false);
  assert.equal(canDrop(initial,1,3,'inside'),false);
  assert.equal(canDrop(initial,1,99,'before'),false);
  assert.deepEqual(dropBranch(initial,1,2,'inside'),initial);
  let next=dropBranch(initial,4,1,'before');
  assert.deepEqual(next.map(x=>x.id),[4,5,1,2,3]);
  assert.equal(canDrop(next,1,4,'inside'),false);
  assert.equal(canDrop(next,1,5,'after'),false);
  assert.equal(canDrop(next,3,5,'inside'),false);
  assert.deepEqual(dropBranch(next,1,4,'inside'),next);
  next=dropBranch(next,3,5,'after');
  assert.deepEqual(next.map(x=>x.id),[4,5,3,1,2]);
  assert.equal(next.find(x=>x.id===3).parent,4);
  next=dropBranch(next,1,null,'root');
  assert.deepEqual(next.map(x=>x.id),[4,5,3,1,2]);
  assert.equal(next.find(x=>x.id===1).parent,null);
  assert.equal(next.find(x=>x.id===2).parent,1);
  assert.equal(initial.find(x=>x.id===1).parent,null);
});
