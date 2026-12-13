const reduced=window.matchMedia('(prefers-reduced-motion: reduce)');
const header=document.querySelector('.header');
// A class toggle is cheap enough per scroll event; also run once so a page restored mid-scroll starts solid.
const markScrolled=()=>header?.classList.toggle('is-scrolled',scrollY>20);
window.addEventListener('scroll',markScrolled,{passive:true});markScrolled();
if(!reduced.matches){
  const observer=new IntersectionObserver(entries=>{
    for(const entry of entries){
      if(!entry.isIntersecting)continue;
      if(entry.target.matches('[data-stagger]')){
        entry.target.querySelectorAll('.product-card').forEach((card,index)=>card.animate([{opacity:.35,transform:'translateY(20px)'},{opacity:1,transform:'translateY(0)'}],{duration:550,delay:Math.min(index,3)*70,easing:'cubic-bezier(.23,1,.32,1)'}));
      }else entry.target.animate([{clipPath:'inset(8% 6%)',filter:'saturate(.5)'},{clipPath:'inset(0)',filter:'saturate(1)'}],{duration:1000,easing:'cubic-bezier(.23,1,.32,1)'});
      observer.unobserve(entry.target);
    }
  },{threshold:.15});
  document.querySelectorAll('[data-stagger],[data-editorial-image]').forEach(element=>observer.observe(element));
}
