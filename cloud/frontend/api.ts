export async function api(path:string,data?:any,headers?:Record<string,string>):Promise<any>{
 const token=document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')!
 const res=await fetch('./api/v1/'+path,{method:data===undefined?'GET':'POST',cache:'no-store',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':token.content,...headers},body:data===undefined?undefined:JSON.stringify(data)})
 const json=await res.json().catch(()=>null)
 if(!res.ok||!json){const e:any=new Error(res.status===419?'เซสชันหมดอายุ โปรดโหลดหน้าใหม่':Object.values(json?.errors??{}).flat()[0]||json?.message||'ไม่สามารถเชื่อมต่อระบบได้');e.status=res.status;throw e}
 if(json.csrf)token.content=json.csrf
 return json
}
