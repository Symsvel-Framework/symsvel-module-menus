import fr from '../../translations/menus/fr';
import en from '../../translations/menus/en';
import { generatedTranslation } from '../../i18n/generated-translations';
import { ApiError } from '../../api/client';
import type { Item } from './tree-editor';

export const scopes = ['bo','app','front'] as const;
export type Scope = typeof scopes[number];
export type MenuRow = {id:string; menu_scope:Scope; menu_key:string; generation:number};
export type MenuDetail = {id:string; scope:Scope; key:string; generation:number; items:Item[]};
export type Definition = {scope:Scope; key:string; labelKey:string;adminLabelKey?:string|null};
export type Placement = Definition & {assignment:{menu_id:string|null; generation:number}};
export type Definitions = {placements:Placement[]; routes:Definition[]; blocks:Definition[]};
export type Language = {iso_code:string; name:string};
export type {Page} from './page-title';

export function label(language:string|null,key:string):string {
  const base=language?.toLowerCase().split(/[-_]/)[0] === 'fr' ? fr : en;
  let value:unknown=base;
  for(const part of key.split('.')) value=typeof value==='object' && value!==null ? (value as Record<string,unknown>)[part] : null;
  return generatedTranslation(language,'bo.menus.'+key) ?? (typeof value==='string'?value:key);
}
export function definitionLabel(language:string|null,definition:Definition):string {
  const key=definition.adminLabelKey??definition.labelKey;
  return key.startsWith('bo.') ? generatedTranslation(language,key) ?? definition.key : definition.key;
}
export function errorKey(error:unknown):string {
  if(error instanceof ApiError) {
    const keys:Record<number,string>={400:'invalid_request',401:'unauthorized',403:'forbidden',404:'not_found',409:'conflict'};
    return 'errors.'+(keys[error.status]??'unavailable');
  }
  return 'errors.unavailable';
}

export type NativePlacement = Definition & {toggleable:boolean};
export type NativeDetail = {scope:Scope;key:string;enabled:boolean;toggleable:boolean;generation:number;placementGeneration:number;legacyTopbar:boolean;items:Item[]};
export type NativeDefinitions = {placements:NativePlacement[];routes:Definition[];blocks:Definition[];boReferences:string[];canEdit:boolean;canToggle:boolean};
