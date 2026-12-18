/* No private data is stored outside encrypted envelopes. The static shell never caches API responses. */
export const MAX_FILE = 5 * 1024 * 1024;
export const MAX_LOCAL_BYTES = 10 * 1024 * 1024;
export const MAX_LOCAL_FILES = 5;
export const MAX_DRAFTS = 8;
export const PROTOCOL = 'prica-experience-outbox-v1';
const DB_NAME = 'prica-experience-vault-v1';
const encoder = new TextEncoder();
const decoder = new TextDecoder('utf-8', {fatal:true});
const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
const REV = /^[0-9a-f]{64}$/;
export const TEXT_FIELDS = [
    ['title','Título',200],['content','Descripción objetiva',9000],['context','Contexto y necesidad pedagógica',2000],
    ['justification','Fundamentación pedagógica',2000],['objective','Objetivo de aprendizaje',2000],
    ['participants','Población beneficiaria y responsables',2000],['innovation','Innovación metodológica',2000],
    ['strategy','Metodología, actividades y recursos',2000],['indicator','Indicadores y criterios de éxito',2000],
    ['evaluation','Método de evaluación',2000],['implementation','Actividades realizadas y seguimiento',2000],
    ['result','Resultados e impacto',2000],['evidence','Descripción de evidencias',2000],
    ['reflection','Reflexión y lecciones aprendidas',2000],['transfer','Transferencia y sostenibilidad',2000],['goal','Seguimiento previsto',1500]
];
const CONTEXT_FIELDS = ['assignment','action','record','revision','period','scope','experience_status','experience_outcome','experience_start','experience_end'];
const FIELDS = new Set([...CONTEXT_FIELDS,...TEXT_FIELDS.map(([name])=>name)]);
// Encrypted period bounds are an advisory snapshot; the server revalidates.
export function validateForSync(draft) {
    const f=draft.fields;
    const size=s=>encoder.encode(String(s??'').trim()).length;
    const required=['title','content','context','justification','objective','participants','innovation','strategy','indicator','evaluation'];
    const states=['PLANNED','IMPLEMENTING','EVALUATING','SYSTEMATIZING'];
    const stage=states.indexOf(f.experience_status);
    if(stage<0)return 'Seleccione una etapa válida. El cierre requiere conexión en el registro institucional.';
    if(stage>=1)required.push('implementation');
    if(stage>=2)required.push('result','evidence');
    if(stage>=3)required.push('reflection','transfer');
    for(const [name,label,max] of TEXT_FIELDS){
        if(required.includes(name)&&!size(f[name]))return 'Complete: '+label+'.';
        if(size(f[name])>max)return 'El campo '+label+' excede el límite de '+max+' bytes UTF-8.';
    }
    if(stage<2 ? f.experience_outcome!=='PENDING' : !['ACHIEVED','PARTIAL','NOT_ACHIEVED'].includes(f.experience_outcome))return 'Seleccione la valoración correspondiente a la etapa.';
    const validDate=s=>typeof s==='string'&&/^\d{4}-\d{2}-\d{2}$/.test(s)&&!Number.isNaN(Date.parse(s))&&new Date(s+'T00:00:00Z').toISOString().slice(0,10)===s;
    const a=f.experience_start,b=f.experience_end;
    if(!validDate(a)||!validDate(b)||a>b)return 'Revise las fechas: el inicio y la finalización son obligatorios y deben estar en orden.';
    const bounds=draft.periodBounds;
    if(bounds&&validDate(bounds.start)&&validDate(bounds.end)&&(a<bounds.start||b>bounds.end))return 'El cronograma debe estar dentro del período '+bounds.start+' – '+bounds.end+'.';
    return null;
}
// Selection must never fall back to an unrelated encrypted record.
export const chooseDraft=(ids,preferred)=>preferred&&ids.includes(preferred)?preferred:null;
export function requireVault() {
    if (!globalThis.isSecureContext || !globalThis.crypto?.subtle || !globalThis.indexedDB || !globalThis.crypto.randomUUID)
        throw new Error('Se requiere HTTPS o localhost, Web Crypto e IndexedDB.');
}
export function endpoint(value, origin=location.origin) {
    const url = new URL(value, origin);
    if (url.origin !== origin || url.search || url.hash || !url.pathname.endsWith('/gid/module/EXPERIENCE'))
        throw new Error('Ruta PRICA no válida.');
    return url.pathname;
}
export function captureFields(form) {
    const obj = {};
    for (const [key,val] of form.entries()) {
        if (FIELDS.has(key) && typeof val === 'string') obj[key] = val;
    }
    obj.students = form.getAll('students[]').map(String);
    return obj;
}
export function newDraft(context, fields, path) {
    if (![context.tenant,context.author,context.assignment].every(v=>UUID.test(v)) ||
        context.assignment !== fields.assignment || !UUID.test(fields.period) ||
        !['save','update'].includes(fields.action) || !['individual','selected','group'].includes(fields.scope) ||
        !Array.isArray(fields.students) || fields.students.length>200 || fields.students.some(id=>!UUID.test(id)) ||
        new Set(fields.students).size!==fields.students.length ||
        (fields.scope==='group' && fields.students.length!==0) ||
        (fields.scope==='individual' && fields.students.length!==1) ||
        (fields.scope==='selected' && fields.students.length===0) ||
        (fields.action==='update' && (!UUID.test(fields.record)||!REV.test(fields.revision))) ||
        fields.experience_status==='COMPLETED') throw new Error('Seleccione una asignación, período, alcance y participantes válidos; no se permite cerrar sin conexión.');
    const clean={};
    for (const key of FIELDS) if (typeof fields[key]==='string') clean[key]=fields[key];
    clean.students=[...fields.students];
    return {version:1,id:crypto.randomUUID(),context:{tenant:context.tenant,author:context.author,assignment:context.assignment,path:endpoint(path)},fields:clean,operation:crypto.randomUUID(),phase:'editing',record:null,revision:null,files:[]};
}
const aad=(id,generation)=>encoder.encode(PROTOCOL+':'+id+':'+generation);
async function derive(pass,salt) {
    if(typeof pass!=='string' || pass.length<12 || pass.length>200) throw new Error('Use una frase secreta de 12 a 200 caracteres.');
    const material=await crypto.subtle.importKey('raw',encoder.encode(pass),'PBKDF2',false,['deriveKey']);
    return crypto.subtle.deriveKey({name:'PBKDF2',hash:'SHA-256',salt,iterations:600000},material,{name:'AES-GCM',length:256},false,['encrypt','decrypt']);
}
export async function makeKey(pass, salt=crypto.getRandomValues(new Uint8Array(16))) {
    return {salt,key:await derive(pass,salt)};
}
export async function seal(draft,key,salt,generation) {
    const iv=crypto.getRandomValues(new Uint8Array(12));
    const ciphertext=await crypto.subtle.encrypt({name:'AES-GCM',iv,additionalData:aad(draft.id,generation)},key,encoder.encode(JSON.stringify(draft)));
    return {id:draft.id,generation,salt,iv,ciphertext};
}
export async function unsealWithKey(row,key) {
    if(!row || !UUID.test(row.id) || !Number.isSafeInteger(row.generation) || row.generation<1) throw new Error('Borrador no válido.');
    const bytes=await crypto.subtle.decrypt({name:'AES-GCM',iv:row.iv,additionalData:aad(row.id,row.generation)},key,row.ciphertext);
    const draft=JSON.parse(decoder.decode(bytes));
    if (draft.id!==row.id || draft.version!==1) throw new Error('Versión de borrador no admitida.');
    return draft;
}
export async function unlock(row,pass) {
    const {key}=await makeKey(pass,row.salt);
    return {key,draft:await unsealWithKey(row,key)};
}
async function openDb() {
    requireVault();
    return new Promise((resolve,reject)=>{
        const req=indexedDB.open(DB_NAME,1);
        req.onupgradeneeded=()=>{ req.result.createObjectStore('vault',{keyPath:'id'}); };
        req.onsuccess=()=>resolve(req.result);
        req.onerror=()=>reject(new Error('No se pudo abrir la bóveda local.'));
        req.onblocked=()=>reject(new Error('Cierre otras pestañas de trabajo sin conexión.'));
    });
}
async function transaction(mode,work) {
    const db=await openDb();
    try {
        return await new Promise((resolve,reject)=>{
            const tx=db.transaction('vault',mode);
            let result;
            let error;
            tx.oncomplete=()=>resolve(result);
            tx.onabort=()=>reject(error||new Error('No se guardó la copia local; revise el almacenamiento disponible.'));
            tx.onerror=()=>{}; // abort handler reports a failed transaction.
            const fail=e=>{error=e;tx.abort();};
            try { work(tx.objectStore('vault'),v=>{result=v;},fail); } catch(e){fail(e);}
        });
    } finally { db.close(); }
}
export const listDrafts=()=>transaction('readonly',(store,done)=>{store.getAllKeys().onsuccess=e=>done(e.target.result);});
export const loadDraft=id=>transaction('readonly',(store,done)=>{store.get(id).onsuccess=e=>done(e.target.result);});
export async function persist(draft,key,salt,expectedGeneration) {
    const row=await seal(draft,key,salt,expectedGeneration+1);
    return transaction('readwrite',(store,done,fail)=>{
        store.get(row.id).onsuccess=e=>{
            const prior=e.target.result;
            if((prior?.generation||0)!==expectedGeneration) {fail(new Error('Otra pestaña cambió esta copia. Bloquee y vuelva a abrirla.'));return;}
            if(!prior){
                store.count().onsuccess=count=>{
                    if(count.target.result>=MAX_DRAFTS){fail(new Error('Máximo de ocho borradores locales. Retire uno antes de continuar.'));return;}
                    store.put(row);done(row.generation);
                };
            }else{store.put(row);done(row.generation);}
        };
    });
}
export const deleteDraft=(id,generation)=>transaction('readwrite',(store,done,fail)=>{
    store.get(id).onsuccess=e=>{
        if(e.target.result?.generation!==generation){fail(new Error('La copia cambió en otra pestaña.'));return;}
        store.delete(id);done(true);
    };
});
function bytesToBase64(bytes) {
    let s='';
    for(let i=0;i<bytes.length;i+=16384) s+=String.fromCharCode(...bytes.subarray(i,i+16384));
    return btoa(s);
}
export function decodeFile(file) {
    const data=Uint8Array.from(atob(file.data),c=>c.charCodeAt(0));
    if(data.length!==file.size || data.length<1 || data.length>MAX_FILE) throw new Error('Archivo local no válido.');
    return data;
}
export async function appendFile(draft,file) {
    if(draft.phase!=='editing' && draft.phase!=='attachment-rejected') throw new Error('El envío está congelado.');
    if(file.size<1 || file.size>MAX_FILE || draft.files.length>=MAX_LOCAL_FILES ||
        draft.files.reduce((n,f)=>n+f.size,0)+file.size>MAX_LOCAL_BYTES) throw new Error('Límite local: cinco archivos, 5 MiB por archivo y 10 MiB en total.');
    const bytes=new Uint8Array(await file.arrayBuffer());
    const hash=Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',bytes)),n=>n.toString(16).padStart(2,'0')).join('');
    if(draft.files.some(f=>f.sha===hash)) throw new Error('El archivo ya está en esta copia.');
    draft.files.push({id:crypto.randomUUID(),name:file.name.slice(0,255),type:file.type||'application/octet-stream',size:bytes.length,sha:hash,data:bytesToBase64(bytes),applied:false});
}
export function pendingOperation(draft) {
    if(draft.phase==='editing' || draft.phase==='attachment-rejected' || draft.phase==='conflict' || draft.phase==='complete') return null;
    if(!draft.record) return {id:draft.operation,fields:draft.fields,file:null};
    const file=draft.files.find(f=>!f.applied);
    if(!file) return null;
    return {id:file.id,fields:{action:'attach',assignment:draft.context.assignment,record:draft.record,revision:draft.revision},file};
}
export function acknowledge(draft,op,receipt) {
    if(receipt.state!=='APPLIED'||receipt.operation!==op.id||!UUID.test(receipt.record)||!REV.test(receipt.revision)||
       (draft.record && receipt.record!==draft.record) || (op.fields.action==='update' && receipt.record!==op.fields.record))
        throw new Error('Respuesta de sincronización no verificable.');
    draft.record=receipt.record; draft.revision=receipt.revision;
    if(op.file) op.file.applied=true;
    draft.phase=draft.files.some(f=>!f.applied)?'sending':'complete';
}
export async function handshake(draft,fetcher=fetch) {
    const path=endpoint(draft.context.path);
    const url=new URL(path,location.origin);
    url.searchParams.set('assignment',draft.context.assignment);
    url.searchParams.set('offline_context','1');
    const response=await fetcher(url,{credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'application/json'},signal:AbortSignal.timeout(30000)});
    if(!response.ok) throw new Error('La sesión o asignación ya no está disponible. Inicie sesión y vuelva a intentar.');
    const data=await response.json();
    if(data.protocol!==PROTOCOL || data.tenant!==draft.context.tenant || data.author!==draft.context.author ||
       data.assignment!==draft.context.assignment || typeof data.token!=='string' || !data.token)
        throw new Error('La sesión corresponde a otro docente, institución o asignación. No se enviaron datos.');
    return data.token;
}
export async function transmit(draft,op,token,fetcher=fetch) {
    const post=new FormData();
    for(const [name,val] of Object.entries(op.fields)) {
        if(name==='students'){for(const id of val)post.append('students[]',id);}
        else post.append(name,val);
    }
    post.append('_token',token);
    post.append('_offline_operation',op.id);
    post.append('_offline_tenant',draft.context.tenant);
    post.append('_offline_author',draft.context.author);
    if(op.file) post.append('support',new Blob([decodeFile(op.file)],{type:op.file.type}),op.file.name);
    const response=await fetcher(endpoint(draft.context.path),{method:'POST',body:post,credentials:'same-origin',cache:'no-store',redirect:'error',headers:{Accept:'application/json'},signal:AbortSignal.timeout(90000)});
    const body=await response.json();
    if(response.ok){acknowledge(draft,op,body);delete draft.rejection;return;}
    if(response.status===409 && body.state==='CONFLICT') {draft.phase='conflict';draft.rejection=body.code==='OPERATION_REUSED'?'OPERATION_REUSED':'REVISION_CHANGED';return;}
    if(response.status===422 && body.state==='REJECTED'){
        draft.rejection=['INVALID_OPERATION','CLOSURE_REQUIRES_ONLINE','INVALID_SUPPORT','UNEXPECTED_SUPPORT','INVALID_ENCODING','INVALID_RECORD','VALIDATION_FAILED'].includes(body.code)?body.code:'REJECTED';
        if(op.file) draft.phase='attachment-rejected';
        else {draft.phase='editing';draft.operation=crypto.randomUUID();}
        return;
    }
    throw new Error('Respuesta no confirmada. La copia sigue pendiente con el mismo identificador de operación.');
}
