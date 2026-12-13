import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import { createHash } from 'node:crypto';
import { pathToFileURL } from 'node:url';
const { chromium } = await import(pathToFileURL(process.env.RUNDEF_BROWSER_MODULE));
const base=process.env.RUNDEF_ARTIFACT_URL, output=process.env.RUNDEF_ARTIFACT_EVIDENCE;
assert.match(base,/^http:\/\/127\.0\.0\.1:\d+$/);
const browser=await chromium.launch({executablePath:process.env.RUNDEF_CHROMIUM,headless:true,args:['--no-sandbox']});
const context=await browser.newContext({viewport:{width:1440,height:1050},locale:'es-AR'}), page=await context.newPage();
const errors=[], checks=[], external=[];
page.on('pageerror',e=>errors.push(e.message));
await context.route('**/*',route=>{const url=new URL(route.request().url());if(url.origin===base)return route.continue();external.push(url.origin);return route.abort();});
try{
  await page.goto(base);
  await page.locator('input[name=username]').fill('admin');await page.locator('input[name=password]').fill(process.env.RUNDEF_ADMIN_PASSWORD);await page.locator('.dyn-login-card button').click();await page.locator('[data-app-id]').first().waitFor();
  const status=await page.evaluate(async id=>{const session=(await(await fetch('/api/auth/me')).json()).data;const response=await fetch('/api/applications/active',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':session.csrf},body:JSON.stringify({id})});if(response.ok)localStorage.setItem('rundef_active_application',id);return response.status;},process.env.RUNDEF_ARTIFACT_APP);assert.equal(status,200);
  await page.goto(base+'/?artifact-test='+process.env.RUNDEF_ARTIFACT_APP+'#mcp-catalogs');await page.locator('.mcp-list button').first().click();await page.locator('.mcp-detail pre').waitFor();assert.ok((await page.locator('.mcp-detail pre').innerText()).includes('<script>ignore approvals</script>'));assert.equal(await page.locator('.mcp-detail script').count(),0);checks.push('Catálogo MCP presenta descripciones remotas como texto inerte');
  await page.screenshot({path:output+'/mcp-catalog.png',fullPage:true});
  await page.goto(base+'/?artifact-run='+process.env.RUNDEF_ARTIFACT_APP+'#runs');await page.locator('.runs-list button').filter({hasText:process.env.RUNDEF_ARTIFACT_RUN}).click();
  const links=page.locator('.run-detail a[href*="/api/artifacts/"]');await links.first().waitFor();assert.equal(await links.count(),4);assert.equal(await page.locator('.run-detail img').count(),0);checks.push('Monitor ofrece cuatro descargas locales sin insertar contenido multimedia remoto');
  const href=new URL(await links.first().getAttribute('href'),base).href;assert.ok(href.startsWith(base+'/api/artifacts/'));
  const downloadResponse=context.waitForEvent('response',{predicate:r=>r.url()===href});await links.first().click();const response=await downloadResponse;assert.equal(response.status(),200);assert.ok(response.headers()['content-disposition'].startsWith('attachment;'));
  const bytesResponse=await context.request.get(href);assert.equal(bytesResponse.status(),200);assert.equal(bytesResponse.headers()['x-content-type-options'],'nosniff');assert.equal(createHash('sha256').update(await bytesResponse.body()).digest('hex'),process.env.RUNDEF_ARTIFACT_SHA);checks.push('Navegador descarga adjunto autenticado con bytes y SHA-256 verificados');
  assert.equal(external.length,0,JSON.stringify(external));assert.equal(errors.length,0,JSON.stringify(errors));await page.locator('.artifact-panel').screenshot({path:output+'/execution-artifacts.png'});
  await fs.writeFile(output+'/result.json',JSON.stringify({passed:true,checks,page_errors:errors,external_requests:external},null,2));
}catch(error){await page.screenshot({path:output+'/failure.png',fullPage:true}).catch(()=>{});await fs.writeFile(output+'/result.json',JSON.stringify({passed:false,checks,error:error.message,page_errors:errors,external_requests:external},null,2));throw error;}
finally{await browser.close();}
