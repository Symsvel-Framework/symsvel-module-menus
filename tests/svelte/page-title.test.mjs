import assert from 'node:assert/strict';
import test from 'node:test';
import {pageTitle} from '../../bo/src/lib/modules/menus/page-title.ts';

test('editorial labels are exact-language and never fall back to technical identities',()=>{
  const page={id:'a'.repeat(32),kind:'legal',content_key:'gdpr.privacy_policy',titles:{fr:'Confidentialité',en:'Privacy'}};
  assert.equal(pageTitle(page,'fr'),'Confidentialité');
  assert.equal(pageTitle(page,'en'),'Privacy');
  assert.equal(pageTitle(page,'de'),'gdpr.privacy_policy');
  assert.equal(pageTitle({...page,titles:undefined},'fr'),'gdpr.privacy_policy');
  assert.equal(pageTitle({...page,content_key:null,titles:{fr:'   '}},'fr'),null);
  assert.equal(pageTitle({...page,content_key:null,titles:undefined},'fr'),null);
  assert.equal(pageTitle({...page,content_key:null,titles:{fr:'Titre'}},'en'),null);
});
