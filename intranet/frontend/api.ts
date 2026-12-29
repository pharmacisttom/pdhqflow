export async function api(path:string,data?:any):Promise<any>{
 const token=document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')!
 const [route,query='']=path.split('?')
 const params=new URLSearchParams(query)
 params.set('__qflow_route','api/v1/'+route)
 const res=await fetch('./index.php?'+params.toString(),{method:data===undefined?'GET':'POST',cache:'no-store',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':token.content},body:JSON.stringify(data)})
 const json=await res.json().catch(()=>null)
 if(!res.ok||!json)throw new Error(res.status===419?'เซสชันหมดอายุ โปรดโหลดหน้าใหม่':Object.values(json?.errors??{}).flat()[0]||json?.message||'ไม่สามารถเชื่อมต่อระบบได้')
 if(json.csrf)token.content=json.csrf
 return json
}
