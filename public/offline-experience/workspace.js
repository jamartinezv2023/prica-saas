import {requireVault,listDrafts,loadDraft,unlock,persist,deleteDraft,appendFile,decodeFile,pendingOperation,handshake,transmit,TEXT_FIELDS,endpoint,validateForSync,chooseDraft} from './vault.js';
const $=id=>document.getElementById(id);
let current=null,key=null,salt=null,generation=0,busy=false,dirty=false,lastActivity=Date.now();
const message=text=>{$('message').textContent=text;};
const uuid=/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const requested=()=>{const id=new URLSearchParams(location.hash.slice(1)).get('copy');return id&&uuid.test(id)?id:null;};
function selectCopy(id){
    const u=new URL(location.href);u.hash=id?'copy='+id:'';
    history.replaceState(null,'',u);
}
$('drafts').addEventListener('change',()=>selectCopy($('drafts').value));
const network=()=>{$('network').textContent=navigator.onLine?'Red detectada; la sesión debe verificarse antes de sincronizar.':'Sin conexión detectada. Puede editar y guardar localmente.';};
window.addEventListener('online',network);window.addEventListener('offline',network);network();
for(const event of ['pointerdown','keydown','input'])document.addEventListener(event,()=>{lastActivity=Date.now();},{passive:true});
setInterval(()=>{
    if(!current||busy||Date.now()-lastActivity<5*60*1000)return;
    run(async()=>{
        // Protect unsaved text before locking. If storage fails, report it and
        // leave the copy open rather than silently discarding teacher work.
        if(dirty){pullFields();await save();}
        lock();await refresh();message('Copia bloqueada por inactividad.');
    });
},30000);
window.addEventListener('beforeunload',e=>{if(dirty||busy){e.preventDefault();e.returnValue='';}});
window.addEventListener('pagehide',()=>{lock();});
window.addEventListener('pageshow',e=>{if(e.persisted)run(refresh);});
const phases={editing:'Borrador local editable',sending:'Envío pendiente o no confirmado; se reintentará sin duplicar',conflict:'Conflicto: el servidor cambió o el identificador no coincide',complete:'Sincronización confirmada', 'attachment-rejected':'Contenido confirmado; un soporte fue rechazado'};
function run(work){
    if(busy)return;
    busy=true;
    for(const id of ['unlock','refresh','save','sync','lock','remove','files'])$(id).disabled=true;
    for(const node of $('unlocked').querySelectorAll('input,textarea,select,button'))node.disabled=true;
    Promise.resolve().then(work).catch(e=>message(e instanceof Error?e.message:'No se completó la operación.')).finally(()=>{
        busy=false;
        $('unlock').disabled=false;$('refresh').disabled=false;
        if(current)render();
    });
}
async function refresh(){
    requireVault();
    const chosen=requested()||$('drafts').value;
    const ids=await listDrafts();
    $('drafts').replaceChildren();
    ids.forEach(id=>{
        const option=document.createElement('option');option.value=id;
        option.textContent='Copia · '+String(id).slice(0,8)+'…'+String(id).slice(-4);$('drafts').append(option);
    });
    $('copy-count').textContent=ids.length+' copia(s) en este navegador. Identificadores estables; no representan orden de creación.';
    if(chooseDraft(ids,chosen))$('drafts').value=chosen;
    else if(chosen){$('drafts').selectedIndex=-1;message('La copia solicitada no está en esta bóveda. Seleccione otra explícitamente.');}
    else $('drafts').selectedIndex=-1; // Never silently choose a different draft.
    if(!ids.length) message('No hay copias locales. Prepare una desde el módulo Experiencias Significativas conectado.');
}
async function save(){
    if(!current||!key||!salt)throw new Error('Desbloquee la copia.');
    generation=await persist(current,key,salt,generation);dirty=false;
}
function pullFields(){
    for(const node of $('fields').querySelectorAll('[data-field]')) current.fields[node.dataset.field]=node.value;
}
function setField(name,label,max,kind='textarea',options=[]){
    const labelEl=document.createElement('label');labelEl.htmlFor='local-'+name;labelEl.textContent=label;
    const node=document.createElement(kind);
    node.id='local-'+name;node.dataset.field=name;
    if(kind==='select'){
        options.forEach(([v,t])=>{const opt=document.createElement('option');opt.value=v;opt.textContent=t;node.append(opt);});
    }else if(kind==='input'){node.type='date';}else{node.maxLength=max;}
    node.value=current.fields[name]||'';
    node.disabled=current.phase!=='editing';
    node.addEventListener('input',()=>{current.fields[name]=node.value;dirty=true;message('Cambios locales sin guardar. Pulse Guardar copia cifrada.');});
    $('fields').append(labelEl,node);
}
function render(){
    if(!current)return;
    $('locked').hidden=true;$('unlocked').hidden=false;
    $('draft-title').textContent=current.fields.title||'Borrador sin título';
    $('copy-id').textContent='Copia · '+current.id.slice(0,8)+'…'+current.id.slice(-4);
    $('phase').textContent=phases[current.phase]||'Estado no reconocido';
    $('context').textContent='Contexto fijado al preparar la copia: '+(current.fields.scope==='group'?'grupo completo':current.fields.scope==='individual'?'individual':'estudiantes seleccionados')+' · '+current.fields.students.length+' identificadores seleccionados. Asignación y período no se modifican aquí.';
    $('period-bounds').textContent=current.periodBounds?'Período de referencia: '+current.periodBounds.start+' – '+current.periodBounds.end:'Copia anterior: el servidor verificará las fechas del período.';
    $('fields').replaceChildren();
    for(const [name,label,max] of TEXT_FIELDS)setField(name,label,max);
    setField('experience_start','Inicio previsto',0,'input');
    setField('experience_end','Finalización prevista',0,'input');
    if(current.periodBounds)for(const id of ['local-experience_start','local-experience_end']){ $(id).min=current.periodBounds.start;$(id).max=current.periodBounds.end; }
    setField('experience_status','Etapa (el cierre requiere conexión)',0,'select',[['PLANNED','Planeación'],['IMPLEMENTING','Implementación'],['EVALUATING','Evaluación'],['SYSTEMATIZING','Sistematización']]);
    setField('experience_outcome','Valoración',0,'select',[['PENDING','Pendiente'],['ACHIEVED','Alcanzado'],['PARTIAL','Parcialmente alcanzado'],['NOT_ACHIEVED','No alcanzado']]);
    $('file-list').replaceChildren();
    for(const file of current.files){
        const li=document.createElement('li');li.textContent=file.name+' · '+file.size+' bytes · '+(file.applied?'Confirmado':'Pendiente');
        if(!file.applied && (current.phase==='editing'||current.phase==='attachment-rejected')){
            const btn=document.createElement('button');btn.type='button';btn.className='secondary';btn.textContent='Quitar de esta copia';
            btn.addEventListener('click',()=>run(async()=>{
                if(!confirm('¿Retirar este soporte de la copia local?'))return;
                pullFields();current.files=current.files.filter(f=>f.id!==file.id);dirty=true;
                if(current.phase==='attachment-rejected'&&!current.files.some(f=>!f.applied))current.phase='complete';
                await save();message('Copia local actualizada.');
            }));li.append(' ',btn);
        }
        if(!file.applied){
            const recover=document.createElement('button');recover.type='button';recover.className='secondary';recover.textContent='Recuperar archivo';
            recover.addEventListener('click',()=>{if(!confirm('Se descargará una copia sin cifrar. Guárdela sólo en un lugar autorizado.'))return;
                const url=URL.createObjectURL(new Blob([decodeFile(file)],{type:'application/octet-stream'}));
                const a=document.createElement('a');a.href=url;a.download=file.name;a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
            });li.append(' ',recover);
        }
        $('file-list').append(li);
    }
    $('file-zone').hidden=!['editing','attachment-rejected'].includes(current.phase);
    $('files').disabled=busy||$('file-zone').hidden;
    $('save').disabled=busy||current.phase!=='editing';
    $('sync').disabled=busy||['conflict','complete'].includes(current.phase);
    $('lock').disabled=busy;$('remove').disabled=busy;
    const url=new URL(endpoint(current.context.path),location.origin);
    url.searchParams.set('assignment',current.context.assignment);
    const rec=current.record||current.fields.record;
    if(rec){if(current.phase!=='complete')url.searchParams.set('edit',rec);url.hash='record-'+rec;}
    $('review').href=url.href;
}
function lock(){
    current=null;key=null;salt=null;generation=0;dirty=false;
    $('pass').value='';$('fields').replaceChildren();$('file-list').replaceChildren();
    $('draft-title').textContent='';$('phase').textContent='';$('context').textContent='';$('copy-id').textContent='';$('period-bounds').textContent='';
    $('review').removeAttribute('href');$('files').value='';
    $('unlocked').hidden=true;$('locked').hidden=false;
}
$('unlock').addEventListener('click',()=>run(async()=>{
    const row=await loadDraft($('drafts').value);
    if(!row)throw new Error('Seleccione una copia local.');
    try{
        const result=await unlock(row,$('pass').value);current=result.draft;key=result.key;salt=row.salt;generation=row.generation;dirty=false;lastActivity=Date.now();
        selectCopy(current.id);message('Copia desbloqueada · '+current.id.slice(0,8)+'.');render();
    }catch{throw new Error('Frase secreta incorrecta o copia no íntegra.');}
    finally{$('pass').value='';}
}));
$('refresh').addEventListener('click',()=>run(refresh));
$('lock').addEventListener('click',()=>run(async()=>{
    if(dirty && !confirm('Hay cambios sin guardar. ¿Bloquear y descartar sólo esos cambios?'))return;
    lock();await refresh();message('Copia bloqueada.');
}));
$('save').addEventListener('click',()=>run(async()=>{pullFields();await save();message('Copia cifrada guardada; no enviada.');}));
async function addFiles(files){
    pullFields();
    // Persist each accepted file immediately; a later invalid file cannot undo it.
    for(const file of files){await appendFile(current,file);dirty=true;await save();}
    message('Soportes guardados en la copia cifrada. Pendientes de validación y envío.');
}
$('files').addEventListener('change',()=>{const files=Array.from($('files').files||[]);$('files').value='';run(()=>addFiles(files));});
$('file-zone').addEventListener('dragover',e=>{e.preventDefault();$('file-zone').classList.add('active');});
$('file-zone').addEventListener('dragleave',()=>$('file-zone').classList.remove('active'));
$('file-zone').addEventListener('drop',e=>{e.preventDefault();$('file-zone').classList.remove('active');const files=Array.from(e.dataTransfer?.files||[]);run(()=>addFiles(files));});
$('remove').addEventListener('click',()=>run(async()=>{
    if(!confirm('¿Eliminar definitivamente esta copia cifrada de este navegador? Los registros enviados no se eliminan del servidor.'))return;
    await deleteDraft(current.id,generation);lock();selectCopy(null);$('drafts').value='';await refresh();message('Copia local retirada.');
}));
$('sync').addEventListener('click',()=>run(async()=>{
    if(!navigator.onLine){message('Sin conexión. Guarde sus cambios y sincronice cuando vuelva la red.');return;}
    if(current.phase==='editing'){
        pullFields();const error=validateForSync(current);
        if(error){message('No se envió: '+error+' Guarde la copia para conservar sus cambios.');return;}
    }
    if(!confirm('¿Enviar los cambios y soportes pendientes de la copia '+current.id.slice(0,8)+' a PRICA usando su sesión institucional actual?'))return;
    try{
        // A failed handshake does not freeze an editable local draft.
        const token=await handshake(current);
        if(current.phase==='editing'||current.phase==='attachment-rejected'){
            pullFields();current.phase='sending';dirty=true;
            await save(); // Freeze and persist before any server mutation.
        }else{await save();} // CAS guards against a stale tab.
        let op=pendingOperation(current);
        if(!op && current.record){current.phase='complete';await save();}
        while(op){
            message('Enviando operación pendiente; no cierre esta pestaña…');
            await transmit(current,op,token);
            dirty=true;await save(); // Persist receipt before moving to the next operation.
            op=pendingOperation(current);
        }
        if(current.phase==='complete')message('Servidor confirmó todas las operaciones de esta copia. Puede consultar el registro y retirar la copia local.');
        else if(current.phase==='conflict')message('Conflicto confirmado. No se actualizó la revisión automáticamente. Consulte el registro actual; su copia permanece cifrada.');
        else if(current.phase==='attachment-rejected')message('El texto ya está confirmado. Revise el archivo rechazado; puede retirarlo de la cola local y reintentar los demás.');
        else message('No se guardó el contenido en el servidor ('+(current.rejection||'REJECTED')+'). Revise fechas, etapa, valoración y campos obligatorios; la copia continúa disponible.');
    }catch(e){
        // Do not regenerate IDs or change the base revision on an ambiguous outcome.
        message('Sin confirmación completa: '+(e instanceof Error?e.message:'No fue posible conectar.')+' Reintente la misma copia.');
    }
}));
run(refresh);
