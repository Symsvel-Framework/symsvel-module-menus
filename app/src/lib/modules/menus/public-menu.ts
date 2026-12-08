import { api } from '../../api/client';
export async function fetchMenu(locale:string,placement:string,signal:AbortSignal):Promise<unknown>{
  if(!/^[a-z]{2,4}$/.test(locale)||placement.length>160||!/^[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*$/.test(placement))return [];
  const path='/apiopen/menus/app/'+encodeURIComponent(locale)+'/'+encodeURIComponent(placement);
  return (await api<{data:unknown}>(path,{public:true,signal,cache:'no-store'})).data;
}
