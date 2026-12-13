const messages=JSON.parse(document.body.dataset.messages||'{}');
export const t=(message)=>messages[message]??message;
const menu=document.querySelector('[data-language-menu]');
document.addEventListener('click',event=>{if(menu&&!menu.contains(event.target))menu.open=false;});
document.addEventListener('keydown',event=>{
  if(event.key==='Escape'&&menu?.open){menu.open=false;menu.querySelector('summary').focus();}
  if(menu?.open&&['ArrowDown','ArrowUp'].includes(event.key)){
    const options=[...menu.querySelectorAll('[data-lang]')];
    const index=options.indexOf(document.activeElement);
    event.preventDefault();
    options[(index+(event.key==='ArrowDown'?1:-1)+options.length)%options.length].focus();
  }
});
