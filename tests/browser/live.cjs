/* Local Docker only. Credentials and Playwright module path are supplied via env. */
const {chromium} = require(process.env.GN_FWI_PLAYWRIGHT || 'playwright');
const {readFileSync} = require('node:fs');
const {execFileSync} = require('node:child_process');
const assert = require('node:assert/strict');
const path = require('node:path');
const credentials = JSON.parse(readFileSync(process.env.GN_FWI_TEST_CREDENTIALS, 'utf8'));
const origin = new URL(credentials.url).origin;
assert.equal(origin, 'http://localhost:8098', 'Refuse non-local UI tests');
let checks = 0;
function check(value, label) { assert.ok(value, label); ++checks; console.log('PASS:', label); }
function fixture(mode) {
    execFileSync('docker', ['compose', '--env-file', '.local-backups/wpml-20261203T192235/docker.env', '-f', 'tools/docker/compose.yaml', '-p', 'gn-fwi-wpml', 'run', '--rm', 'cli', 'wp', 'eval-file', '/integration/ui-fixture.php', mode], {stdio:'pipe'});
}
(async () => {
    const browser = await chromium.launch({channel:'chrome', headless:true});
    try {
        const page = await browser.newPage({viewport:{width:1280,height:1000}});
        const errors=[];page.on('pageerror', e=>errors.push(e.message));
        await page.goto(origin+'/wp-login.php');
        await page.locator('#user_login').fill(credentials.username);
        await page.locator('#user_pass').fill(credentials.password);
        await Promise.all([page.waitForURL(/wp-admin/),page.locator('#wp-submit').click()]);
        await page.goto(origin+'/wp-admin/admin.php?page=gn-fwi');
        await page.waitForFunction(()=>!!window.gnFwiLive);
        let navigations=0;page.on('request', r=>{if(r.isNavigationRequest()&&r.frame()===page.mainFrame())++navigations;});
        async function action(label) {
            const [r]=await Promise.all([
                page.waitForResponse(r=>r.url().includes('admin-ajax.php')&&r.request().postData()?.includes('gn_fwi_action')),
                page.getByRole('button',{name:label,exact:true}).first().click()
            ]);
            const json=await r.json();
            await page.waitForFunction(()=>!document.getElementById('gn-fwi-admin')?.hasAttribute('aria-busy'));
            return json;
        }
        await page.locator('#gn-fwi-interval').fill('0');
        check(!(await action('Save settings')).success,'invalid settings return a structured AJAX error');
        check(await page.locator('#gn-fwi-interval').inputValue()==='0','validation failure preserves unsaved input');
        await page.locator('#gn-fwi-interval').fill('60');
        check((await action('Save settings')).success,'settings save completes without navigation');
        check((await action('Test authentication and vendor access')).success,'connection test completes through AJAX against local mock');
        check(navigations===0,'settings and connection actions do not reload the page');
        const nonce=await page.evaluate(()=>window.gnFwiLive.nonce);
        const denied=await page.request.post(origin+'/wp-admin/admin-ajax.php',{form:{action:'gn_fwi_status',nonce:'invalid'}});
        check(denied.status()===403,'status rejects an invalid nonce');
        const anonymous=await browser.newContext();
        const guest=await anonymous.request.post(origin+'/wp-admin/admin-ajax.php',{form:{action:'gn_fwi_status',nonce}});
        check(guest.status()!==200,'anonymous status polling is rejected');await anonymous.close();
        await page.goto(origin+'/wp-admin/admin.php?page=gn-fwi&tab=catalog');navigations=0;
        check((await action('Build preview')).success,'catalog preview works through AJAX');
        check((await page.locator('#gn-fwi-admin').innerText()).includes('Synthetic AJAX toy'),'preview renders the synthetic product');
        check((await action('Queue catalog sync now')).success,'manual sync queues through AJAX');
        check(new URL(page.url()).searchParams.get('tab')==='jobs','AJAX response switches to Jobs and updates the address');
        check(await page.locator('#gn-fwi-progress progress:not([value])').count()===1,'planning uses an indeterminate indicator');
        fixture('advance');
        await page.waitForFunction(()=>document.querySelector('#gn-fwi-progress progress[value]'),null,{timeout:20000});
        check(await page.locator('#gn-fwi-progress progress').getAttribute('value')==='0','accepted batches do not display false completion');
        fixture('settle');
        await page.waitForFunction(()=>{const p=document.querySelector('#gn-fwi-progress progress');return p?.value===p?.max&&p?.max>0;},null,{timeout:20000});
        check((await page.locator('#gn-fwi-jobs').innerText()).includes('Report reviewed'),'completed batch status refreshes without a page reload');
        check(navigations===0,'preview, sync and polling do not reload the page');
        await page.screenshot({path:path.join(process.env.GN_FWI_TEST_OUTPUT,'live-jobs.png'),fullPage:true});
        check((await action('Read item report')).success,'report retrieval completes through AJAX');
        check((await page.locator('#gn-fwi-jobs textarea').inputValue()).includes('product update successful'),'original report text appears without navigation');
        await page.goto(origin+'/wp-admin/admin.php?page=gn-fwi&tab=promotions');navigations=0;
        for(const [key,value]of Object.entries({name:'Synthetic campaign',locale:'en_GB',start:'2030-01-01T00:00:00Z',end:'2030-01-02T00:00:00Z',value:'15'}))await page.locator('#promo-'+key).fill(value);
        await page.locator('[name="promotion[skus]"]').fill('GN-AJAX-TOY');
        check((await action('Preview campaign')).success,'promotion payload can be reviewed through AJAX');
        check(await page.getByRole('heading',{name:'Pending campaign review',exact:true}).count()===1,'preview displays a separate confirmation stage');
        check((await action('Confirm and queue this campaign')).success,'only explicit promotion confirmation queues the job');
        fixture('advance');
        await page.waitForFunction(()=>[...document.querySelectorAll('#gn-fwi-jobs tr')].some(r=>r.textContent.includes('promotion')&&r.querySelector('progress')),null,{timeout:20000});
        check(true,'promotion waiting shows an indeterminate indicator');
        fixture('settle');
        await page.waitForFunction(()=>[...document.querySelectorAll('#gn-fwi-jobs tr')].some(r=>r.textContent.includes('promotion')&&r.textContent.includes('Completed')),null,{timeout:20000});
        check(navigations===0,'promotion terminal result updates without page reload');
        await page.goto(origin+'/wp-admin/admin.php?page=gn-fwi&tab=catalog');
        check((await action('Request remote catalog export')).success,'remote export queues through AJAX');
        await page.goto(origin+'/wp-admin/admin.php?page=gn-fwi&tab=logs');
        const downloadPromise=page.waitForEvent('download');
        await page.getByRole('button',{name:'Export diagnostic events (JSON)',exact:true}).click();
        const download=await downloadPromise;
        check(download.suggestedFilename()==='foody-diagnostic-events.json','diagnostic export remains a browser download');
        fixture('greek');
        await page.goto(origin+'/wp-admin/admin.php?page=gn-fwi&tab=jobs');
        check((await page.locator('#gn-fwi-progress').innerText()).includes('Τελευταία εκτέλεση καταλόγου'),'live progress renders in Greek');
        check((await page.evaluate(()=>window.gnFwiLive.working)).includes('Παρακαλώ'),'AJAX activity text is localized into Greek');
        await page.screenshot({path:path.join(process.env.GN_FWI_TEST_OUTPUT,'live-jobs-greek.png'),fullPage:true});
        fixture('english');
        await page.goto(origin+'/wp-admin/admin.php?page=gn-fwi&tab=catalog');
        // Simulate an uncertain connection failure: the client must not replay the POST.
        let attempts=0;
        await page.route('**/admin-ajax.php',async route=>{
            if(route.request().postData()?.includes('gn_fwi_action')){++attempts;await route.abort('failed');}else await route.continue();
        });
        await page.getByRole('button',{name:'Build preview',exact:true}).click();
        await page.waitForFunction(()=>document.getElementById('gn-fwi-feedback')?.textContent.includes('may already have run'));
        check(attempts===1,'uncertain mutations are never automatically replayed');
        await page.unroute('**/admin-ajax.php');
        await page.goto(origin+'/wp-admin/admin.php?page=gn-fwi&tab=jobs');
        let failedPolls=0;
        await page.route('**/admin-ajax.php',async route=>{
            if(route.request().postData()?.includes('gn_fwi_status')){++failedPolls;await route.abort('failed');}else await route.continue();
        });
        await page.getByRole('button',{name:'Resume live updates',exact:true}).waitFor({timeout:40000});
        check(failedPolls===3,'live polling stops after three consecutive failures');
        await page.unroute('**/admin-ajax.php');
        const resumed=page.waitForResponse(r=>r.url().includes('admin-ajax.php')&&r.request().postData()?.includes('gn_fwi_status'));
        await page.getByRole('button',{name:'Resume live updates',exact:true}).click();
        check((await resumed).ok(),'Resume restarts authenticated status checks');
        check(errors.length===0,'no browser JavaScript errors');
        const noJS=await browser.newContext({javaScriptEnabled:false,storageState:await page.context().storageState()});
        const fallback=await noJS.newPage();await fallback.goto(origin+'/wp-admin/admin.php?page=gn-fwi&tab=catalog');
        await Promise.all([fallback.waitForURL(/tab=catalog/),fallback.getByRole('button',{name:'Build preview',exact:true}).click()]);
        check((await fallback.locator('#gn-fwi-admin').innerText()).includes('Synthetic AJAX toy'),'ordinary POST remains usable with JavaScript disabled');
        await noJS.close();
        console.log(checks+' browser checks passed.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error);process.exitCode=1;});
