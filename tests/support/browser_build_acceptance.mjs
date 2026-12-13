import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import { pathToFileURL } from 'node:url';

const { chromium } = await import(pathToFileURL(process.env.RUNDEF_BROWSER_MODULE));
const base = process.env.RUNDEF_ACCEPTANCE_URL;
assert.match(base, /^http:\/\/127\.0\.0\.1:\d+$/);
const artifacts = process.env.RUNDEF_ACCEPTANCE_ARTIFACTS;
const browser = await chromium.launch({ executablePath: process.env.RUNDEF_CHROMIUM, headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage({ viewport: { width: 1440, height: 1050 }, locale: 'es-AR' });
const errors = [];
const requests = [];
page.on('pageerror', error => errors.push(error.message));
page.on('response', response => { if (response.url().includes('/api/')) requests.push({ path: new URL(response.url()).pathname, status: response.status() }); });
await page.route('**/*', route => {
  const url = new URL(route.request().url());
  return url.origin === base || ['data:', 'blob:'].includes(url.protocol) ? route.continue() : route.abort();
});
const checks = [];
try {
  await page.goto(base);
  await page.locator('input[name=username]').fill('admin');
  await page.locator('input[name=password]').fill(process.env.RUNDEF_ADMIN_PASSWORD);
  await page.locator('.dyn-login-card button[type=submit], .dyn-login-card button').first().click();
  await page.locator('[data-app-id]').first().waitFor();
  const session = await page.evaluate(async () => (await (await fetch('/api/auth/me')).json()).data);
  const selectApp = async id => {
    const status = await page.evaluate(async ({ id, csrf }) => {
      const r = await fetch('/api/applications/active', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify({ id }) });
      if (r.ok) localStorage.setItem('rundef_active_application', id);
      return r.status;
    }, { id, csrf: session.csrf });
    assert.equal(status, 200);
  };
  if (process.env.RUNDEF_SOURCE_APP) {
    await selectApp(process.env.RUNDEF_SOURCE_APP);
    // A distinct query forces a new document instead of changing only the fragment.
    await page.goto(base + '/?acceptance=' + process.env.RUNDEF_SOURCE_APP + '#builds');
    await page.locator('.build-list button').first().click();
    await page.locator('.build-detail h2').filter({ hasText: 'CANDIDATE_REVIEW' }).waitFor();
    await page.getByRole('button', { name: 'Aprobar y publicar candidato', exact: true }).waitFor();
    // Never click publication during acceptance.
    checks.push('Monitor muestra candidato, evidencias y publicación pendiente');
    await page.screenshot({ path: artifacts + '/candidate-review.png', fullPage: true });
  }
  await selectApp(process.env.RUNDEF_PREVIEW_APP);
  await page.goto(base + '/?acceptance=' + process.env.RUNDEF_PREVIEW_APP + '#view?code=purchases.screen');
  const supplierGrid = page.locator('dyn-grid[entity="purchases.supplier"]');
  const orderGrid = page.locator('dyn-grid[entity="purchases.order"]');
  await supplierGrid.locator('.new').waitFor();
  await orderGrid.locator('.new').waitFor();
  checks.push('Vista generada presenta grillas de proveedores y compras');
  await supplierGrid.locator('.new').click();
  await page.locator('.dyn-modal input[name=name]').fill('Proveedor desde navegador');
  await page.locator('.dyn-modal .save').click();
  await supplierGrid.getByText('Proveedor desde navegador', { exact: true }).waitFor();
  const supplier = await page.evaluate(async () => (await (await fetch('/api/runtime/data/purchases.supplier')).json()).data[0]);
  assert.ok(supplier.id);
  checks.push('Formulario generado registra proveedor y refresca listado');
  const form = async (amount, approved) => {
    await orderGrid.locator('.new').click();
    const supplierField = page.locator('.dyn-modal [name=supplier_id]');
    if (await supplierField.evaluate(el => el.tagName) === 'SELECT') await supplierField.selectOption(supplier.id);
    else await supplierField.fill(supplier.id);
    await page.locator('.dyn-modal input[name=amount]').fill(String(amount));
    await page.locator('.dyn-modal input[name=approved]').setChecked(approved);
  };
  await form(50, false);
  await page.locator('.dyn-modal .save').click();
  await orderGrid.locator('tbody tr[data-id]').first().waitFor();
  await orderGrid.getByText('Proveedor desde navegador', { exact: true }).waitFor();
  checks.push('Grilla actualiza etiquetas de referencias creadas en la misma pantalla');
  checks.push('Formulario registra compra normal y la muestra en listado');
  for (const [amount, message] of [[500, 'Requiere aprobación'], [0, 'Importe inválido'], [-1, 'Importe inválido']]) {
    await form(amount, false);
    await page.locator('.dyn-modal .save').click();
    await page.locator('.dyn-toast').filter({ hasText: message }).last().waitFor();
    assert.equal(await page.locator('.dyn-modal').count(), 1);
    await page.locator('.dyn-modal .cancel').click();
    checks.push(`Formulario rechaza ${amount}: ${message}`);
  }
  const orders = await page.evaluate(async () => (await (await fetch('/api/runtime/data/purchases.order')).json()).data);
  assert.equal(orders.length, 1);
  assert.equal(Number(orders[0].amount), 50);
  assert.equal(requests.filter(item => item.path === '/api/runtime/data/app.menu_item').length, 0, 'La aplicación sin menú no debe consultar app.menu_item');
  checks.push('Aplicación sin menú conserva navegación por vistas sin consultar una entidad ausente');
  assert.equal(errors.length, 0, JSON.stringify(errors));
  await page.screenshot({ path: artifacts + '/purchases-preview.png', fullPage: true });
  await fs.writeFile(artifacts + '/browser.json', JSON.stringify({ passed: true, checks, page_errors: errors, requests }, null, 2));
} catch (error) {
  await page.screenshot({ path: artifacts + '/browser-failure.png', fullPage: true }).catch(() => {});
  await fs.writeFile(artifacts + '/browser.json', JSON.stringify({ passed: false, checks, error: error.message, page_errors: errors, requests }, null, 2));
  throw error;
} finally {
  await browser.close();
}
