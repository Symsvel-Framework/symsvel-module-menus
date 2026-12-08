import assert from 'node:assert/strict';
import test from 'node:test';
import { renderTree } from '../../bo/src/lib/modules/menus/public-tree.ts';
import { nativeSidebarWire, completeNativeSidebar } from '../../bo/src/lib/modules/menus/native-sidebar.ts';

const node=(id,parent,kind,label,href=null)=>({id,parent,kind,label,href,labelKey:null,block:[]});
const native=[{path:'/settings',label:'Settings'},{path:'/menus',label:'Menus'},{path:'/new-module',label:'New module'}];
const project=raw=>completeNativeSidebar(renderTree(nativeSidebarWire(raw,native),()=>null),native);

test('configured groups and order remain, newly installed modules are appended with native labels',()=>{
  const output=project([node(1,null,'group','Administration'),node(2,1,'route','Custom label','/menus'),node(3,1,'route','Wrong label','/settings')]);
  assert.deepEqual(output.map(n=>n.label),['Administration','New module']);
  assert.deepEqual(output[0].children.map(n=>n.label),['Menus','Settings']);
  assert.equal(output[1].href,'/new-module');
  assert.ok(output[1].id<0);
});
test('denied, removed, duplicated and arbitrary links never enter native BO navigation',()=>{
  const output=project([node(1,null,'group','Allowed'),node(2,1,'route','Menus','/menus'),node(3,null,'route','Duplicate','/menus'),node(4,null,'route','Denied','/denied'),node(5,null,'external','External','https://example.test'),node(6,null,'page','Editorial','/pages/en/help'),node(7,null,'group','Empty'),node(8,7,'route','Removed','/removed')]);
  assert.deepEqual(output.map(n=>n.label),['Allowed','Settings','New module']);
  assert.deepEqual(output[0].children.map(n=>n.href),['/menus']);
});
test('empty or invalid compositions retain the entire current native list',()=>{
  for(const raw of [[],[node(1,null,'group','A'),node(1,null,'group','B')]]){
    assert.deepEqual(project(raw).map(n=>n.href),native.map(n=>n.path));
  }
});

test('symbolic references resolve only through installed declarations, not supplied hrefs',()=>{
  const entries=[{key:'native.future_module',path:'/actual',label:'Future'},{key:'native.settings',path:'/settings',label:'Settings'}];
  const data=[{...node(1,null,'route','Wrong','/untrusted'),nativeKey:'native.future_module'},{...node(2,null,'route','Wrong','/settings'),nativeKey:'native.absent'}];
  const output=completeNativeSidebar(renderTree(nativeSidebarWire(data,entries),()=>null),entries);
  assert.deepEqual(output.map(n=>[n.id,n.href,n.label]),[[1,'/actual','Future'],[-1,'/settings','Settings']]);
});
