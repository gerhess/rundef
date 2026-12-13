import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import {pathToFileURL} from 'node:url';
const {chromium}=await import(pathToFileURL(process.env.RUNDEF_BROWSER_MODULE));
const base=process.env.RUNDEF_IMPROVEMENT_URL, evidence=process.env.RUNDEF_IMPROVEMENT_EVIDENCE;
assert.match(base,/^http:\/\/127\.0\.0\.1:\d+$/);
const browser=await chromium.launch({executablePath:process.env.RUNDEF_CHROMIUM,headless:true,args:['--no-sandbox']});
const page=await browser.newPage({viewport:{width:1440,height:1050},locale:'es-AR'}),errors=[],external=[],checks=[];
page.on('pageerror',e=>errors.push(e.message));
await page.route('**/*',route=>{const url=new URL(route.request().url());if(url.origin===base||['data:','blob:'].includes(url.protocol))return route.continue();external.push(url.origin);return route.abort();});
try{
 await page.goto(base);await page.locator('input[name=username]').fill('admin');await page.locator('input[name=password]').fill(process.env.RUNDEF_ADMIN_PASSWORD);await page.locator('.dyn-login-card button').first().click();await page.locator('[data-app-id]').first().waitFor();
 await page.evaluate(async id=>{const session=(await(await fetch('/api/auth/me')).json()).data;const response=await fetch('/api/applications/active',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':session.csrf},body:JSON.stringify({id})});if(!response.ok)throw new Error('Cannot select disposable application');localStorage.setItem('rundef_active_application',id);},process.env.RUNDEF_IMPROVEMENT_APP);
 await page.goto(base+'/?improvement=1#improvements');await page.locator('.improvement-panel').waitFor();
 await page.locator('.improvement-policy').selectOption('quality.ui');await page.getByRole('button',{name:'Comprobar versión activa',exact:true}).click();
 await page.locator('.improvement-detail [data-observation-status=OPEN]').waitFor();await page.getByRole('button',{name:'Preparar mejora',exact:true}).waitFor();
 checks.push('Comprobación de versión activa presenta regresión y evidencia');
 assert.equal(await page.locator('.improvement-cases li').count(),3);assert.equal(await page.locator('.improvement-detail details[open]').count(),0);
 assert.equal(await page.locator('.improvement-detail script,.improvement-signals script').count(),0);
 assert.ok(!(await page.locator('.improvement-panel').innerText()).includes('never-copy'));
 checks.push('Señales no exponen entradas ni mensajes privados');
 await page.screenshot({path:evidence+'/improvement-open.png',fullPage:true});
 await page.getByRole('button',{name:'Preparar mejora',exact:true}).click();await page.locator('.improvement-detail [data-observation-status=BUILD_LINKED]').waitFor();
 await page.locator('.improvement-detail a[href="#builds"]').waitFor();assert.equal(await page.getByRole('button',{name:'Preparar mejora',exact:true}).count(),0);
 checks.push('Preparar mejora vincula construcción y conserva revisión separada');

 await page.screenshot({path:evidence+'/improvement-linked.png',fullPage:true});
 await page.evaluate(()=>{location.hash='tenants';});await page.locator('.tenant-panel').waitFor();
 await page.getByRole('button',{name:'Registrar cliente aislado',exact:true}).click();
 await page.locator('.dyn-modal input[name=id]').fill('browser-client');await page.locator('.dyn-modal input[name=name]').fill('Cliente de navegador');await page.locator('.dyn-modal .save').click();
 const client=page.locator('.tenant-list section').filter({hasText:'Cliente de navegador'});await client.waitFor();assert.ok((await client.innerText()).includes('Aislamiento activo'));
 await client.getByRole('button',{name:'Administrar membresía',exact:true}).click();await page.locator('.dyn-modal input[name=username]').fill('admin');await page.locator('.dyn-modal .save').click();await page.locator('.dyn-toast').filter({hasText:'Membresía actualizada.'}).last().waitFor();
 checks.push('Administrador registra cliente aislado y gestiona membresía en Studio');
 await page.screenshot({path:evidence+'/tenant-client.png',fullPage:true});
 assert.equal(errors.length,0,JSON.stringify(errors));assert.equal(external.length,0,JSON.stringify(external));
 await fs.writeFile(evidence+'/result.json',JSON.stringify({passed:true,checks,page_errors:errors,external_requests:external},null,2));
}catch(error){await fs.writeFile(evidence+'/result.json',JSON.stringify({passed:false,checks,error:error.message,page_errors:errors,external_requests:external},null,2));await page.screenshot({path:evidence+'/improvement-failed.png',fullPage:true}).catch(()=>{});throw error;}finally{await browser.close();}
