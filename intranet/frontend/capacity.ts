export function upcoming<T extends {end:string, date:string}>(slots:T[],now=new Date()){
 const opts={timeZone:'Asia/Bangkok'} as const
 const date=now.toLocaleDateString('sv-SE',opts)
 const time=now.toLocaleTimeString('en-GB',opts).slice(0,5)
 return slots.filter(s=>s.date===date&&s.end>time)
}
