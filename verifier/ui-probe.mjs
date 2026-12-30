import {spawn} from 'node:child_process';
import fs from 'node:fs'; import path from 'node:path'; import http from 'node:http';
import {fileURLToPath} from 'node:url';
// 界面实证：无头 Chromium 打开构建后前端（静态托管 + /api 代理到真实后端），
// 店员登录截图（桌面/移动）、新建预订禁用态、44px 触控实测、客户视角新建可用。
// 前置：solution setup.sh 已跑；cd solution/frontend && npm ci && npm run build。
// 用法：node verifier/ui-probe.mjs [截图输出目录，默认 evidence]
const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const build = path.join(root, 'solution', 'build', 'backend');
const dist = path.join(root, 'solution', 'frontend', 'dist');
const outDir = process.argv[2] ? path.resolve(process.argv[2]) : path.join(root, 'evidence');
if (!fs.existsSync(path.join(build, 'artisan')) || !fs.existsSync(path.join(dist, 'index.html'))) {
  console.log('FAIL 前置缺失：先跑 solution setup.sh 与前端 npm run build'); process.exit(1);
}
let pass = 0, fail = 0;
const check = (name, ok, extra = '') => { console.log((ok ? 'PASS ' : 'FAIL ') + name + (extra ? ' ' + extra : '')); ok ? pass++ : fail++; };
const sleep = ms => new Promise(r => setTimeout(r, ms));
function findChrome() {
  if (process.env.CHROME_BIN) return process.env.CHROME_BIN;
  const base = path.join(process.env.HOME, '.cache/ms-playwright');
  const dirs = fs.existsSync(base) ? fs.readdirSync(base).filter(x => x.startsWith('chromium')).sort().reverse() : [];
  for (const dir of dirs) for (const rel of ['chrome-headless-shell-linux64/chrome-headless-shell', 'chrome-linux64/chrome', 'chrome-linux/chrome']) {
    const p = path.join(base, dir, rel); if (fs.existsSync(p)) return p;
  }
  return null;
}
const chromeBin = findChrome();
if (!chromeBin) { console.log('FAIL 未找到 Chromium，可用 CHROME_BIN 指定'); process.exit(1); }
console.log('CHROME ' + chromeBin);
const API_PORT = Number(process.env.UI_API_PORT || 18097), WEB_PORT = Number(process.env.UI_WEB_PORT || 18098), CDP_PORT = Number(process.env.UI_CDP_PORT || 19296);
const router = path.join(build, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
const api = spawn('php', ['-S', `127.0.0.1:${API_PORT}`, router],
  {cwd: path.join(build, 'public'), stdio: 'ignore', env: {...process.env, PHP_CLI_SERVER_WORKERS: '4'}});
const mime = {'.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.svg': 'image/svg+xml', '.png': 'image/png'};
const web = http.createServer((req, res) => {
  if (req.url.startsWith('/api/')) {
    const chunks = []; req.on('data', c => chunks.push(c)); req.on('end', () => {
      const body = Buffer.concat(chunks);
      const up = http.request({host: '127.0.0.1', port: API_PORT, path: req.url, method: req.method,
        headers: {...req.headers, host: `127.0.0.1:${API_PORT}`, 'content-length': body.length}}, r2 => {
        res.writeHead(r2.statusCode, r2.headers); r2.pipe(res);
      });
      up.on('error', e => { res.writeHead(502); res.end(String(e)); }); up.end(body);
    });
    return;
  }
  let p = path.join(dist, req.url === '/' ? 'index.html' : req.url.split('?')[0]);
  if (!fs.existsSync(p) || fs.statSync(p).isDirectory()) p = path.join(dist, 'index.html');
  res.writeHead(200, {'Content-Type': mime[path.extname(p)] || 'application/octet-stream'});
  fs.createReadStream(p).pipe(res);
});
await new Promise(r => web.listen(WEB_PORT, '127.0.0.1', r));
const chrome = spawn(chromeBin, ['--headless', '--disable-gpu', '--no-sandbox',
  `--remote-debugging-port=${CDP_PORT}`, '--remote-debugging-address=127.0.0.1', 'about:blank'], {stdio: 'ignore'});
let ws, msgId = 0; const pending = new Map();
function cdp(method, params = {}) {
  return new Promise((resolve, reject) => { const id = ++msgId;
    const timer = setTimeout(() => { pending.delete(id); reject(new Error('cdp timeout ' + method)); }, 30000);
    pending.set(id, {resolve: v => { clearTimeout(timer); resolve(v); },
                     reject: e => { clearTimeout(timer); reject(e); }});
    ws.send(JSON.stringify({id, method, params})); });
}
async function evaluate(expression) {
  const r = await cdp('Runtime.evaluate', {expression, awaitPromise: true, returnByValue: true});
  if (r.exceptionDetails) throw new Error(JSON.stringify(r.exceptionDetails).slice(0, 500));
  return r.result.value;
}
async function waitFor(expr, label, tries = 60) {
  for (let i = 0; i < tries; i++) { try { if (await evaluate(expr)) return true; } catch (e) {} await sleep(500); }
  throw new Error('timeout waiting ' + label);
}
const setVal = (sel, val) => evaluate(`(()=>{const el=document.querySelector('${sel}');
  const setter=Object.getOwnPropertyDescriptor(Object.getPrototypeOf(el),'value').set;
  setter.call(el,${JSON.stringify(val)});el.dispatchEvent(new Event('input',{bubbles:true}));return el.value;})()`);
async function loginAs(email) {
  await evaluate(`(()=>{const b=document.querySelector('[data-testid=logout-btn]');if(b)b.click();
    localStorage.removeItem('b5_token');return true;})()`);
  await waitFor(`!!document.querySelector('[data-testid=login-email]')`, 'login form');
  await setVal('[data-testid=login-email]', email);
  await setVal('[data-testid=login-password]', 'demo1234');
  await evaluate(`document.querySelector('[data-testid=login-btn]').click();true`);
  await waitFor(`document.querySelectorAll('tbody tr.row').length>0`, 'booking rows');
  await sleep(800);
}
async function shot(file) {
  const r = await cdp('Page.captureScreenshot', {format: 'png', captureBeyondViewport: true});
  fs.mkdirSync(outDir, {recursive: true});
  fs.writeFileSync(path.join(outDir, file), Buffer.from(r.data, 'base64'));
  const size = await evaluate(`[document.documentElement.scrollWidth,document.documentElement.scrollHeight]`);
  console.log(`SCREENSHOT ${file} page=${size[0]}x${size[1]} bytes=${fs.statSync(path.join(outDir, file)).size}`);
  return size;
}
try {
  for (let i = 0; i < 60; i++) { try { const r = await fetch(`http://127.0.0.1:${CDP_PORT}/json/list`);
    const list = await r.json(); const page = list.find(t => t.type === 'page');
    if (page) { ws = new WebSocket(page.webSocketDebuggerUrl); break; } } catch (e) {} await sleep(500); }
  await new Promise((resolve, reject) => { ws.onopen = resolve; ws.onerror = reject; });
  ws.onmessage = ev => { const m = JSON.parse(ev.data);
    if (m.id && pending.has(m.id)) { const p = pending.get(m.id); pending.delete(m.id);
      m.error ? p.reject(new Error(JSON.stringify(m.error))) : p.resolve(m.result); } };
  await cdp('Page.enable'); await cdp('Runtime.enable');
  await cdp('Emulation.setDeviceMetricsOverride', {width: 1440, height: 900, deviceScaleFactor: 1, mobile: false});
  await cdp('Page.navigate', {url: `http://127.0.0.1:${WEB_PORT}/`});
  await waitFor(`!!document.querySelector('[data-testid=login-email]')`, 'initial login');
  const loginText = await evaluate(`document.body.innerText`);
  check('登录页无明文演示密码', !loginText.includes('demo1234'));
  await loginAs('staff@demo.local');
  await evaluate(`document.querySelector('tbody tr.row').click();true`);
  await waitFor(`!!document.querySelector('[data-testid=detail]')`, 'detail');
  await sleep(500);
  const staffState = await evaluate(`(()=>{const q=s=>document.querySelector(s);return {
    createDisabled:q('[data-testid=create-btn]').disabled,
    petDisabled:q('[data-testid=pet-id]').matches(':disabled'),
    roomDisabled:q('[data-testid=room-id]').matches(':disabled'),
    checkinDateDisabled:q('[data-testid=checkin-date]').matches(':disabled'),
    cancelDisabled:q('[data-testid=cancel-btn]').disabled,
    cancelTitle:q('[data-testid=cancel-btn]').title,
    hint:q('[data-testid=create-hint]').innerText,
    bodyHasPassword:document.body.innerText.includes('demo1234'),
    bodyHasEnglishRole:/customer 仅|staff \\/ admin/.test(document.body.innerText),
    total:q('[data-testid=stat-total]').innerText};})()`);
  console.log('STAFF_STATE ' + JSON.stringify(staffState));
  check('店员视角新建预订按钮禁用', staffState.createDisabled === true);
  check('店员视角新建表单全禁用（宠物/房间/日期）',
    staffState.petDisabled && staffState.roomDisabled && staffState.checkinDateDisabled);
  check('店员视角禁用原因标明新建取消归客户', staffState.hint.includes('新建与取消预订归客户'));
  check('店员视角取消按钮禁用并标原因', staffState.cancelDisabled && staffState.cancelTitle.includes('取消预订归客户'));
  check('页面无明文密码与英文混排权限说明', !staffState.bodyHasPassword && !staffState.bodyHasEnglishRole);
  await shot('frontend-desktop.png');
  await cdp('Emulation.setDeviceMetricsOverride', {width: 390, height: 844, deviceScaleFactor: 1, mobile: true});
  await sleep(800);
  const touch = await evaluate(`(()=>{const els=[...document.querySelectorAll('button,input,select')]
    .filter(el=>{const r=el.getBoundingClientRect();const cs=getComputedStyle(el);
      return r.width>0&&r.height>0&&cs.visibility!=='hidden'&&cs.display!=='none';});
    const items=els.map(el=>{const r=el.getBoundingClientRect();
      return {tag:el.tagName,testid:el.dataset.testid||'',text:(el.innerText||el.value||'').slice(0,20),
        w:Math.round(r.width*10)/10,h:Math.round(r.height*10)/10};});
    const bad=items.filter(x=>x.h<44);
    return {count:items.length,minH:Math.min(...items.map(x=>x.h)),minW:Math.min(...items.map(x=>x.w)),bad:bad.slice(0,10),
      scrollW:document.documentElement.scrollWidth,innerW:window.innerWidth};})()`);
  console.log('TOUCH_390 ' + JSON.stringify(touch));
  check('移动390触控目标高度全部>=44px', touch.bad.length === 0 && touch.minH >= 44,
    `count=${touch.count} minH=${touch.minH} minW=${touch.minW}`);
  check('移动390无横向溢出', touch.scrollW <= touch.innerW + 1, `scrollW=${touch.scrollW} innerW=${touch.innerW}`);
  await shot('frontend-mobile.png');
  await cdp('Emulation.setDeviceMetricsOverride', {width: 1440, height: 900, deviceScaleFactor: 1, mobile: false});
  await loginAs('customer@demo.local');
  const custState = await evaluate(`(()=>{const q=s=>document.querySelector(s);return {
    createDisabled:q('[data-testid=create-btn]').disabled,petDisabled:q('[data-testid=pet-id]').matches(':disabled'),
    hint:q('[data-testid=create-hint]').innerText,total:q('[data-testid=stat-total]').innerText};})()`);
  console.log('CUSTOMER_STATE ' + JSON.stringify(custState));
  check('客户视角新建预订可用', custState.createDisabled === false && custState.petDisabled === false);
} catch (e) { check('ui-probe runtime', false, String(e.message || e)); }
finally { try { ws && ws.close(); } catch (e) {} chrome.kill('SIGTERM'); api.kill('SIGTERM'); web.close(); }
console.log(`RESULT ui-probe pass=${pass} fail=${fail}`);
process.exit(fail ? 1 : 0);
