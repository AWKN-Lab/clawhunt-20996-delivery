import {spawn, execFileSync} from 'node:child_process';
import fs from 'node:fs'; import path from 'node:path'; import crypto from 'node:crypto';
import {fileURLToPath} from 'node:url';
// 深度实证探针（solution）：重跑种子两次比对、并发争抢最后一间、边界拒绝、
// token 哈希与审计内容、分页末页/越界/多 per_page。只打真实 HTTP API，
// 数据库仅用于计数/哈希/审计断言与构造续住冲突夹具。
// 用法：cd solution && bash setup.sh 后，在交付根目录 node verifier/probe.mjs
const root = path.dirname(path.dirname(fileURLToPath(import.meta.url)));
const build = path.join(root, 'solution', 'build', 'backend');
const dbPath = path.join(build, 'database', 'database.sqlite');
if (!fs.existsSync(path.join(build, 'artisan'))) { console.log('FAIL build missing: 先运行 cd solution && bash setup.sh'); process.exit(1); }
let pass = 0, fail = 0;
const check = (name, ok, extra = '') => { console.log((ok ? 'PASS ' : 'FAIL ') + name + (extra ? ' ' + extra : '')); ok ? pass++ : fail++; };
const db = (sql) => execFileSync('python3', ['-c',
  'import sqlite3,sys,json;c=sqlite3.connect(sys.argv[1]);c.row_factory=sqlite3.Row;' +
  'rows=[dict(r) for r in c.execute(sys.argv[2])];c.commit();print(json.dumps(rows))', dbPath, sql], {encoding: 'utf8'});
const dbJson = (sql) => JSON.parse(db(sql));
const dbOne = (sql) => dbJson(sql)[0];
function seedSnapshot() {
  const parts = [];
  for (const [t, cols] of [['pets','id,name,species,weight_grams'],['rooms','id,code,capacity,nightly_price_cents'],
    ['bookings','id,pet_id,room_id,owner_user_id,checkin_date,checkout_date,status,total_cents'],
    ['feedings','id,booking_id,feed_date,meal,grams'],['photo_logs','id,booking_id,path,note'],
    ['app_users','id,name,email,role']])
    parts.push(t + '=' + db(`SELECT ${cols} FROM ${t} ORDER BY id`).trim());
  return crypto.createHash('sha256').update(parts.join('\n')).digest('hex');
}
function counts() {
  return dbOne(`SELECT (SELECT COUNT(*) FROM pets) pets,(SELECT COUNT(*) FROM rooms) rooms,
    (SELECT COUNT(*) FROM bookings) bookings,(SELECT COUNT(*) FROM feedings) feedings,
    (SELECT COUNT(*) FROM photo_logs) photos,
    (SELECT COUNT(*) FROM bookings WHERE status='reserved') reserved,
    (SELECT COUNT(*) FROM bookings WHERE status='checked_in') checked_in,
    (SELECT COUNT(*) FROM bookings WHERE status='checked_out') checked_out,
    (SELECT COUNT(*) FROM bookings WHERE status='cancelled') cancelled`);
}
// 种子连跑两次：规模、分布、业务行哈希一致（密码哈希含随机盐、时间戳不入比对）
for (let i = 1; i <= 2; i++) {
  execFileSync('php', ['artisan', 'migrate:fresh', '--seed', '--force'], {cwd: build, stdio: 'pipe'});
  const c = counts(), h = seedSnapshot();
  console.log(`SEED_RUN_${i} counts=${JSON.stringify(c)} business_sha256=${h}`);
  check(`种子第${i}次规模 150/40/190/760/照片120`,
    c.pets === 150 && c.rooms === 40 && c.bookings === 190 && c.feedings === 760 && c.photos === 120);
  check(`种子第${i}次四态分布 60/60/50/20`,
    c.reserved === 60 && c.checked_in === 60 && c.checked_out === 50 && c.cancelled === 20);
  if (i === 1) globalThis.__h1 = h; else check('种子连跑两次业务行哈希一致', h === globalThis.__h1, h.slice(0, 16));
}
const PORT = Number(process.env.PROBE_PORT || 18096);
const BASE = `http://127.0.0.1:${PORT}/api`;
const router = path.join(build, 'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php');
const server = spawn('php', ['-S', `127.0.0.1:${PORT}`, router],
  {cwd: path.join(build, 'public'), stdio: 'ignore', env: {...process.env, PHP_CLI_SERVER_WORKERS: '4'}});
async function req(p, {method = 'GET', token, body} = {}) {
  const r = await fetch(BASE + p, {method, headers: {'Content-Type': 'application/json', Accept: 'application/json',
    ...(token ? {Authorization: 'Bearer ' + token} : {})},
    body: body === undefined ? undefined : JSON.stringify(body)});
  let j = null; try { j = await r.json(); } catch (e) {}
  return {status: r.status, json: j};
}
const sleep = ms => new Promise(r => setTimeout(r, ms));
const d = off => new Date(Date.now() + off * 86400000).toISOString().slice(0, 10);
try {
  for (let i = 0; i < 60; i++) { try { const r = await fetch(BASE + '/bookings'); if (r.status === 401) break; } catch (e) {} await sleep(500); }
  const login = async email => (await req('/auth/login', {method: 'POST', body: {email, password: 'demo1234'}}));
  const staffLogin = await login('staff@demo.local');
  const staff = staffLogin.json.token, cust = (await login('customer@demo.local')).json.token,
        cust2 = (await login('customer2@demo.local')).json.token, admin = (await login('admin@demo.local')).json.token;
  check('四账号登录', !!(staff && cust && cust2 && admin));
  // token 哈希与审计内容实证（不打印 token 本身）
  const expectHash = crypto.createHash('sha256').update(staff).digest('hex');
  const tokRow = dbOne(`SELECT token_hash FROM api_tokens WHERE user_id=${staffLogin.json.user.id} ORDER BY id DESC LIMIT 1`);
  check('库中只存 token 的 sha256 哈希', tokRow.token_hash === expectHash && tokRow.token_hash !== staff && tokRow.token_hash.length === 64,
    'hash_prefix=' + tokRow.token_hash.slice(0, 12));
  let r = await req('/bookings');
  check('guest 401 且审计落 guest/401', r.status === 401 &&
    dbOne(`SELECT COUNT(*) c FROM audit_logs WHERE actor='guest' AND action='GET api/bookings' AND result='401'`).c >= 1);
  check('登录成功审计落 staff/ok',
    dbOne(`SELECT COUNT(*) c FROM audit_logs WHERE actor LIKE 'staff@demo.local%' AND action='POST api/auth/login' AND result='ok'`).c >= 1);
  r = await req('/bookings', {method: 'POST', token: staff, body: {pet_id: 1, room_id: 1, checkin_date: d(30), checkout_date: d(32)}});
  check('staff 新建预订服务端 403 且审计 403', r.status === 403 &&
    dbOne(`SELECT COUNT(*) c FROM audit_logs WHERE actor LIKE 'staff@demo.local%' AND action='POST api/bookings' AND result='403'`).c >= 1);
  const anyReserved = (await req('/bookings?status=reserved&per_page=1', {token: staff})).json.data[0];
  r = await req(`/bookings/${anyReserved.id}/cancel`, {method: 'POST', token: staff});
  check('staff 取消预订服务端 403 且状态不变', r.status === 403 &&
    (await req(`/bookings/${anyReserved.id}`, {token: staff})).json.booking.status === 'reserved');
  r = await req(`/bookings/${anyReserved.id}/feeding`, {method: 'POST', token: cust, body: {meal: '早餐', grams: 100}});
  check('customer 喂养 403（店内操作归 staff）', r.status === 403);
  // 照片总数断言（API 详情抽样 + 库总数）
  const inHouse = (await req('/bookings?status=checked_in&per_page=1', {token: staff})).json.data[0];
  const detail0 = (await req(`/bookings/${inHouse.id}`, {token: staff})).json;
  check('照片日志总数 120 且在住详情可见 2 条', counts().photos === 120 && detail0.photos.length === 2,
    `photos_total=${counts().photos} detail_photos=${detail0.photos.length}`);
  // 分页：多 per_page、末页、越界、非法值
  for (const per of [10, 15, 30, 50]) {
    const j = (await req(`/bookings?per_page=${per}&page=1`, {token: admin})).json;
    check(`per_page=${per} 总数190 本页${per}`, j.total === 190 && j.data.length === per && j.per_page === per);
  }
  let j = (await req('/bookings?per_page=15&page=13', {token: admin})).json;
  check('末页 page13/13 本页10笔', j.current_page === 13 && j.last_page === 13 && j.data.length === 10);
  j = (await req('/bookings?per_page=15&page=14', {token: admin})).json;
  check('越界页 page14 空页总数仍190', j.current_page === 14 && j.data.length === 0 && j.total === 190);
  j = (await req('/bookings?per_page=15&page=999', {token: admin})).json;
  check('远越界页 page999 空页', j.data.length === 0 && j.total === 190);
  for (const bad of ['per_page=0', 'per_page=101', 'per_page=1.9', 'page=0', 'sort=name', 'dir=sideways']) {
    r = await req('/bookings?' + bad, {token: admin});
    check(`非法分页参数 ${bad} 422`, r.status === 422);
  }
  const asc = (await req('/bookings?sort=id&dir=asc&per_page=3', {token: admin})).json.data.map(x => x.id);
  const desc = (await req('/bookings?sort=id&dir=desc&per_page=3', {token: admin})).json.data.map(x => x.id);
  check('排序 asc/desc 首尾对调', asc[0] === 1 && desc[0] === 190, `asc=${asc} desc=${desc}`);
  // 房态日历与 7 日热力
  const cal = (await req('/calendar?date=' + d(0), {token: staff})).json;
  const cap = cal.reduce((a, x) => a + x.capacity, 0), used = cal.reduce((a, x) => a + x.used, 0),
        free = cal.reduce((a, x) => a + x.free, 0);
  check('日历40间 free=capacity-used 逐房成立', cal.length === 40 && cal.every(x => x.free === Math.max(0, x.capacity - x.used)),
    `cap=${cap} used=${used} free=${free}`);
  const week = [];
  for (let i = 0; i < 7; i++) {
    const c = (await req('/calendar?date=' + d(i), {token: staff})).json;
    week.push(Math.round(c.reduce((a, x) => a + x.used, 0) / cap * 100));
  }
  check('未来7日占用率全非零', week.every(x => x > 0), 'week_pct=' + week.join('/'));
  // 逐晚容量：容量1房间，整段占满后仅重叠一晚也拒，退房日相邻可订
  const cap1 = dbJson('SELECT id,capacity FROM rooms WHERE capacity=1 ORDER BY id LIMIT 2');
  check('存在容量1房间供争抢实证', cap1.length === 2, JSON.stringify(cap1));
  const roomA = cap1[0].id, roomB = cap1[1].id;
  r = await req('/bookings', {method: 'POST', token: cust, body: {pet_id: 1, room_id: roomA, checkin_date: d(90), checkout_date: d(92)}});
  check('逐晚容量首单成功（+90至+92）', r.status === 200, 'id=' + (r.json && r.json.id));
  r = await req('/bookings', {method: 'POST', token: cust2, body: {pet_id: 2, room_id: roomA, checkin_date: d(91), checkout_date: d(93)}});
  check('仅重叠一晚（+91）也拒 E_CAPACITY', r.status === 422 && r.json.error === 'E_CAPACITY');
  r = await req('/bookings', {method: 'POST', token: cust2, body: {pet_id: 2, room_id: roomA, checkin_date: d(92), checkout_date: d(94)}});
  check('退房日相邻（+92起）可订', r.status === 200, 'id=' + (r.json && r.json.id));
  // 并发争抢最后一间：两客户同时订容量1房间同一时段，一成一拒且拒绝不落单
  const before = counts().bookings;
  const mk = (token, pet) => req('/bookings', {method: 'POST', token,
    body: {pet_id: pet, room_id: roomB, checkin_date: d(100), checkout_date: d(102)}});
  const [c1, c2] = await Promise.all([mk(cust, 3), mk(cust2, 4)]);
  const statuses = [c1.status, c2.status].sort();
  const loser = c1.status === 200 ? c2 : c1;
  const winnerRows = dbOne(`SELECT COUNT(*) c FROM bookings WHERE room_id=${roomB} AND checkin_date='${d(100)}' AND status='reserved'`).c;
  console.log(`CONCURRENT statuses=${statuses} loser_error=${loser.json && loser.json.error} room_rows=${winnerRows} bookings_before=${before} after=${counts().bookings}`);
  check('并发争最后一间一成一拒', statuses[0] === 200 && statuses[1] === 422 && loser.json.error === 'E_CAPACITY');
  check('并发拒绝回滚不落单（该房该段仅1笔、总数只增1）', winnerRows === 1 && counts().bookings === before + 1);
  // 喂养边界：同日同餐次重复拒、1 与 1000 读回、非法餐次/克数拒
  const today = d(0);
  const fedToday = new Set(detail0.feedings.filter(f => f.feed_date === today).map(f => f.meal));
  const freeMeals = ['早餐', '午餐', '晚餐', '加餐'].filter(m => !fedToday.has(m));
  check('在住订单今日有空餐次供边界实证', freeMeals.length >= 2, 'free=' + freeMeals.join(','));
  r = await req(`/bookings/${inHouse.id}/feeding`, {method: 'POST', token: staff, body: {meal: freeMeals[0], grams: 1}});
  check('克数下限1成功', r.status === 200);
  r = await req(`/bookings/${inHouse.id}/feeding`, {method: 'POST', token: staff, body: {meal: freeMeals[0], grams: 50}});
  check('同日同餐次重复喂养拒 E_STATE', r.status === 422 && r.json.error === 'E_STATE');
  r = await req(`/bookings/${inHouse.id}/feeding`, {method: 'POST', token: staff, body: {meal: freeMeals[1], grams: 1000}});
  check('克数上限1000成功', r.status === 200);
  const detail1 = (await req(`/bookings/${inHouse.id}`, {token: staff})).json;
  const gramsToday = detail1.feedings.filter(f => f.feed_date === today).map(f => f.grams);
  check('克数1与1000详情读回', gramsToday.includes(1) && gramsToday.includes(1000), 'today_grams=' + gramsToday.join(','));
  for (const [label, body] of [['非法餐次夜宵', {meal: '夜宵', grams: 100}], ['克数0', {meal: '加餐', grams: 0}],
      ['克数1001', {meal: '加餐', grams: 1001}], ['克数小数1.9', {meal: '加餐', grams: 1.9}]]) {
    r = await req(`/bookings/${inHouse.id}/feeding`, {method: 'POST', token: staff, body});
    check(`喂养${label}拒422`, r.status === 422);
  }
  // 照片边界：绝对路径、非法后缀、穿越拒，合法读回
  for (const [label, p] of [['绝对路径', '/etc/passwd'], ['非法后缀gif', 'photos/x.gif'],
      ['非法后缀exe', 'photos/x.exe'], ['目录穿越', 'photos/../../etc/passwd'], ['协议头', 'http://x/y.jpg']]) {
    r = await req(`/bookings/${inHouse.id}/photo`, {method: 'POST', token: staff, body: {path: p}});
    check(`照片${label}拒422`, r.status === 422, p);
  }
  r = await req(`/bookings/${inHouse.id}/photo`, {method: 'POST', token: staff, body: {path: 'photos/probe-boundary.png', note: '边界实证'}});
  const detail2 = (await req(`/bookings/${inHouse.id}`, {token: staff})).json;
  check('合法照片成功且详情读回', r.status === 200 && detail2.photos.some(p => p.path === 'photos/probe-boundary.png'));
  // 续住冲突夹具：容量1房，在住单续住区间被预订单挡住
  const now = new Date().toISOString().slice(0, 19).replace('T', ' ');
  db(`INSERT INTO rooms(code,capacity,nightly_price_cents,created_at,updated_at) VALUES('CAPX',1,10000,'${now}','${now}')`);
  const capx = dbOne(`SELECT id FROM rooms WHERE code='CAPX'`).id;
  db(`INSERT INTO bookings(pet_id,room_id,owner_user_id,checkin_date,checkout_date,status,total_cents,created_at,updated_at)
      VALUES(1,${capx},3,'${d(0)}','${d(2)}','checked_in',20000,'${now}','${now}')`);
  const extA = dbOne(`SELECT id FROM bookings WHERE room_id=${capx} AND status='checked_in'`).id;
  db(`INSERT INTO bookings(pet_id,room_id,owner_user_id,checkin_date,checkout_date,status,total_cents,created_at,updated_at)
      VALUES(2,${capx},3,'${d(2)}','${d(4)}','reserved',20000,'${now}','${now}')`);
  const extB = dbOne(`SELECT id FROM bookings WHERE room_id=${capx} AND status='reserved'`).id;
  r = await req(`/bookings/${extA}/extend`, {method: 'POST', token: staff, body: {nights: 1}});
  const afterConflict = (await req(`/bookings/${extA}`, {token: staff})).json.booking;
  check('续住冲突拒 E_CAPACITY', r.status === 422 && r.json.error === 'E_CAPACITY');
  check('续住冲突后原离店日与金额不变', afterConflict.checkout_date === d(2) && afterConflict.total_cents === 20000,
    `checkout=${afterConflict.checkout_date} total_cents=${afterConflict.total_cents}`);
  for (const n of [0, 31, 1.9]) {
    r = await req(`/bookings/${extA}/extend`, {method: 'POST', token: staff, body: {nights: n}});
    check(`续住${n}晚越界拒422`, r.status === 422);
  }
  r = await req(`/bookings/${extB}/cancel`, {method: 'POST', token: cust});
  check('客户取消挡期预订成功', r.status === 200);
  r = await req(`/bookings/${extA}/extend`, {method: 'POST', token: staff, body: {nights: 1}});
  check('解除冲突后续住1晚成功增量10000分', r.status === 200 && r.json.added_cents === 10000 && r.json.checkout_date === d(3));
  r = await req(`/bookings/${extA}/checkout`, {method: 'POST', token: staff});
  check('离店结算3晚共30000分', r.status === 200 && r.json.status === 'checked_out' && r.json.total_cents === 30000);
  r = await req(`/bookings/${extA}/checkout`, {method: 'POST', token: staff});
  check('重复结算拒 E_STATE', r.status === 422 && r.json.error === 'E_STATE');
  const finalRow = (await req(`/bookings/${extA}`, {token: staff})).json.booking;
  check('重复结算后状态金额不变', finalRow.status === 'checked_out' && finalRow.total_cents === 30000);
} catch (e) { check('probe runtime', false, String(e.message || e)); }
finally { server.kill('SIGTERM'); }
console.log(`RESULT probe pass=${pass} fail=${fail}`);
process.exit(fail ? 1 : 0);
