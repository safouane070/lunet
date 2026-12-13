document.documentElement.classList.add('js');
// The vision SDK's optional performance logger must not send visitor telemetry.
// Keep this match narrow; application requests and the strict CSP remain intact.
const siteFetch=globalThis.fetch?.bind(globalThis);
if(siteFetch)globalThis.fetch=(input,options)=>{
  try{
    const url=new URL(input instanceof Request?input.url:String(input),location.href);
    if(url.origin==='https://odml.pa.googleapis.com'&&url.pathname==='/v1/log')return Promise.resolve(new Response(null,{status:204}));
  }catch{}
  return siteFetch(input,options);
};
