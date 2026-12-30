import {createRequire} from 'node:module';
import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import assert from 'node:assert/strict';

const {chromium}=createRequire(import.meta.url)(resolve(process.env.PROBE_PLAYWRIGHT));
const {ports,cookies,pairs}=JSON.parse(readFileSync(0,'utf8'));
const browser=await chromium.launch({args:['--disable-background-networking','--no-proxy-server','--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1']});
try {
    const pages=[], errors=[], times={};
    for (const port of ports) {
        assert(Number.isInteger(port) && port>1024 && port<=65535);
        const origin=`http://127.0.0.1:${port}`;
        const context=await browser.newContext({viewport:{width:1440,height:1000}});
        await context.addCookies(Object.entries(cookies).map(([name,value])=>({name,value,url:origin+'/pilot/'})));
        const page=await context.newPage();
        page.on('pageerror',()=>errors.push('js'));
        page.on('response',r=>{if(r.status()>=400) errors.push(`${r.status()} ${r.request().resourceType()}`);});
        await page.addInitScript(()=>{
            let seen=false;
            function frame(){
                const row=document.querySelector('.fm2-otiz-v2-register-table tbody tr');
                const link=row?.querySelector('a[href]');
                const box=link?.getBoundingClientRect();
                const visible=box?.width>0 && box.height>0 && box.top>=0 && box.bottom<innerHeight &&
                    !document.documentElement.classList.contains('fm2-preload-enabled') &&
                    link.checkVisibility({opacityProperty:true,visibilityProperty:true}) &&
                    link.contains(document.elementFromPoint(box.x+box.width/2,box.y+box.height/2)) && /\d/.test(row.innerText);
                if(visible && seen){ window.probeVisible=performance.now();return; }
                seen=visible;requestAnimationFrame(frame);
            }
            requestAnimationFrame(frame);
        });
        pages.push([page,origin+'/pilot/otiz/payments?filter=drafts&year=2026']);
    }
    let reference;
    for(let i=0;i<=pairs;i++) for (const n of (i%2?[1,0]:[0,1])) {
        const [page,url]=pages[n];
        await page.bringToFront();
        const response=await page.goto(url,{waitUntil:'domcontentloaded',timeout:15000});
        assert.equal(response.status(),200);assert.equal(page.url(),url);
        await page.evaluate(async()=>{ await window.FMonitorFieldLifecycle?.ready; });
        await page.waitForFunction(()=>window.probeVisible>0,null,{timeout:5000});
        const result=await page.evaluate(()=>{
            const nav=performance.getEntriesByType('navigation')[0];
            const rows=document.querySelectorAll('.fm2-otiz-v2-register-table tbody tr');
            return {http:nav.responseEnd-nav.requestStart,visible:window.probeVisible,rows:rows.length,
                table:[...rows].map(r=>r.innerText).join('\n')};
        });
        assert.equal(result.rows,25);reference??=result.table;
        assert(result.table===reference,'register text mismatch');assert.deepEqual(errors,[]);
        for (const key of ['http','visible']) (times[`v${n+2}.${key}`]??=[]).push(result[key]);
    }
    console.log(JSON.stringify({version:browser.version(),times}));
} finally { await browser.close(); }
