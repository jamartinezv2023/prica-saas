'use strict';
// The worker is scoped to this static subtree; only exact public assets are cached.
const ROOT=new URL('./',self.location.href);
const CACHE='prica-experience-static-r4:'+ROOT.pathname;
const files=['index.html','vault.js','workspace.js','offline.css'];
const urls=files.map(name=>new URL(name,ROOT).href);
self.addEventListener('install',event=>{
    event.waitUntil((async()=>{
        const cache=await caches.open(CACHE);
        try {
            for(const url of urls){
                const response=await fetch(url,{cache:'reload',credentials:'omit',redirect:'error'});
                if(!response.ok || response.redirected || response.url!==url) throw new Error('Static asset unavailable');
                const mime=response.headers.get('Content-Type')||'';
                const valid=url.endsWith('.html')?mime.includes('text/html'):url.endsWith('.css')?mime.includes('text/css'):/javascript|ecmascript/.test(mime);
                if(!valid)throw new Error('Unexpected static asset MIME');
                await cache.put(url,response);
            }
        } catch(e){await caches.delete(CACHE);throw e;}
        await self.skipWaiting();
    })());
});
self.addEventListener('activate',event=>{
    event.waitUntil((async()=>{
        await self.clients.claim();
        // Do not delete an unrelated cache or any IndexedDB draft.
        await caches.delete('prica-experience-static-v1:'+ROOT.pathname);
        await caches.delete('prica-experience-static-r3:'+ROOT.pathname);
    })());
});
self.addEventListener('fetch',event=>{
    if(event.request.method!=='GET')return;
    // A fragment identifies client-side state, not a different HTTP resource.
    // Keep origin, pathname AND query in the exact public allowlist.
    const key=new URL(event.request.url);
    key.hash='';
    if(!urls.includes(key.href))return;
    event.respondWith(caches.open(CACHE).then(cache=>cache.match(key.href)).then(response=>response||fetch(event.request)));
});
