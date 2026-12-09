import { boApi } from '../../api/session';
export async function fetchAuthenticatedMenu(locale:string,placement:string,signal:AbortSignal):Promise<unknown>{
  if(!/^[a-z]{2,4}$/.test(locale)||placement.length>160||!/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*$/.test(placement))return [];
  const response=await boApi<{data:{configured:boolean;items:unknown}}>('/apibo/menus/runtime/'+locale+'/'+encodeURIComponent(placement),{signal,cache:'no-store'});
  return response.data?.configured===true?response.data.items:[];
}
