/**
 * Real Chromium + IndexedDB + WebCrypto + Service Worker, synthetic HTTP server.
 * Does not impersonate or replace the PHP integration test. Run with a locally
 * installed playwright and chromium, using no institutional data or service.
 */
import assert from 'node:assert/strict';
import {createServer} from 'node:http';
import {readFile} from 'node:fs/promises';
import {fileURLToPath} from 'node:url';
import {createRequire} from 'node:module';
const require=createRequire(import.meta.url);
const {chromium}=require('playwright');
const root=fileURLToPath(new URL('../../public/offline-experience/',import.meta.url));
const tenant='10000000-0000-4000-8000-000000000001', author='10000000-0000-4000-8000-000000000002';
const assignment='10000000-0000-4000-8000-000000000003', period='10000000-0000-4000-8000-000000000004';
const record='10000000-0000-4000-8000-000000000005';
const revA='a'.repeat(64),revB='b'.repeat(64);
const pass='Synthetic test vault phrase 2026!';
let wrongAuthor=false,loseResponse=true,conflict=false,postCount=0;
const receipts=new Map(), posts=[];
const files=new Set(['index.html','offline.css','sw.js','capture.js','vault.js','workspace.js']);
const fixture=`<!doctype html><html><body>
<form id="module-entry" action="/gid/module/EXPERIENCE" method="post">
<input name="_token" value="SHOULD_NOT_BE_IN_VAULT">
<input name="assignment" value="${assignment}"><input name="action" value="save"><select name="period"><option value="${period}" data-start="2026-12-01" data-end="2026-12-31">Periodo</option></select><input name="scope" value="group">
<input name="experience_status" value="PLANNED"><input name="experience_outcome" value="PENDING">
<input name="experience_start" value="2026-12-01"><input name="experience_end" value="2026-12-31">
<input name="title" value="Synthetic private title"><textarea name="content">Synthetic original</textarea>
${["context","justification","objective","participants","innovation","strategy","indicator","evaluation"].map(x=>'<input name="'+x+'" value="Synthetic required field">').join("")}
</form><section data-offline-capture data-tenant="${tenant}" data-author="${author}" data-assignment="${assignment}">
<input data-vault-pass type="password"><input data-vault-confirm type="password"><button data-vault-save>Prepare</button>
<a data-vault-link href="/offline-experience/index.html">Open</a><p role="status"></p></section>
<script type="module" src="/offline-experience/capture.js"></script></body></html>`;
const json=(res,status,data)=>{res.writeHead(status,{'Content-Type':'application/json','Cache-Control':'no-store'});res.end(JSON.stringify(data));};
const server=createServer(async(req,res)=>{
    try {
        const url=new URL(req.url,'http://127.0.0.1');
        if(url.pathname==='/prepare'){res.writeHead(200,{'Content-Type':'text/html','Cache-Control':'no-store'});res.end(fixture);return;}
        if(url.pathname.startsWith('/offline-experience/')){
            const name=url.pathname.slice('/offline-experience/'.length);
            if(!files.has(name)){res.writeHead(404);res.end();return;}
            res.writeHead(200,{'Content-Type':name.endsWith('.html')?'text/html':name.endsWith('.css')?'text/css':'application/javascript'});
            res.end(await readFile(root+name));return;
        }
        if(url.pathname==='/gid/module/EXPERIENCE'&&req.method==='GET'){
            json(res,200,{protocol:'prica-experience-outbox-v1',tenant,author:wrongAuthor?record:author,assignment,token:'fresh-synthetic-token'});return;
        }
        if(url.pathname==='/gid/module/EXPERIENCE'&&req.method==='POST'){
            const chunks=[];for await(const chunk of req)chunks.push(chunk);
            const form=await new Request(url,{method:'POST',headers:req.headers,body:Buffer.concat(chunks)}).formData();
            postCount++;
            assert.equal(form.get('_token'),'fresh-synthetic-token');assert.equal(form.get('_offline_tenant'),tenant);assert.equal(form.get('_offline_author'),author);
            const operation=form.get('_offline_operation'),action=form.get('action');
            if(conflict){json(res,409,{state:'CONFLICT',code:'REVISION_CHANGED'});return;}
            if(receipts.has(operation)){json(res,200,{...receipts.get(operation),replayed:true});return;}
            if(action==='attach'){
                assert.equal(form.get('record'),record);assert.equal(form.get('revision'),revA);
                assert.equal(await form.get('support').text(),'Offline synthetic binary/text evidence');
            }else{assert.equal(action,'save');assert.equal(form.get('content'),'Synthetic changed offline');}
            const receipt={state:'APPLIED',record,operation,revision:action==='attach'?revB:revA,replayed:false};
            receipts.set(operation,receipt);posts.push(action);
            if(loseResponse){loseResponse=false;res.destroy();return;}
            json(res,200,receipt);return;
        }
        res.writeHead(404);res.end();
    }catch(e){console.error(e);res.writeHead(500);res.end();}
});
await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
const url='http://127.0.0.1:'+server.address().port;
let browser;
try{
    browser=await chromium.launch({...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),headless:true,args:['--no-sandbox']});
    const context=await browser.newContext({serviceWorkers:'allow'});
    const page=await context.newPage();
    page.on('dialog',d=>d.accept());
    page.on('pageerror',e=>console.error('PAGE_ERROR',e.message));
    await page.goto(url+'/prepare');
    await page.locator('[data-vault-pass]').fill(pass);await page.locator('[data-vault-confirm]').fill(pass);
    await page.locator('[data-vault-save]').click();
    await page.waitForFunction(()=>document.querySelector('[role=status]').textContent.includes('Copia cifrada guardada'),{},{timeout:25000});
    // Assert the service worker caches exactly four public static assets, not the private page.
    const cached=await page.evaluate(async()=>{const names=await caches.keys();const out=[];for(const n of names){for(const r of await (await caches.open(n)).keys())out.push(new URL(r.url).pathname);}return out.sort();});
    assert.deepEqual(cached,['index.html','offline.css','vault.js','workspace.js'].map(x=>'/offline-experience/'+x).sort());
    const raw=await page.evaluate(async()=>new Promise((resolve,reject)=>{
        const req=indexedDB.open('prica-experience-vault-v1',1);
        req.onsuccess=()=>{const db=req.result;const get=db.transaction('vault').objectStore('vault').getAll();get.onsuccess=()=>{const row=get.result[0];resolve({keys:Object.keys(row).sort(),raw:new TextDecoder().decode(row.ciphertext)});db.close();};};req.onerror=reject;
    }));
    assert.deepEqual(raw.keys,['ciphertext','generation','id','iv','salt']);assert(!raw.raw.includes('Synthetic private title'));assert(!raw.raw.includes('SHOULD_NOT_BE_IN_VAULT'));
    console.log('STATIC_CACHE_AND_ENCRYPTED_IDB=PASS');
    const deepLink=await page.locator('[data-vault-link]').getAttribute('href');
    assert.match(deepLink,/#copy=[0-9a-f-]{36}$/);
    await context.setOffline(true);
    await page.goto(deepLink);
    await page.waitForFunction(()=>document.querySelector('#drafts').options.length===1);
    await page.locator('#pass').fill('incorrect synthetic password');await page.locator('#unlock').click();
    await page.waitForFunction(()=>document.querySelector('#message').textContent.includes('incorrecta'));
    await page.locator('#pass').fill(pass);await page.locator('#unlock').click();
    await page.locator('#local-content').fill('Synthetic changed offline');
    await page.locator('#files').setInputFiles({name:'offline.txt',mimeType:'text/plain',buffer:Buffer.from('Offline synthetic binary/text evidence')});
    await page.waitForFunction(()=>document.querySelector('#message').textContent.includes('Soportes guardados'));
    await page.reload();
    await page.waitForFunction(()=>document.querySelector('#drafts').options.length===1);
    await page.locator('#pass').fill(pass);await page.locator('#unlock').click();
    await page.locator('#local-content').waitFor();
    assert.equal(await page.locator('#local-content').inputValue(),'Synthetic changed offline');
    assert((await page.locator('#file-list').innerText()).includes('offline.txt'));
    console.log('OFFLINE_RELOAD_EDIT_FILE_RECOVERY=PASS');
    await context.setOffline(false);
    await page.locator('#local-experience_end').fill('2027-12-31');
    await page.locator('#sync').click();
    await page.waitForFunction(()=>document.querySelector('#message').textContent.includes('cronograma'));
    assert.equal(postCount,0);
    await page.locator('#local-experience_end').fill('2026-12-31');
    wrongAuthor=true;
    await page.locator('#sync').click();
    await page.waitForFunction(()=>document.querySelector('#message').textContent.includes('otro docente'));
    assert.equal(postCount,0);
    assert.equal(await page.locator('#local-content').isDisabled(),false);
    console.log('WRONG_SESSION_NO_POST=PASS');
    wrongAuthor=false;
    await page.locator('#sync').click();
    await page.waitForFunction(()=>document.querySelector('#message').textContent.includes('Sin confirmación completa'));
    assert.equal(receipts.size,1);
    assert((await page.locator('#phase').innerText()).includes('pendiente'));
    await page.reload();
    await page.waitForFunction(()=>document.querySelector('#drafts').options.length===1);
    await page.locator('#pass').fill(pass);await page.locator('#unlock').click();
    await page.locator('#sync').click();
    await page.waitForFunction(()=>document.querySelector('#phase').textContent.includes('confirmada'));
    assert.deepEqual(posts,['save','attach']);assert.equal(postCount,3);assert.equal(receipts.size,2);
    console.log('LOST_ACK_REPLAY_AND_ATTACHMENT_CHAIN=PASS');
    await page.locator('#remove').click();
    await page.waitForFunction(()=>document.querySelector('#message').textContent.includes('retirada'));
    assert.equal(await page.locator('#drafts option').count(),0);
    // New draft, confirmed conflict; no automatic revision substitution.
    await page.goto(url+'/prepare');
    await page.locator('[data-vault-pass]').fill(pass);await page.locator('[data-vault-confirm]').fill(pass);
    await page.locator('[data-vault-save]').click();await page.waitForFunction(()=>document.querySelector('[role=status]').textContent.includes('Copia cifrada guardada'));
    await page.goto(await page.locator('[data-vault-link]').getAttribute('href'));
    await page.waitForFunction(()=>document.querySelector('#drafts').options.length===1);
    await page.locator('#pass').fill(pass);await page.locator('#unlock').click();
    conflict=true;await page.locator('#sync').click();
    await page.waitForFunction(()=>document.querySelector('#phase').textContent.includes('Conflicto'));
    assert.equal(await page.locator('#sync').isDisabled(),true);
    assert.equal(receipts.size,2);
    console.log('CONFLICT_PRESERVES_COPY=PASS');
    console.log('FINAL_STATUS=B6_06_A3_STATIC_BROWSER_SYNTHETIC_PASS');
}finally{await browser?.close();await new Promise(resolve=>server.close(resolve));}
