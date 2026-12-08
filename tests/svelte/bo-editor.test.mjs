import assert from 'node:assert/strict';
import test from 'node:test';
import { editableBoCatalogue, reconcileBoEditor } from '../../bo/src/lib/modules/menus/bo-editor.ts';
const entry=(resource,path=('/'+resource),action='list')=>({resource,path,action,label:{fr:resource,en:resource}});
test('editor uses installed declarations, not every ACL or a central list',()=>{
  const catalogue=editableBoCatalogue([entry('settings'),entry('future','/new'),entry('not_installed'),entry('technical','/technical','edit')],['native.settings','native.future','native.permission_without_link','native.technical']);
  assert.deepEqual([...catalogue.keys()],['native.settings','native.future']);
});
test('new entries join existing configured tree and unavailable entries retain their positions',()=>{
  const group={id:1,parent:null,position:0,kind:'group',target:null,labels:{en:'Administration'}};
  const known={id:2,parent:1,position:0,kind:'route',target:'native.settings',labels:{}};
  const retired={id:3,parent:1,position:1,kind:'route',target:'native.retired',labels:{}};
  const catalogue=editableBoCatalogue([entry('settings'),entry('future')],['native.settings','native.future']);
  const result=reconcileBoEditor([group,known,retired],catalogue);
  assert.deepEqual(result.slice(0,3),[group,known,retired]);
  assert.deepEqual(result[3],{id:4,parent:null,position:1,kind:'route',target:'native.future',labels:{}});
  assert.deepEqual(reconcileBoEditor(result,catalogue),result);
});
test('ambiguous resource identities never select an arbitrary declaration',()=>{
  assert.equal(editableBoCatalogue([entry('same','/a'),entry('same','/b'),entry('same','/c')],['native.same']).size,0);
});
