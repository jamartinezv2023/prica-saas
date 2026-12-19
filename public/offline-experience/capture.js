import {requireVault, captureFields, newDraft, makeKey, persist, endpoint} from './vault.js';
const panel=document.querySelector('[data-offline-capture]');
if(panel){
    const form=document.getElementById('module-entry');
    const pass=panel.querySelector('[data-vault-pass]');
    const confirm=panel.querySelector('[data-vault-confirm]');
    const save=panel.querySelector('[data-vault-save]');
    const status=panel.querySelector('[role=status]');
    const link=panel.querySelector('[data-vault-link]');
    save.addEventListener('click',async()=>{
        save.disabled=true;status.textContent='Preparando copia local cifrada…';
        try{
            requireVault();
            if(!navigator.serviceWorker)throw new Error('El navegador no permite el soporte sin conexión.');
            if(pass.value!==confirm.value)throw new Error('Las frases secretas no coinciden.');
            const fields=captureFields(new FormData(form));
            const period=form.querySelector('[name=period]')?.selectedOptions[0];
            const formAction=form.getAttribute('action');
            if(!formAction)throw new Error('Ruta PRICA no válida.');
            const path=endpoint(formAction);
            // Context was rendered by the authenticated page. It is not an offline
            // authorization; the server must verify it again before any sync.
            const context={tenant:panel.dataset.tenant,author:panel.dataset.author,assignment:panel.dataset.assignment};
            const draft=newDraft(context,fields,path);
            if(period?.dataset.start && period?.dataset.end)draft.periodBounds={start:period.dataset.start,end:period.dataset.end};
            const directory=new URL('./',import.meta.url);
            const workerURL=new URL('sw.js?release=r4',directory);
            const registration=await navigator.serviceWorker.register(workerURL,{scope:directory.pathname});
            if(registration.scope!==directory.href)throw new Error('El trabajador estático tiene un alcance inesperado.');
            // Wait for installation/activation. No private page goes into the static cache.
            await new Promise((resolve,reject)=>{
                const deadline=Date.now()+25000;
                const timer=setInterval(()=>{
                    if(registration.active?.state==='activated' && registration.active.scriptURL===workerURL.href){
                        clearInterval(timer);resolve();
                    }else if(Date.now()>deadline){
                        clearInterval(timer);reject(new Error('No se confirmó la versión actual del espacio sin conexión. Mantenga la conexión y reintente.'));
                    }
                },100);
            });
            const {key,salt}=await makeKey(pass.value);
            await persist(draft,key,salt,0);
            pass.value='';confirm.value='';
            const target=new URL('index.html',directory);target.hash='copy='+draft.id;
            link.href=target.href;link.textContent='Abrir esta copia · '+draft.id.slice(0,8);
            status.textContent='Copia cifrada guardada · '+draft.id.slice(0,8)+'. Abra esta copia y verifique que puede desbloquearla antes de desconectarse.';
            link.hidden=false;
        }catch(e){status.textContent=e instanceof Error?e.message:'No se pudo guardar la copia.';}
        finally{save.disabled=false;}
    });
}
