const messages=JSON.parse(document.body.dataset.messages||'{}');
export const t=(message)=>messages[message]??message;
const openMenu=()=>document.querySelector('[data-language-menu][open]');
document.addEventListener('click',event=>{const menu=openMenu();if(menu&&!menu.contains(event.target))menu.open=false;});
document.addEventListener('keydown',event=>{
  const menu=openMenu();
  if(!menu)return;
  if(event.key==='Escape'){event.preventDefault();menu.open=false;menu.querySelector('summary').focus();}
  if(['ArrowDown','ArrowUp'].includes(event.key)){
    const options=[...menu.querySelectorAll('[data-lang]')];
    const index=options.indexOf(document.activeElement);
    event.preventDefault();
    options[(index+(event.key==='ArrowDown'?1:-1)+options.length)%options.length].focus();
  }
});
