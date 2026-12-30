/* Progressive enhancements: no business permissions or account secrets are stored here. */
(() => {
 'use strict';
 const all=(s,r=document)=>[...r.querySelectorAll(s)], one=(s,r=document)=>r.querySelector(s);
 const el=(tag,text,cls)=>{const n=document.createElement(tag);if(text!==undefined)n.textContent=text;if(cls)n.className=cls;return n;};
 const button=(text,fn,cls='btn')=>{const b=el('button',text,cls);b.type='button';b.addEventListener('click',fn);return b;};
 const visible=n=>!!(n.getClientRects().length)&&!n.closest('[hidden]');
 const storage={get(k){try{return JSON.parse(sessionStorage.getItem(k));}catch{return null;}},set(k,v){try{sessionStorage.setItem(k,JSON.stringify(v));}catch{}},remove(k){try{sessionStorage.removeItem(k);}catch{}}};
 const prefix='fi-ux:'+ (document.body.dataset.user||'guest')+':';
 const normal=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
 function message(text){let n=one('#ux-status');if(!n){n=el('p',undefined,'flash');n.id='ux-status';n.setAttribute('role','status');(one('main')||document.body).prepend(n);}n.textContent=text;}
 function dialog(title,text){const d=el('dialog',undefined,'ux-dialog');const close=button('Cerrar',()=>d.close(),'btn ux-dialog-close');d.append(close,el('h2',title),el('p',text));document.body.append(d);d.addEventListener('close',()=>d.remove());d.addEventListener('click',e=>{if(e.target===d&& (e.clientX<d.getBoundingClientRect().left||e.clientX>d.getBoundingClientRect().right))d.close();});d.showModal();close.focus();}
 window.fiShowDetails=dialog;
 const menu=one('#menu-lateral'), trigger=one('#btn-menu-movil'),scrim=one('.menu-scrim');
 if(menu&&trigger){
   const mq=matchMedia('(max-width:899px)');let opened=false,desktopClosed=false;
   const drawer=()=>mq.matches||document.body.classList.contains('portal-minimal');
   function sync(){const hidden=drawer()?!opened:desktopClosed;menu.inert=hidden;menu.setAttribute('aria-hidden',String(hidden));trigger.setAttribute('aria-expanded',String(!hidden));trigger.setAttribute('aria-label',hidden?'Abrir menú':'Cerrar menú');menu.classList.toggle('abierto',drawer()&&opened);document.body.classList.toggle('nav-collapsed',!drawer()&&desktopClosed);scrim.hidden=!(drawer()&&opened);}
   function close(){opened=false;sync();trigger.focus();}
   trigger.addEventListener('click',()=>{if(drawer())opened=!opened;else desktopClosed=!desktopClosed;sync();if(drawer()&&opened)one('button,a',menu)?.focus();});
   scrim.addEventListener('click',close);mq.addEventListener('change',()=>{opened=false;sync();});
   document.addEventListener('keydown',e=>{if(!drawer()||!opened)return;if(e.key==='Escape'){e.preventDefault();close();}if(e.key==='Tab'){const nodes=[trigger,...all('a,button',menu).filter(visible)];let i=nodes.indexOf(document.activeElement);if(e.shiftKey&&i<=0){e.preventDefault();nodes.at(-1).focus();}else if(!e.shiftKey&&i===nodes.length-1){e.preventDefault();trigger.focus();}}});sync();
 }
 all('.pestana.activa').forEach(n=>n.setAttribute('aria-current','page'));
 all('input[type=search],input[placeholder],textarea[placeholder]').forEach(n=>{if(!n.labels?.length&&!n.hasAttribute('aria-label'))n.setAttribute('aria-label',n.placeholder);});
 // Existing modal panels gain focus management, Escape, and outside dismissal.
 all('[id^="modal-"]').filter(n=>n.tagName!=='DIALOG'&&n.style.position==='fixed').forEach(panel=>{
   document.body.append(panel);
   let wasOpen=false,previous=null;const box=panel.firstElementChild;if(!box)return;
   box.setAttribute('role','dialog');box.setAttribute('aria-modal','true');box.setAttribute('aria-label',one('h2,h3',box)?.textContent||'Ventana de información');box.tabIndex=-1;
   function check(){const open=getComputedStyle(panel).display!=='none';if(open===wasOpen)return;wasOpen=open;if(open){previous=document.activeElement;(all('button,input,select,textarea,a',box).find(visible)||box).focus();}else previous?.focus();}
   new MutationObserver(check).observe(panel,{attributes:true,attributeFilter:['style','class','hidden']});
   panel.addEventListener('click',e=>{if(e.target===panel)panel.style.display='none';});
   panel.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();panel.style.display='none';}if(e.key==='Tab'){const list=all('button,input,select,textarea,a,[tabindex="0"]',box).filter(visible);if(!list.length){e.preventDefault();return;}if(e.shiftKey&&document.activeElement===list[0]){e.preventDefault();list.at(-1).focus();}else if(!e.shiftKey&&document.activeElement===list.at(-1)){e.preventDefault();list[0].focus();}}});
 });
 // Responsive tables preserve actual links/buttons and do not duplicate IDs.
 all('table.tabla').forEach(table=>{const heads=all('thead th',table);if(!heads.length)return;if(table.dataset.noCards===undefined)table.classList.add('ux-card-table');all('tbody tr',table).forEach(row=>all('td',row).forEach((cell,i)=>cell.dataset.label=heads[i]?.textContent.trim()||'Detalle'));if(table.dataset.noTools!==undefined)return;
   // A page with its own search keeps only that one: two search boxes over the same list confuse and hide each other's rows.
   if(all('input[type=search]',one('main')||document).some(n=>!n.closest('.ux-toolbar,table')))return;
   const rows=all('tbody tr',table);if(rows.length<2)return;const bar=el('div',undefined,'ux-toolbar'), searchLabel=el('label','Buscar en esta lista'), search=el('input');search.type='search';search.placeholder='Nombre, asunto o palabra clave';searchLabel.append(search);bar.append(searchLabel);
   const sortLabel=el('label','Ordenar por'),sort=el('select');sort.append(new Option('Orden original',''));if(table.dataset.noSort===undefined){heads.forEach((h,i)=>{if(!/acciones/i.test(h.textContent))sort.append(new Option(h.textContent.trim(),String(i)));});sortLabel.append(sort);bar.append(sortLabel);}
   const filters=[];heads.forEach((h,i)=>{if(!/^(rol|estado|programa|nivel)$/i.test(h.textContent.trim()))return;const values=[...new Set(rows.map(r=>r.cells[i]?.textContent.trim()).filter(Boolean))].sort();if(values.length<2)return;const label=el('label',h.textContent.trim()),s=el('select');s.append(new Option('Todos',''));values.forEach(v=>s.append(new Option(v,v)));label.append(s);bar.append(label);filters.push([s,i]);});
   const count=el('span',undefined,'ux-count');count.setAttribute('role','status');bar.append(count);const container=table.closest('.tabla-contenedor,.card,.tarjeta')||table;container.before(bar);let page=0;const pager=el('div',undefined,'ux-toolbar');const prev=button('Anterior',()=>{page--;render();}),next=button('Siguiente',()=>{page++;render();});pager.append(prev,next);container.after(pager);
   function render(){let ordered=rows.slice();if(sort.value!=='')ordered.sort((a,b)=>(a.cells[+sort.value]?.textContent||'').localeCompare(b.cells[+sort.value]?.textContent||'','es',{numeric:true}));ordered.forEach(r=>table.tBodies[0].append(r));const matched=ordered.filter(r=>normal(r.textContent).includes(normal(search.value))&&filters.every(([s,i])=>!s.value||r.cells[i]?.textContent.trim()===s.value));page=Math.max(0,Math.min(page,Math.ceil(matched.length/15)-1));rows.forEach(r=>r.hidden=true);matched.slice(page*15,page*15+15).forEach(r=>r.hidden=false);count.textContent=matched.length+' resultados'+(matched.length>15?' · Página '+(page+1):'');pager.hidden=matched.length<=15;prev.disabled=page===0;next.disabled=(page+1)*15>=matched.length;}
   [search,sort,...filters.map(x=>x[0])].forEach(n=>n.addEventListener('input',()=>{page=0;render();}));render();
 });
 // En el teléfono toda tabla de datos se lee como tarjetas: cada celda con el nombre de su columna, sin deslizar de lado (traza.css, «Teléfono»).
 // Quedan fuera los horarios (data-horario) y los documentos con formato propio. Un encabezado vacío no lleva etiqueta.
 all('main table').forEach(table=>{
   if(table.closest('.cns-doc,.cns-lienzo,[contenteditable],#plan-app')||table.matches('.dp-tabla,.tit-crono,[data-horario]'))return;
   const etiquetar=()=>{const fila=all('thead tr',table).pop(),heads=fila?[...fila.cells]:[];if(heads.length<2||heads.some(h=>h.colSpan>1))return;
     table.classList.add('ux-tarjetas');
     const nombres=heads.map(h=>{const leer=q=>{const c=h.cloneNode(true);all(q,c).forEach(n=>n.remove());return c.textContent.replace(/[↑↓▲▼⇅↕]/g,'').trim().replace(/\s+/g,' ');};return leer('button,.sr-only,.nav-sr,input,select')||leer('.sr-only,.nav-sr,input,select');});
     all('tbody tr,tfoot tr',table).forEach(row=>{if(row.closest('table')!==table)return;let i=0;[...row.cells].forEach(cell=>{const n=cell.colSpan>1?'':nombres[i]||'';i+=cell.colSpan;if(cell.dataset.etiqueta!==n)cell.dataset.etiqueta=n;cell.classList.toggle('ux-etiqueta-larga',n.length>13);cell.classList.toggle('ux-etiqueta-muy-larga',n.length>28);});});};
   etiquetar();const marco=table.parentElement,m=getComputedStyle(marco);if(table.classList.contains('ux-tarjetas')&&parseFloat(m.borderLeftWidth)&&parseFloat(m.paddingLeft)<8)marco.classList.add('ux-tarjetas-marco');
   new MutationObserver(etiquetar).observe(table,{childList:true,subtree:true});
 });
 // Searchable multi-select with normal touch targets; native select remains the form value.
 all('select[multiple]').forEach(select=>{const root=el('div'),search=el('input');search.type='search';search.placeholder='Buscar personas o programas';search.setAttribute('aria-label',search.placeholder);const list=el('div',undefined,'ux-check-options'),count=el('p','', 'ayuda-form');select.after(root);root.append(search,list,count);const pairs=[...select.options].map(opt=>{const label=el('label'),cb=el('input');cb.type='checkbox';cb.checked=opt.selected;label.append(cb,el('span',opt.text));list.append(label);cb.addEventListener('change',()=>{opt.selected=cb.checked;select.dispatchEvent(new Event('change',{bubbles:true}));update();});return{opt,label,cb};});function update(){pairs.forEach(p=>p.cb.checked=p.opt.selected);count.textContent=pairs.filter(p=>p.opt.selected).length+' seleccionados';}search.addEventListener('input',()=>pairs.forEach(p=>p.label.hidden=!normal(p.opt.text).includes(normal(search.value))));select.hidden=true;select.addEventListener('change',update);update();});
 // Listas largas (más de 12 opciones): UN SOLO control. Se escribe en el propio campo y ahí mismo se filtran las opciones; nunca se agrega
 // un cuadro de búsqueda aparte. El <select> sigue en el formulario, invisible debajo del campo: es el valor que se envía y se valida.
 function combo(select){
   const box=el('span',undefined,'ux-combo'),input=el('input'),list=el('div',undefined,'ux-combo-lista'),status=el('span','','sr-only');
   const n=combo.n=(combo.n||0)+1,name=select.getAttribute('aria-label')||[...(select.labels?.[0]?.childNodes||[])].filter(x=>x.nodeType===3||(x.nodeType===1&&!x.contains(select)&&!x.matches('small,p'))).map(x=>x.textContent).join(' ').replace(/\s+/g,' ').trim()||'Opciones';
   // El ancho se conserva: completo si la lista ocupaba su contenedor; si no, el que tenía.
   const w=select.offsetWidth,pw=select.parentElement.clientWidth;if(w&&w<pw*.9)box.style.width=Math.max(w,180)+'px';
   ['minWidth','maxWidth','flex'].forEach(p=>{if(select.style[p])box.style[p]=select.style[p];});
   input.type='text';input.autocomplete='off';input.spellcheck=false;input.setAttribute('autocapitalize','off');input.setAttribute('enterkeyhint','done');
   list.id='ux-combo-'+n;list.hidden=true;list.setAttribute('role','listbox');list.setAttribute('aria-label',name);status.setAttribute('role','status');
   for(const [k,v] of Object.entries({role:'combobox','aria-autocomplete':'list','aria-expanded':'false','aria-controls':list.id,'aria-label':name}))input.setAttribute(k,v);
   if(select.id){all('label[for="'+CSS.escape(select.id)+'"]').forEach(l=>{input.id='ux-combo-campo-'+n;l.htmlFor=input.id;});}
   if(select.hasAttribute('autofocus'))input.autofocus=true;
   select.before(box);box.append(input,select);(select.closest('dialog')||document.body).append(list,status);
   select.tabIndex=-1;select.setAttribute('aria-hidden','true');
   let items=[],active=-1,typed=false;
   const current=()=>select.selectedIndex>=0?select.options[select.selectedIndex]:null;
   const label=o=>o?o.text.replace(/\s+/g,' ').trim():'';
   const usable=o=>!o.hidden&&o.style.display!=='none'&&!o.closest('optgroup[hidden]');
   function sync(){
     const o=current(),empty=[...select.options].find(x=>x.value==='');
     if(list.hidden){input.value=o&&o.value!==''?label(o):'';input.title=input.value;}
     input.placeholder=empty?label(empty)||'Elige una opción':'Elige una opción';
     input.disabled=select.matches(':disabled');input.toggleAttribute('aria-required',select.required);if(select.required)input.setAttribute('aria-required','true');
     box.hidden=select.hidden||select.style.display==='none';
   }
   function place(){
     if(list.hidden)return;const r=input.getBoundingClientRect(),vh=window.visualViewport?visualViewport.height+visualViewport.offsetTop:innerHeight;
     if(!r.width||r.bottom<0||r.top>innerHeight){close();return;}
     const below=vh-r.bottom-10,above=r.top-10,up=below<180&&above>below;
     list.style.maxHeight=Math.max(120,Math.min(320,up?above:below))+'px';list.style.left=Math.max(6,Math.min(r.left,innerWidth-r.width-6))+'px';list.style.width=r.width+'px';
     list.style.top=up?'auto':r.bottom+3+'px';list.style.bottom=up?innerHeight-r.top+3+'px':'auto';
   }
   function mark(i,scroll=true){
     active=i;items.forEach((x,j)=>x.node.classList.toggle('activa',j===i));
     if(i>=0){input.setAttribute('aria-activedescendant',items[i].node.id);if(scroll)items[i].node.scrollIntoView({block:'nearest'});}else input.removeAttribute('aria-activedescendant');
   }
   function open(){
     if(input.disabled)return;const words=typed?normal(input.value).split(/\s+/).filter(Boolean):[];list.replaceChildren();items=[];let group=null;
     [...select.options].forEach(o=>{
       if(!usable(o))return;const g=o.parentElement.tagName==='OPTGROUP'?o.parentElement:null,text=normal(o.text+' '+(g?g.label:''));
       if(!words.every(p=>text.includes(p))||(words.length&&o.value===''))return;
       if(g&&g!==group)list.append(el('div',g.label,'ux-combo-grupo'));group=g;
       const node=el('div',label(o)||'—','ux-combo-opcion');node.id=list.id+'-'+items.length;node.setAttribute('role','option');node.setAttribute('aria-selected',String(o.selected));
       if(o.disabled||g?.disabled)node.setAttribute('aria-disabled','true');else node.addEventListener('click',()=>choose(o));
       items.push({o,node,off:o.disabled||!!g?.disabled});list.append(node);
     });
     if(!items.length)list.append(el('div','Ninguna opción coincide','ux-combo-grupo'));
     status.textContent=typed?(items.length===1?'1 opción':items.length+' opciones'):'';
     list.hidden=false;input.setAttribute('aria-expanded','true');list.scrollTop=0;place();
     mark(words.length?items.findIndex(x=>!x.off):items.findIndex(x=>x.o.selected));
   }
   function close(){list.hidden=true;typed=false;active=-1;input.setAttribute('aria-expanded','false');input.removeAttribute('aria-activedescendant');status.textContent='';sync();}
   function choose(o){
     const changed=!o.selected;if(changed)select.selectedIndex=[...select.options].indexOf(o);close();input.focus();close();
     if(changed){select.dispatchEvent(new Event('input',{bubbles:true}));select.dispatchEvent(new Event('change',{bubbles:true}));}
   }
   // Al salir sin elegir: si lo escrito es una opción completa se toma; si se borró todo, queda la opción vacía; si no, vuelve lo que había.
   function leave(){
     if(!typed){close();return;}const t=normal(input.value).replace(/\s+/g,' ').trim(),o=[...select.options].find(x=>usable(x)&&!x.disabled&&(t===''?x.value==='':normal(label(x))===t));
     const changed=o&&!o.selected;if(changed)select.selectedIndex=[...select.options].indexOf(o);close();
     if(changed){select.dispatchEvent(new Event('input',{bubbles:true}));select.dispatchEvent(new Event('change',{bubbles:true}));}
   }
   const step=d=>{if(!items.some(x=>!x.off))return;let i=active;do{i=(i+d+items.length)%items.length;}while(items[i].off);mark(i);};
   input.addEventListener('focus',()=>input.select());
   input.addEventListener('click',()=>{if(list.hidden)open();});
   input.addEventListener('input',e=>{e.stopPropagation();typed=true;open();});
   input.addEventListener('change',e=>e.stopPropagation());
   input.addEventListener('blur',leave);
   input.addEventListener('keydown',e=>{
     if(e.isComposing)return;const shown=!list.hidden;
     if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();if(!shown)open();else step(e.key==='ArrowDown'?1:-1);}
     else if(e.key==='Enter'){e.preventDefault();if(!shown)open();else if(active>=0&&!items[active].off)choose(items[active].o);}
     else if(e.key==='Escape'&&shown){e.preventDefault();e.stopPropagation();close();input.select();}
     else if(e.key==='Tab'&&shown&&typed&&active>=0&&input.value.trim()!==''&&items.length===1)choose(items[0].o);
   });
   list.addEventListener('mousedown',e=>e.preventDefault());   // el campo conserva el foco al tocar la lista
   // Si el navegador enfoca la lista para avisar que falta elegir, lo que se teclee va al campo.
   select.addEventListener('keydown',()=>input.focus());
   select.addEventListener('change',sync);select.addEventListener('ux:restore',sync);select.form?.addEventListener('reset',()=>setTimeout(sync));
   // Los scripts de las páginas cambian el valor, las opciones o el estado de la lista: el campo los sigue.
   ['value','selectedIndex'].forEach(p=>{const d=Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype,p);Object.defineProperty(select,p,{configurable:true,get(){return d.get.call(this);},set(v){d.set.call(this,v);sync();}});});
   new MutationObserver(sync).observe(select,{childList:true,subtree:true,attributes:true,attributeFilter:['disabled','required','hidden','style','selected','label']});
   addEventListener('scroll',e=>{if(e.target!==list)place();},{capture:true,passive:true});addEventListener('resize',place);window.visualViewport?.addEventListener('resize',place);addEventListener('pageshow',sync);
   document.addEventListener('change',()=>setTimeout(sync));
   sync();
 }
 all('select:not([multiple]):not([data-sin-filtro])').filter(n=>(n.options.length>12||n.hasAttribute('data-combo'))&&!n.closest('[id^=modal]')).forEach(combo);
 // Buttons for notifications preserve their original destination as a real link.
 all('[data-notification]').forEach(b=>b.addEventListener('click',()=>{const old=one('.ux-notification-panel');if(old?.dataset.owner===b.id){old.remove();b.setAttribute('aria-expanded','false');return;}old?.remove();all('[data-notification]').forEach(n=>n.setAttribute('aria-expanded','false'));const panel=el('div',undefined,'ux-notification-panel');panel.dataset.owner=b.id;panel.setAttribute('role','region');panel.setAttribute('aria-label',b.dataset.label);const link=el('a','Ver '+b.dataset.label.toLowerCase(),'btn btn-primario');link.href=b.dataset.href;panel.append(el('strong',b.dataset.label),el('p',b.dataset.count==='0'?'Estás al día. No hay elementos pendientes.':b.dataset.count+' '+b.dataset.description),link);b.parentElement.append(panel);b.setAttribute('aria-expanded','true');link.focus();}));
 document.addEventListener('click',e=>{if(!e.target.closest('.consulta-notificaciones')){one('.ux-notification-panel')?.remove();all('[data-notification]').forEach(n=>n.setAttribute('aria-expanded','false'));}});
 document.addEventListener('keydown',e=>{if(e.key==='Escape'){const panel=one('.ux-notification-panel');if(panel){const b=document.getElementById(panel.dataset.owner);panel.remove();b?.setAttribute('aria-expanded','false');b?.focus();}}});
 all('[data-example]').forEach(b=>b.addEventListener('click',()=>{const input=one('#consulta-texto');input.value=b.dataset.example;input.dispatchEvent(new Event('input',{bubbles:true}));input.form.requestSubmit();}));
 // Native option textarea remains a no-JS fallback.
 all('[data-options-editor]').forEach(source=>{const root=el('div'),list=el('div');source.after(root);source.hidden=true;source.required=false;root.append(list);let count=0;function sync(){source.value=all('input',list).map(n=>n.value.trim()).filter(Boolean).join('\n');source.dispatchEvent(new Event('input',{bubbles:true}));add.disabled=all('input',list).length>=10;all('button',list).forEach(b=>b.disabled=all('input',list).length<=2);}function row(value=''){const wrap=el('div',undefined,'ux-option-row'),label=el('label', 'Opción '+(++count),'sr-only'),input=el('input');input.id='opcion-'+count;label.htmlFor=input.id;input.value=value;input.required=true;input.maxLength=500;input.placeholder='Escribe una opción';input.addEventListener('input',sync);wrap.append(label,input,button('Quitar',()=>{wrap.remove();sync();}));list.append(wrap);}const add=button('Añadir opción',()=>{row();sync();all('input',list).at(-1).focus();});root.append(add);(source.value?source.value.split('\n'):['','']).forEach(row);source.addEventListener('ux:restore',()=>{list.replaceChildren();source.value.split('\n').forEach(row);sync();});sync();});
 // Files: selection list, removal and drop. The server still validates files.
 all('input[type=file]:not([data-sin-mejora])').forEach(input=>{const list=el('ul',undefined,'ux-file-list'),help=el('p','Selecciona archivos o arrástralos aquí. Los archivos no se guardan en el borrador.','ayuda-form');input.after(help,list);const max=Number(input.dataset.maxMb||(document.body.dataset.module==='reuniones'?5:window.fiUploadRules?.maxMb)||10);if(!input.accept&&window.fiUploadRules?.extensions?.length)input.accept=window.fiUploadRules.extensions.map(x=>'.'+x).join(',');help.textContent+=' Máximo '+max+' MB por archivo.';if(input.accept)help.textContent+=' Formatos: '+input.accept+'.';function show(){list.replaceChildren();input.setCustomValidity('');[...input.files].forEach((file,i)=>{if(file.size>max*1024*1024)input.setCustomValidity('El archivo '+file.name+' supera '+max+' MB.');const li=el('li');li.append(el('span',file.name+' · '+(file.size/1024/1024).toFixed(2)+' MB'),button('Quitar',()=>{const dt=new DataTransfer();[...input.files].filter((_,j)=>i!==j).forEach(f=>dt.items.add(f));input.files=dt.files;show();}));list.append(li);});}input.addEventListener('change',show);const drop=input.closest('label')||input.parentElement;drop.addEventListener('dragover',e=>{e.preventDefault();drop.classList.add('ux-drop');});drop.addEventListener('dragleave',()=>drop.classList.remove('ux-drop'));drop.addEventListener('drop',e=>{e.preventDefault();drop.classList.remove('ux-drop');if(!e.dataTransfer.files.length)return;const dt=new DataTransfer();(input.multiple?[...e.dataTransfer.files]:[e.dataTransfer.files[0]]).forEach(f=>dt.items.add(f));input.files=dt.files;show();});});
 // Local tab-only drafts are opt-in. Passwords, tokens and files are excluded.
 all('form[data-draft]').forEach(form=>{
   const key=prefix+'draft:'+location.pathname+':'+form.dataset.draft,bar=el('div',undefined,'ux-draft'),label=el('label'),toggle=el('input'),status=el('span');toggle.type='checkbox';label.append(toggle,el('span','Conservar borrador en esta pestaña'));status.setAttribute('role','status');bar.append(label,status);const draftDetails=el('details',undefined,'ux-draft-details');draftDetails.append(el('summary','Borrador y recuperación'),bar);form.prepend(draftDetails);
   const auto=form.hasAttribute('data-draft-auto');if(auto){toggle.checked=true;label.hidden=true;draftDetails.hidden=true;draftDetails.querySelector('summary').textContent='Se recuperó tu borrador';}
   const fields=()=>all('input[name],select[name],textarea[name]',form).filter(n=>!['password','file'].includes(n.type)&&!/^_csrf$|secret|api_key|token|password|clave/i.test(n.name));
   function capture(){return fields().map(n=>({name:n.name,value:n.type==='select-multiple'?[...n.selectedOptions].map(o=>o.value):n.value,checked:['checkbox','radio'].includes(n.type)?n.checked:undefined}));}
   function save(){if(toggle.checked){storage.set(key,{time:Date.now(),values:capture()});status.textContent='Borrador guardado en esta pestaña.';} }
   const old=storage.get(key);if(old&&Date.now()-old.time<12*3600000){const rec=button('Recuperar borrador',()=>{const counters={};old.values.forEach(v=>{const matches=fields().filter(n=>n.name===v.name),idx=counters[v.name]||0,n=matches[idx];counters[v.name]=idx+1;if(!n)return;if(n.multiple)[...n.options].forEach(o=>o.selected=v.value.includes(o.value));else if(v.checked!==undefined)n.checked=v.checked;else n.value=v.value;n.dispatchEvent(new Event('input',{bubbles:true}));n.dispatchEvent(new Event('change',{bubbles:true}));n.dispatchEvent(new Event('ux:restore'));});form.dispatchEvent(new CustomEvent('ux:draft-restored',{detail:old.values}));toggle.checked=true;status.textContent='Borrador recuperado. Revisa los destinatarios y vuelve a adjuntar archivos.';});bar.append(rec);if(auto){rec.hidden=true;rec.click();draftDetails.hidden=false;draftDetails.open=true;}}else storage.remove(key);
   bar.append(button('Descartar',()=>{storage.remove(key);toggle.checked=false;status.textContent='Borrador eliminado.';}));toggle.addEventListener('change',()=>{if(toggle.checked)save();else{storage.remove(key);status.textContent='';}});form.addEventListener('input',save);form.addEventListener('change',save);form.addEventListener('submit',()=>{storage.set(key,{time:Date.now(),values:capture()});storage.set(prefix+'submitted',{key,path:location.pathname});});
 });
 const submitted=storage.get(prefix+'submitted');if(submitted&&one('[data-flash="exito"],[data-flash="success"]')){storage.remove(submitted.key);storage.remove(prefix+'submitted');}
 // Step forms validate each panel and present a safe text-only review.
 all('form[data-wizard]').forEach(form=>{const steps=all('.ux-step',form);if(!steps.length)return;const review=el('section',undefined,'ux-step ux-review');review.dataset.title='Revisar';review.append(el('h2','Revisa antes de enviar'),el('dl'));form.append(review);steps.push(review);const nav=el('ol',undefined,'ux-steps');nav.setAttribute('aria-label','Pasos del formulario');const submit=one('[type=submit]',form);const actions=el('div',undefined,'ux-wizard-actions');let index=0;const previous=button('Anterior',()=>show(index-1)),next=button('Continuar',()=>{if(valid())show(index+1);},'btn btn-primario');actions.append(previous,next,submit);form.append(actions);form.prepend(nav);const tabs=steps.map((step,i)=>{const li=el('li'),b=button((i+1)+'. '+(step.dataset.title||one('legend',step)?.textContent||'Revisar'),()=>{if(i<index||valid())show(Math.min(i,index+1));},'');li.append(b);nav.append(li);return b;});form.noValidate=true;
   function valid(){const bad=all('input,select,textarea',steps[index]).find(n=>!n.disabled&&!n.checkValidity());if(bad){bad.reportValidity();bad.focus();return false;}if(steps[index].dataset.title==='Horarios'&&one('#horarios_json')?.value==='[]'){message('Elige al menos un horario para continuar.');return false;}return true;}
   function summarize(){const dl=one('dl',review);dl.replaceChildren();all('input[name],select[name],textarea[name]',form).filter(n=>!['hidden','password'].includes(n.type)&&visible(n)&&!n.closest('.ux-review')).forEach(()=>{});all('input[name],select[name],textarea[name]',form).filter(n=>!['hidden','password'].includes(n.type)&&!n.disabled&&!n.closest('[style*="display:none"],[style*="display: none"]')&&n.value).forEach(n=>{const title=n.labels?.[0]?.childNodes[0]?.textContent.trim()||n.name;let value=n.type==='file'?[...n.files].map(f=>f.name).join(', '):n.tagName==='SELECT'?[...n.selectedOptions].map(o=>o.textContent.trim()).join(', '):n.value;if(['checkbox','radio'].includes(n.type)&&!n.checked)return;dl.append(el('dt',title),el('dd',value));});const guests=one('#lista-invitados-agregados',form);if(guests)dl.append(el('dt','Invitados'),el('dd',guests.textContent.replaceAll('×','').trim()||'Sin invitados'));const hours=one('#horarios_json',form);if(hours){try{const values=JSON.parse(hours.value);dl.append(el('dt','Horarios seleccionados'),el('dd',values.map(v=>typeof v==='object'?Object.values(v).join(' · '):String(v)).join('\n')));}catch{}}}
   function show(i){index=Math.max(0,Math.min(i,steps.length-1));steps.forEach((s,j)=>s.hidden=j!==index);tabs.forEach((b,j)=>{b.setAttribute('aria-current',j===index?'step':'false');b.disabled=j>index+1;});previous.hidden=index===0;next.hidden=index===steps.length-1;submit.hidden=index!==steps.length-1;if(index===steps.length-1)summarize();nav.scrollIntoView({block:'nearest'});}
   form.addEventListener('submit',e=>{if(index<steps.length-1){e.preventDefault();if(valid())show(index+1);return;}for(let i=0;i<steps.length-1;i++){const bad=all('input,select,textarea',steps[i]).find(n=>!n.disabled&&!n.checkValidity());if(bad){e.preventDefault();show(i);bad.reportValidity();return;}}},true);show(0);
 });
 all('form').forEach(form=>{form.addEventListener('invalid',e=>{const field=e.target;let hint=field.nextElementSibling;if(!hint?.classList.contains('ux-error')){hint=el('p',undefined,'ux-error');field.after(hint);}hint.textContent=field.validationMessage;field.setAttribute('aria-invalid','true');},{capture:true});form.addEventListener('input',e=>{if(e.target.checkValidity?.()){e.target.removeAttribute('aria-invalid');if(e.target.nextElementSibling?.classList.contains('ux-error'))e.target.nextElementSibling.remove();}});});
 // Calendar view follows device size unless the user chooses explicitly.
 const month=one('[data-calendar-month]'),agenda=one('[data-calendar-agenda]');if(month&&agenda){const bar=el('div',undefined,'ux-toolbar');const mq=matchMedia('(max-width:899px)');let chosen=false,mode=mq.matches?'agenda':'month';const a=button('Agenda',()=>{chosen=true;mode='agenda';paint();}),m=button('Mes',()=>{chosen=true;mode='month';paint();});mq.addEventListener('change',()=>{if(!chosen){mode=mq.matches?'agenda':'month';paint();}});function paint(){month.hidden=mode!=='month';agenda.hidden=mode!=='agenda';a.setAttribute('aria-pressed',String(mode==='agenda'));m.setAttribute('aria-pressed',String(mode==='month'));}bar.append(a,m);month.before(bar);paint();}
 // Fold optional creation forms instead of displacing the content being browsed.
 all('[data-disclosure]').forEach(section=>{const details=el('details',undefined,'ux-disclosure'),summary=el('summary',section.dataset.disclosure);section.before(details);details.append(summary,section);section.classList.remove('card','tarjeta');});
 all('[data-filter-cards]').forEach(root=>{const input=el('input');input.type='search';input.placeholder='Buscar por nombre o palabra clave';input.setAttribute('aria-label',input.placeholder);root.prepend(input);input.addEventListener('input',()=>all('[data-ux-card]',root).forEach(card=>(card.closest('details.ux-disclosure')||card).hidden=!normal(card.textContent).includes(normal(input.value))));});
 all('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{try{await navigator.clipboard.writeText(b.dataset.copy);message('Comprobante copiado.');}catch{message('Selecciona el comprobante para copiarlo.');}}));
 // Improve custom autocomplete keyboard use without changing its selection callback.
 all('.suggestions-dropdown,#sugerencias-contenedor').forEach(list=>{list.setAttribute('role','listbox');const input=list.parentElement.querySelector('input');if(!input)return;input.setAttribute('role','combobox');input.setAttribute('aria-autocomplete','list');input.setAttribute('aria-controls',list.id);let idx=-1;new MutationObserver(()=>{input.setAttribute('aria-expanded',String(visible(list)));all(':scope > *',list).forEach((n,i)=>{n.setAttribute('role','option');n.id=list.id+'-option-'+i;});}).observe(list,{childList:true,attributes:true,attributeFilter:['style']});input.addEventListener('keydown',e=>{const options=[...list.children].filter(visible);if(e.key==='Escape'){list.style.display='none';return;}if(!options.length)return;if(['ArrowDown','ArrowUp'].includes(e.key)){e.preventDefault();idx=Math.max(0,Math.min(options.length-1,idx+(e.key==='ArrowDown'?1:-1)));options.forEach((n,i)=>n.setAttribute('aria-selected',String(i===idx)));input.setAttribute('aria-activedescendant',options[idx].id);}if(e.key==='Enter'&&idx>=0){e.preventDefault();options[idx]?.click();idx=-1;}});});
 // Avoid duplicate visual titles while retaining each section's semantic heading.
 const title=one('main>h1');if(title)all('main h2').filter(h=>normal(h.textContent.trim())===normal(title.textContent.trim())).forEach(h=>h.classList.add('sr-only'));
 // Keep the selected recipient visible in the final send explanation.
 const area=one('#consulta-area');if(area)area.addEventListener('change',()=>{one('#consulta-area-resumen').textContent='Se enviará a '+area.selectedOptions[0].textContent+'.';});
 if(document.body.classList.contains('cuerpo-auth')){try{Object.keys(sessionStorage).filter(k=>k.startsWith('fi-ux:')).forEach(k=>sessionStorage.removeItem(k));}catch{}}
 one('.sesion-salir')?.addEventListener('click',()=>{try{Object.keys(sessionStorage).filter(k=>k.startsWith(prefix)).forEach(k=>sessionStorage.removeItem(k));}catch{}});
 // Restore a submitted form after server validation errors; attachments need selecting again.
 if(one('[data-flash="error"],[data-flash="danger"]'))setTimeout(()=>all('.ux-draft button').find(b=>b.textContent==='Recuperar borrador')?.click(),0);
 const teamsAdd=one('#btn-agregar-sitio-toggle');if(teamsAdd){teamsAdd.textContent='Agregar sitio';teamsAdd.style.width='auto';teamsAdd.style.height='auto';teamsAdd.style.padding='8px 12px';}
 // Explicit upload progress. Redirects use a JSON handshake to preserve flash messages.
 all('form[data-draft]').filter(f=>one('input[type=file]',f)).forEach(form=>{
   form.addEventListener('submit',event=>{
     if(event.defaultPrevented||!all('input[type=file]',form).some(i=>i.files.length))return;
     event.preventDefault();const progress=el('progress',undefined,'ux-file-progress');progress.max=100;progress.value=0;
     const status=el('p','Subiendo archivos…','ayuda-form');status.setAttribute('role','status');form.append(progress,status);
     const data=new FormData(form);if(event.submitter?.name)data.append(event.submitter.name,event.submitter.value);
     const buttons=all('button[type=submit]',form);buttons.forEach(b=>b.disabled=true);
     const xhr=new XMLHttpRequest();xhr.open('POST',form.action);xhr.setRequestHeader('X-Fi-Upload','1');xhr.timeout=120000;
     xhr.upload.onprogress=e=>{if(e.lengthComputable){progress.value=e.loaded/e.total*100;status.textContent=progress.value===100?'Archivos enviados. Procesando…':'Subiendo archivos: '+Math.round(progress.value)+'%';}};
     function fail(){buttons.forEach(b=>b.disabled=false);status.textContent='No se confirmó el resultado. Revisa tus solicitudes antes de repetir el envío.';}
     xhr.onerror=fail;xhr.ontimeout=fail;xhr.onload=()=>{try{const result=JSON.parse(xhr.responseText),target=new URL(result.redirect,location.href);if(xhr.status===200&&target.origin===location.origin&&result.redirect){location.assign(target.href);return;}}catch{}fail();};xhr.send(data);
   });
 });

})();
/* Centros con pestañas: las pestañas «ruta#panel» muestran un panel de la misma página sin recargarla. */
(() => {
 'use strict';
 const barra=document.querySelector('.centro-pestanas');
 if(!barra)return;
 const tabs=[...barra.querySelectorAll('a[data-panel-destino]')];
 const paneles=[...document.querySelectorAll('[data-panel]')];
 const ayuda=document.querySelector('.centro-ayuda');
 const marcar=a=>{
  [...barra.querySelectorAll('a')].forEach(x=>{const on=x===a;x.classList.toggle('activa',on);on?x.setAttribute('aria-current','page'):x.removeAttribute('aria-current');});
  if(ayuda){const t=a?.dataset.ayuda||'';ayuda.textContent=t;ayuda.hidden=!t;}
 };
 // En el celular la barra se desliza de lado: que la pestaña activa quede a la vista.
 const verActiva=()=>{const a=barra.querySelector('a.activa');if(a&&barra.scrollWidth>barra.clientWidth){const x=a.offsetLeft-(barra.clientWidth-a.offsetWidth)/2;barra.scrollLeft=Math.max(0,x);}};
 verActiva();
 if(!tabs.length||!paneles.length)return;
 const mostrar=(id,enfocar)=>{
  const panel=paneles.find(p=>p.id===id)||paneles.find(p=>p.id===tabs[0].dataset.panelDestino)||paneles[0];
  paneles.forEach(p=>{p.hidden=p!==panel;});
  marcar(tabs.find(a=>a.dataset.panelDestino===panel.id)||null);verActiva();
  if(enfocar){const h=panel.querySelector('h2,h3');if(h){h.tabIndex=-1;h.focus({preventScroll:true});}}
 };
 // Un # que apunta a algo dentro de un panel (p. ej. perfil#correo) abre ese panel y lleva hasta ahí.
 const desdeHash=()=>{
  const id=decodeURIComponent(location.hash.slice(1));const destino=id&&document.getElementById(id);
  const panel=destino?destino.closest('[data-panel]'):null;
  mostrar(panel?panel.id:'',false);
  if(destino&&destino!==panel)destino.scrollIntoView({block:'start'});
 };
 tabs.forEach(a=>a.addEventListener('click',e=>{
  if(e.ctrlKey||e.metaKey||e.shiftKey||e.button)return;
  e.preventDefault();history.replaceState(null,'','#'+a.dataset.panelDestino);mostrar(a.dataset.panelDestino,true);
 }));
 window.addEventListener('hashchange',desdeHash);
 desdeHash();
})();

// Palabras clave como elementos («chips»): Enter o coma agrega, «×» o Retroceso quita.
// El campo original queda oculto y conserva el texto separado por comas, así que el servidor no cambia.
(function(){
 document.querySelectorAll('input[data-etiquetas]').forEach(function(orig){
  var caja=document.createElement('div'),q=document.createElement('input');
  caja.className='sp sp-caja';q.type='text';q.className='sp-q';q.autocomplete='off';q.placeholder=orig.dataset.etiquetas||'Escribe y pulsa Enter';
  var rot=orig.closest('label');q.setAttribute('aria-label',rot?rot.firstChild.textContent.trim():'Palabras clave');
  orig.type='hidden';orig.after(caja);caja.append(q);caja.addEventListener('click',function(e){if(e.target===caja)q.focus();});
  var lista=function(){return orig.value.split(',').map(function(s){return s.trim();}).filter(Boolean);};
  var fijar=function(l){orig.value=l.join(', ');pintar();orig.dispatchEvent(new Event('change',{bubbles:true}));};
  function pintar(){
   caja.querySelectorAll('.sp-chip').forEach(function(n){n.remove();});
   lista().forEach(function(t,i){var c=document.createElement('span'),x=document.createElement('button');c.className='sp-chip';c.textContent=t;
    x.type='button';x.className='sp-x';x.textContent='×';x.setAttribute('aria-label','Quitar '+t);
    x.addEventListener('click',function(){var l=lista();l.splice(i,1);fijar(l);q.focus();});c.append(x);caja.insertBefore(c,q);});
  }
  function agregar(){var l=lista(),bajas=l.map(function(s){return s.toLowerCase();});
   q.value.split(',').map(function(s){return s.trim();}).filter(Boolean).forEach(function(t){if(bajas.indexOf(t.toLowerCase())<0){l.push(t);bajas.push(t.toLowerCase());}});
   q.value='';fijar(l);}
  q.addEventListener('keydown',function(e){if(e.key==='Enter'||e.key===','){e.preventDefault();agregar();}else if(e.key==='Backspace'&&!q.value){var l=lista();if(l.length){l.pop();fijar(l);}}});
  q.addEventListener('blur',function(){if(q.value.trim())agregar();});
  if(orig.form)orig.form.addEventListener('submit',function(){if(q.value.trim())agregar();});
  pintar();
 });
})();
